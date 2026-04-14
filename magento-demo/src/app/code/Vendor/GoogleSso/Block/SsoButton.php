<?php

declare(strict_types=1);

namespace Vendor\GoogleSso\Block;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Store\Model\ScopeInterface;

class SsoButton extends Template
{
    private const CONFIG_ENABLED = 'vendor_googlesso/general/enabled';

    public function __construct(
        Context $context,
        private readonly ScopeConfigInterface $scopeConfig,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function isEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::CONFIG_ENABLED,
            ScopeInterface::SCOPE_STORE
        );
    }

    /**
     * Returns the URL to initiate the Google OAuth flow.
     * Returns null if the module is disabled — template must guard on isEnabled().
     */
    public function getLoginUrl(): ?string
    {
        if (!$this->isEnabled()) {
            return null;
        }

        return $this->getUrl('googlesso/account/login');
    }
}
