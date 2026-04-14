<?php

declare(strict_types=1);

namespace Vendor\GoogleSso\Controller\Account;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Session\SessionManagerInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use Vendor\GoogleSso\Service\CustomerSsoService;
use Vendor\GoogleSso\Service\GoogleOAuthService;

class Callback implements HttpGetActionInterface
{
    private const CONFIG_CLIENT_ID     = 'vendor_googlesso/general/client_id';
    private const CONFIG_CLIENT_SECRET = 'vendor_googlesso/general/client_secret';
    private const CONFIG_REDIRECT_URI  = 'vendor_googlesso/general/redirect_uri';

    private const SESSION_STATE   = 'vendor_googlesso_state';
    private const SESSION_REFERER = 'vendor_googlesso_referer';

    private const FALLBACK_REDIRECT = 'customer/account';

    public function __construct(
        private readonly RequestInterface $request,
        private readonly RedirectFactory $resultRedirectFactory,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly SessionManagerInterface $session,
        private readonly CustomerSession $customerSession,
        private readonly CheckoutSession $checkoutSession,
        private readonly GoogleOAuthService $googleOAuthService,
        private readonly CustomerSsoService $customerSsoService,
        private readonly ManagerInterface $messageManager,
        private readonly StoreManagerInterface $storeManager,
        private readonly LoggerInterface $logger,
        private readonly EncryptorInterface $encryptor
    ) {}

    public function execute()
    {
        $redirect = $this->resultRedirectFactory->create();

        // 1. Validate state (anti-CSRF)
        $storedState  = (string)$this->session->getData(self::SESSION_STATE);
        $this->session->unsetData(self::SESSION_STATE);
        $incomingState = (string)$this->request->getParam('state');

        if ($storedState === '' || $storedState !== $incomingState) {
            $this->logger->warning('Vendor_GoogleSso: State mismatch in OAuth callback.');
            $this->messageManager->addErrorMessage(
                (string)__('Google login failed: invalid request. Please try again.')
            );
            return $redirect->setPath('customer/account/login');
        }

        // 2. Check for error param (e.g. user cancelled on Google side)
        $error = $this->request->getParam('error');
        if ($error) {
            $this->logger->info('Vendor_GoogleSso: Google returned error in callback: ' . $error);
            $this->messageManager->addNoticeMessage(
                (string)__('Google login was cancelled. Please try again.')
            );
            return $redirect->setPath('customer/account/login');
        }

        // 3. Require authorization code
        $code = (string)$this->request->getParam('code');
        if ($code === '') {
            $this->messageManager->addErrorMessage(
                (string)__('Google login failed: missing authorization code.')
            );
            return $redirect->setPath('customer/account/login');
        }

        $clientId     = (string)$this->scopeConfig->getValue(self::CONFIG_CLIENT_ID, ScopeInterface::SCOPE_STORE);
        $clientSecret = $this->encryptor->decrypt(
            (string)$this->scopeConfig->getValue(self::CONFIG_CLIENT_SECRET, ScopeInterface::SCOPE_STORE)
        );
        $redirectUri  = (string)$this->scopeConfig->getValue(self::CONFIG_REDIRECT_URI, ScopeInterface::SCOPE_STORE);

        // 4. Exchange code for tokens
        try {
            $tokens = $this->googleOAuthService->exchangeCode($code, $clientId, $clientSecret, $redirectUri);
        } catch (\RuntimeException $e) {
            $this->logger->error('Vendor_GoogleSso: Token exchange failed. ' . $e->getMessage());
            $this->messageManager->addErrorMessage(
                (string)__('Google login failed. Please try again.')
            );
            return $redirect->setPath('customer/account/login');
        }

        // 5. Decode and validate id_token (iss, aud, exp)
        try {
            $claims = $this->googleOAuthService->decodeAndValidateIdToken(
                $tokens['id_token'],
                $clientId
            );
        } catch (\RuntimeException $e) {
            $this->logger->error('Vendor_GoogleSso: id_token validation failed. ' . $e->getMessage());
            $this->messageManager->addErrorMessage(
                (string)__('Google login failed: identity verification error.')
            );
            return $redirect->setPath('customer/account/login');
        }

        // 6. Require email
        $email = $claims['email'] ?? null;
        if (!$email) {
            $this->logger->error('Vendor_GoogleSso: id_token contains no email claim.');
            $this->messageManager->addErrorMessage(
                (string)__('Google login failed: no email address was returned.')
            );
            return $redirect->setPath('customer/account/login');
        }

        $firstname = $claims['given_name'] ?? null;
        $lastname  = $claims['family_name'] ?? null;

        // 7. Find or create customer
        $websiteId = (int)$this->storeManager->getStore()->getWebsiteId();

        try {
            $customer = $this->customerSsoService->findOrCreate($email, $firstname, $lastname, $websiteId);
        } catch (\Exception $e) {
            $this->logger->error('Vendor_GoogleSso: findOrCreate failed for email ' . $email . '. ' . $e->getMessage());
            $this->messageManager->addErrorMessage(
                (string)__('Google login failed. Please try again.')
            );
            return $redirect->setPath('customer/account/login');
        }

        // 8. is_active check deferred to MVP+; CustomerInterface does not expose getIsActive().
        //    setCustomerDataAsLoggedIn() will still establish the session.

        // 9. Create storefront customer session
        $this->customerSession->setCustomerDataAsLoggedIn($customer);
        $this->logger->info('Vendor_GoogleSso: Successful SSO login for customer: ' . $email);

        // 10. Merge guest cart into customer cart if a guest quote is present
        try {
            $guestQuote = $this->checkoutSession->getQuote();
            if ($guestQuote->getId() && !(int)$guestQuote->getCustomerId()) {
                $this->checkoutSession->loadCustomerQuote();
            }
        } catch (\Exception $e) {
            // Non-fatal: log and continue
            $this->logger->warning('Vendor_GoogleSso: Guest cart merge failed. ' . $e->getMessage());
        }

        // 11. Redirect — validate referer is same-origin to prevent open redirect
        $storedReferer = (string)$this->session->getData(self::SESSION_REFERER);
        $this->session->unsetData(self::SESSION_REFERER);

        if ($storedReferer !== '' && $this->isSameOrigin($storedReferer)) {
            return $redirect->setUrl($storedReferer);
        }

        // Explicit fallback — always redirect to account dashboard
        return $redirect->setPath(self::FALLBACK_REDIRECT);
    }

    private function isSameOrigin(string $url): bool
    {
        // Use StoreManagerInterface for base URL — avoids reading raw config path
        $baseUrl    = $this->storeManager->getStore()->getBaseUrl(
            \Magento\Framework\UrlInterface::URL_TYPE_LINK,
            true
        );

        $baseScheme = (string)parse_url($baseUrl, PHP_URL_SCHEME);
        $baseHost   = (string)parse_url($baseUrl, PHP_URL_HOST);
        $urlScheme  = (string)parse_url($url, PHP_URL_SCHEME);
        $urlHost    = (string)parse_url($url, PHP_URL_HOST);

        return $baseScheme !== ''
            && $baseHost   !== ''
            && $baseScheme === $urlScheme
            && $baseHost   === $urlHost;
    }
}
