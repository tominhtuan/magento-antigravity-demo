# Google SSO Execution Plan

Source of truth:
- docs/google-sso-use-case.md
- docs/google-sso-implementation-plan.md

---

## Phase 1 — Module Skeleton

### Step 1.1 — registration.php
Create `src/app/code/Vendor/GoogleSso/registration.php`
- Registers module as `Vendor_GoogleSso`

**Checkpoint:** File exists and contains correct module name.

---

### Step 1.2 — etc/module.xml
Create `src/app/code/Vendor/GoogleSso/etc/module.xml`
- Declares module with setup_version

**Checkpoint:** File exists. No dependencies required beyond Magento_Customer.

---

## Phase 2 — Routing

### Step 2.1 — etc/frontend/routes.xml
Create `src/app/code/Vendor/GoogleSso/etc/frontend/routes.xml`
- frontName: `googlesso`
- Routes: `/googlesso/account/login` and `/googlesso/account/callback`

**Checkpoint:** Routes file exists with correct frontName.

---

## Phase 3 — Admin Configuration

### Step 3.1 — etc/config.xml
Create `src/app/code/Vendor/GoogleSso/etc/config.xml`
- Defaults: enabled=0, client_id empty, client_secret empty, redirect_uri empty

**Checkpoint:** Default config values are present.

---

### Step 3.2 — etc/adminhtml/system.xml
Create `src/app/code/Vendor/GoogleSso/etc/adminhtml/system.xml`
- Section: Customers → Google SSO
- Fields: Enable, Client ID, Client Secret (obscured), Redirect URI

**Checkpoint:** Admin config section appears at Stores → Configuration → Customers → Google SSO.

---

## Phase 4 — Dependency Injection

### Step 4.1 — etc/di.xml
Create `src/app/code/Vendor/GoogleSso/etc/di.xml`
- Stub file, populate only if virtual types or plugins are needed

**Checkpoint:** File exists and is valid XML.

---

## Phase 5 — Controllers

### Step 5.1 — Controller/Account/Login.php
Create `src/app/code/Vendor/GoogleSso/Controller/Account/Login.php`

Injected dependencies:
- `ScopeConfigInterface`
- `SessionManagerInterface`
- `GoogleOAuthService`
- `Magento\Framework\App\Response\RedirectInterface`

Logic:
1. Check `vendor_googlesso/general/enabled` via ScopeConfigInterface — return 404 if disabled
2. Generate state = `bin2hex(random_bytes(16))`, store in SessionManagerInterface as `google_oauth_state`
3. Capture HTTP referer, store as `google_oauth_referer`
4. Build Google OAuth URL via GoogleOAuthService::buildAuthUrl()
5. Redirect to Google

**Checkpoint:** Visiting `/googlesso/account/login` redirects to Google OAuth URL.

---

### Step 5.2 — Controller/Account/Callback.php
Create `src/app/code/Vendor/GoogleSso/Controller/Account/Callback.php`

Injected dependencies:
- `SessionManagerInterface`
- `ScopeConfigInterface`
- `CustomerSession`
- `CustomerSsoService`
- `QuoteManagement`
- `Magento\Framework\Message\ManagerInterface`
- `Magento\Framework\App\Response\RedirectInterface`
- `GoogleOAuthService`

Logic:
1. Validate `state` param matches SessionManagerInterface value — reject with error on mismatch
2. Check for `error` query param — redirect to login with cancellation message
3. Call GoogleOAuthService::exchangeCode() → tokens
4. Call GoogleOAuthService::decodeAndValidateIdToken() — validate iss, aud, exp
5. Reject if email missing
6. Call CustomerSsoService::findOrCreate(email, firstname, lastname, websiteId)
7. Check customer is_active — reject with error if 0
8. Call CustomerSession::setCustomerDataAsLoggedIn($customer)
9. If guest quote exists in session: call QuoteManagement::assignCustomer()
10. Validate referer is same-origin; redirect to referer or /customer/account

**Checkpoint:** Callback completes login and redirects to account dashboard.

---

## Phase 6 — Services

### Step 6.1 — Service/GoogleOAuthService.php
Create `src/app/code/Vendor/GoogleSso/Service/GoogleOAuthService.php`

