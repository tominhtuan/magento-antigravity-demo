<?php

declare(strict_types=1);

namespace Vendor\GoogleSso\Service;

use Magento\Customer\Api\AccountManagementInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Api\Data\CustomerInterfaceFactory;
use Magento\Framework\Exception\AlreadyExistsException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;

class CustomerSsoService
{
    public function __construct(
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly AccountManagementInterface $accountManagement,
        private readonly CustomerInterfaceFactory $customerFactory,
        private readonly StoreManagerInterface $storeManager
    ) {}

    /**
     * Return existing customer by email+websiteId, or create a new one.
     *
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function findOrCreate(
        string $email,
        ?string $firstname,
        ?string $lastname,
        int $websiteId
    ): CustomerInterface {
        // 1. Try to load existing customer
        try {
            return $this->customerRepository->get($email, $websiteId);
        } catch (NoSuchEntityException $e) {
            // Not found — proceed to create
        }

        // 2. Build new customer DTO
        $customer = $this->customerFactory->create();
        $customer->setEmail($email);
        $customer->setFirstname($firstname ?: 'Google');
        $customer->setLastname($lastname ?: 'User');
        $customer->setWebsiteId($websiteId);
        $customer->setStoreId((int)$this->storeManager->getStore()->getId());

        // 3. Create account (no password — SSO-only account)
        try {
            return $this->accountManagement->createAccount($customer);
        } catch (AlreadyExistsException $e) {
            // Race condition: another request created this account between our get() and create()
            return $this->customerRepository->get($email, $websiteId);
        }
    }
}
