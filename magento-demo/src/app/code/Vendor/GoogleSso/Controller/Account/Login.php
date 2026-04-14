<?php

declare(strict_types=1);

namespace Vendor\GoogleSso\Controller\Account;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Session\SessionManagerInterface;
use Magento\Store\Model\ScopeInterface;
use Vendor\GoogleSso\Service\GoogleOAuthService;

class Login implements HttpGetActionInterface
{
    private const CONFIG_ENABLED     = 'vendor_googlesso/general/enabled';
    private const CONFIG_CLIENT_ID   = 'vendor_googlesso/general/client_id';
    private const CONFIG_REDIRECT_URI = 'vendor_googlesso/general/redirect_uri';

    private const SESSION_STATE   = 'vendor_googlesso_state';
    private const SESSION_REFERER = 'vendor_googlesso_referer';

    public function __construct(
        private readonly RequestInterface $request,
        private readonly RedirectFactory $resultRedirectFactory,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly SessionManagerInterface $session,
        private readonly GoogleOAuthService $googleOAuthService
    ) {}

    public function execute()
    {
        $redirect = $this->resultRedirectFactory->create();

        if (!$this->scopeConfig->isSetFlag(self::CONFIG_ENABLED, ScopeInterface::SCOPE_STORE)) {
            return $redirect->setPath('noroute');
        }

        $state = bin2hex(random_bytes(16));
        $this->session->setData(self::SESSION_STATE, $state);

        $referer = (string)$this->request->getServer('HTTP_REFERER', '');
        $this->session->setData(self::SESSION_REFERER, $referer);

        $clientId    = (string)$this->scopeConfig->getValue(self::CONFIG_CLIENT_ID, ScopeInterface::SCOPE_STORE);
        $redirectUri = (string)$this->scopeConfig->getValue(self::CONFIG_REDIRECT_URI, ScopeInterface::SCOPE_STORE);

        $authUrl = $this->googleOAuthService->buildAuthUrl($clientId, $redirectUri, $state);

        return $redirect->setUrl($authUrl);
    }
}