Injected dependencies:
- `ScopeConfigInterface`
- `Magento\Framework\HTTP\Client\Curl`

Methods:
- `buildAuthUrl(clientId, redirectUri, state)` — returns Google OAuth URL
- `exchangeCode(code, clientId, clientSecret, redirectUri)` — POST to `https://oauth2.googleapis.com/token`, return decoded array
- `decodeAndValidateIdToken(idToken, clientId)` — base64-decode JWT payload, validate iss/aud/exp, return claims or throw `\RuntimeException`

**Checkpoint:** Service class exists with all three methods and correct validation logic.

---

### Step 6.2 — Service/CustomerSsoService.php
Create `src/app/code/Vendor/GoogleSso/Service/CustomerSsoService.php`

Injected dependencies:
- `CustomerRepositoryInterface`
- `AccountManagementInterface`
- `CustomerInterfaceFactory`
- `Magento\Store\Model\StoreManagerInterface`

Method: `findOrCreate(email, firstname, lastname, websiteId)`
1. Try `CustomerRepositoryInterface::get($email, $websiteId)`
2. On `NoSuchEntityException`: create new CustomerInterface
   - Fallback: firstname = 'Google', lastname = 'User' if not provided
   - Call `AccountManagementInterface::createAccount($customer)` (no password)
3. On `AlreadyExistsException`: retry `CustomerRepositoryInterface::get()`
4. Return CustomerInterface

**Checkpoint:** findOrCreate returns valid customer for both existing and new email.

---

## Phase 7 — Frontend Block and Template

### Step 7.1 — Block/SsoButton.php
Create `src/app/code/Vendor/GoogleSso/Block/SsoButton.php`

Injected dependencies:
- `ScopeConfigInterface`

Methods:
- `isEnabled()` — reads `vendor_googlesso/general/enabled`
- `getLoginUrl()` — returns URL to `/googlesso/account/login`; null if disabled

**Checkpoint:** Block class exists with isEnabled() and getLoginUrl().

---

### Step 7.2 — view/frontend/layout/customer_account_login.xml
Create layout XML to inject SsoButton block into `customer_form_login` block.

```xml
<referenceBlock name="customer_form_login">
    <block class="Vendor\GoogleSso\Block\SsoButton"
           name="googlesso.button"
           template="Vendor_GoogleSso::sso_button.phtml"
           after="-"/>
</referenceBlock>
```

**Checkpoint:** Layout file exists and references correct block and template.

---

### Step 7.3 — view/frontend/templates/sso_button.phtml
Create template with:
- Conditional render: only if `$block->isEnabled()`
- Anchor tag linking to `$block->getLoginUrl()`
- Button label: "Sign in with Google"

**Checkpoint:** Template renders button on storefront login page when enabled.

---

## Phase 8 — Enable and Verify

### Step 8.1 — Enable module
```
bin/clinotty bin/magento module:enable Vendor_GoogleSso
bin/clinotty bin/magento setup:upgrade
bin/clinotty bin/magento cache:flush
```

**Checkpoint:** Module appears as enabled in `bin/magento module:status Vendor_GoogleSso`.

---

### Step 8.2 — Admin config
- Navigate to Stores → Configuration → Customers → Google SSO
- Set Enable = Yes
- Enter Client ID, Client Secret, Redirect URI from Google Cloud Console

**Checkpoint:** Config saves without error.

---

### Step 8.3 — Storefront verification
- Navigate to `https://magento.test/customer/account/login`
- Confirm "Sign in with Google" button appears
- Click button — confirm redirect to Google OAuth page

**Checkpoint:** AC-1 and AC-2 from use case satisfied.

---

### Step 8.4 — Callback verification
- Complete Google auth
- Confirm redirect back to Magento
- Confirm customer session created
- Confirm redirect to account dashboard

**Checkpoint:** AC-3 through AC-6 satisfied.

---

### Step 8.5 — Checkout flow verification
- Add item to cart as guest
- Proceed to checkout, trigger Google login
- Confirm login completes and checkout continues as logged-in customer
- Confirm guest cart merged

**Checkpoint:** AC-7 satisfied.

---

### Step 8.6 — Error handling verification
- Simulate invalid state param
- Simulate cancelled Google login
- Confirm error messages shown, no broken session

**Checkpoint:** AC-8 satisfied.
