## Implementation Plan: `Vendor_GoogleSso` (Revised)

---

### 1. Architecture

```
Browser → /googlesso/account/login
            └─ Read client_id, redirect_uri via ScopeConfigInterface
            └─ Generate state token → store in SessionManagerInterface
            └─ Store referer URL in session (checkout preservation)
            └─ Redirect to Google OAuth

Google → /googlesso/account/callback
            └─ Validate state (anti-CSRF)
            └─ Exchange code for tokens (GoogleOAuthService)
            └─ Validate id_token: iss, aud, exp
            └─ Extract email, given_name, family_name
            └─ CustomerRepositoryInterface::get(email, websiteId)
                ├─ Found → load existing customer
                └─ Not found → AccountManagementInterface::createAccount()
            └─ Check is_active
            └─ CustomerSession::setCustomerDataAsLoggedIn()
            └─ QuoteManagement: merge guest cart into customer cart
            └─ Redirect to stored referer or account dashboard
```

---

### 2. File List

```
src/app/code/Vendor/GoogleSso/
│
├── registration.php
├── etc/
│   ├── module.xml
│   ├── di.xml
│   ├── config.xml                           # default config values
│   ├── frontend/
│   │   └── routes.xml                       # frontname: googlesso
│   └── adminhtml/
│       └── system.xml                       # Admin config UI
│
├── Controller/
│   └── Account/
│       ├── Login.php                        # builds OAuth URL, stores state + referer
│       └── Callback.php                     # validates callback, login/create, merge cart
│
├── Service/
│   ├── GoogleOAuthService.php               # buildAuthUrl, exchangeCode, decodeIdToken
│   └── CustomerSsoService.php              # find-or-create customer
│
├── Block/
│   └── SsoButton.php                        # checks enabled flag, exposes login URL
│
└── view/
    └── frontend/
        ├── layout/
        │   └── customer_account_login.xml   # injects into customer_form_login block
        └── templates/
            └── sso_button.phtml             # button HTML
```

---

### 3. Routes / Controllers / Services

#### `Login` controller

Injected dependencies:
- `ScopeConfigInterface` — reads `client_id`, `redirect_uri`, `enabled` flag
- `SessionManagerInterface` — stores `google_oauth_state` and `google_oauth_referer`

Responsibilities:
1. Check `enabled` via `ScopeConfigInterface::getValue('vendor_googlesso/general/enabled')`
2. Generate `state` = `bin2hex(random_bytes(16))`, store in `SessionManagerInterface`
3. Capture HTTP referer, store in session as `google_oauth_referer`
4. Call `GoogleOAuthService::buildAuthUrl(clientId, redirectUri, state)`
5. Issue `302` to Google

---

#### `Callback` controller

Injected dependencies:
- `SessionManagerInterface` — retrieves and clears `google_oauth_state`, `google_oauth_referer`
- `ScopeConfigInterface` — reads `client_id`, `client_secret`, `redirect_uri`
- `CustomerSession` — calls `setCustomerDataAsLoggedIn()`
- `CustomerSsoService` — find-or-create logic
- `QuoteManagement` — guest cart merge

Responsibilities:
1. Validate `state` param matches `SessionManagerInterface` stored value; reject on mismatch (AF-3)
2. Check for `error` param from Google; redirect to login with message (AF-1)
3. Call `GoogleOAuthService::exchangeCode(code, clientId, clientSecret, redirectUri)` → id_token
4. Call `GoogleOAuthService::decodeAndValidateIdToken(idToken, clientId)`:
   - Decode JWT payload (base64)
   - Validate `iss` ∈ `{accounts.google.com, https://accounts.google.com}`
   - Validate `aud` === configured `client_id`
   - Validate `exp` > `time()`
   - Reject if email missing (AF-2)
5. Call `CustomerSsoService::findOrCreate(email, firstname, lastname, websiteId)`
6. Check `customer->getData('is_active')` — reject with error if `0`
7. Call `CustomerSession::setCustomerDataAsLoggedIn($customer)`
8. Merge guest cart: `QuoteManagement::assignCustomer($storeId, $guestCartId, $customerId)` — only if a guest `quote_id_mask` exists in session
9. Redirect to `google_oauth_referer` (if set and same-origin) or `/customer/account`

---

#### `GoogleOAuthService`

Injected dependencies:
- `ScopeConfigInterface` (for reading credentials inside service, or accept as args)
- `Magento\Framework\HTTP\Client\Curl` — HTTP calls to Google

Methods:
- `buildAuthUrl(clientId, redirectUri, state)` — constructs `https://accounts.google.com/o/oauth2/v2/auth` URL with `scope=openid email profile`, `response_type=code`
- `exchangeCode(code, clientId, clientSecret, redirectUri)` — POST to `https://oauth2.googleapis.com/token`, returns decoded response array
- `decodeAndValidateIdToken(idToken, clientId)` — base64-decodes JWT payload, validates `iss`, `aud`, `exp`, returns claims array or throws `\RuntimeException`

---

#### `CustomerSsoService`

Injected dependencies:
- `CustomerRepositoryInterface`
- `AccountManagementInterface`
- `CustomerInterfaceFactory`
- `Magento\Store\Model\StoreManagerInterface`

Method: `findOrCreate(email, firstname, lastname, websiteId)`
1. Try `CustomerRepositoryInterface::get($email, $websiteId)` — returns customer if found (FR-4)
2. On `NoSuchEntityException`: build new `CustomerInterface` with email, firstname, lastname, websiteId
3. Fallback values if names missing: `firstname = 'Google'`, `lastname = 'User'` (satisfies Magento required field validation — open question O-2 resolved)
4. Call `AccountManagementInterface::createAccount($customer)` — no password arg; account is passwordless by design
5. On `AlreadyExistsException` (race condition): retry `CustomerRepositoryInterface::get()` (R-3)
6. Return `CustomerInterface`

---

#### `SsoButton` block

Injected dependencies:
- `ScopeConfigInterface` — checks `enabled` flag before rendering

Method: `getLoginUrl()` — returns `$this->getUrl('googlesso/account/login')`; returns `null` if disabled

---

### 4. Config

**`etc/config.xml`** — defaults:
```xml
<vendor_googlesso>
    <general>
        <enabled>0</enabled>
        <client_id></client_id>
        <client_secret></client_secret>
        <redirect_uri></redirect_uri>
    </general>
</vendor_googlesso>
```

**`etc/adminhtml/system.xml`** — path: `Stores → Configuration → Customers → Google SSO`

| Field | Type | Config path |
|---|---|---|
| Enable Google SSO | Select yes/no | `vendor_googlesso/general/enabled` |
| Google Client ID | Text | `vendor_googlesso/general/client_id` |
| Google Client Secret | Obscured | `vendor_googlesso/general/client_secret` |
| Redirect URI (hint) | Text | `vendor_googlesso/general/redirect_uri` |

All reads via `ScopeConfigInterface::getValue($path, ScopeInterface::SCOPE_STORE)`.

**`etc/frontend/routes.xml`:**
```xml
<router id="standard">
    <route id="googlesso" frontName="googlesso">
        <module name="Vendor_GoogleSso"/>
    </route>
</router>
```

**Layout injection — `customer_account_login.xml`:**
```xml
<referenceBlock name="customer_form_login">
    <block class="Vendor\GoogleSso\Block\SsoButton"
           name="googlesso.button"
           template="Vendor_GoogleSso::sso_button.phtml"
           after="-"/>
</referenceBlock>
```

---

### 5. Dependency Injection (`etc/di.xml`)

Only needed if binding interfaces to preferences. With constructor injection on concrete classes, `di.xml` is minimal — may only be required if `GoogleOAuthService` or `CustomerSsoService` need virtual type configuration or plugin declarations. Stub file included; populate as needed.

---

### 6. Risks / Open Questions

| # | Risk / Question | Severity | Resolution |
|---|---|---|---|
| R-1 | **Passwordless accounts** — SSO-created customers cannot log in with email/password unless they trigger "Forgot Password" | Medium | Acceptable for MVP; document in README |
| R-2 | **Disabled customer (`is_active=0`)** — must be caught in Callback before `setCustomerDataAsLoggedIn()` | High | Explicit check; redirect to login with error message |
| R-3 | **Create race condition** — two simultaneous callbacks for same email | Low | Retry `get()` on `AlreadyExistsException` |
| R-4 | **State token survives redirect** — guest session must persist through Google round-trip | High | `SessionManagerInterface` guest session (not customer session) used for state storage |
| R-5 | **Cart merge trigger** — `QuoteManagement::assignCustomer()` requires a valid `guestCartId`; must check if guest quote exists before calling | High | Check `$session->getData('guest_quote_id')` or `QuoteIdMask` table; skip merge if absent |
| R-6 | **Redirect URI exact match** — trailing slash or HTTP vs HTTPS mismatch breaks Google OAuth | Medium | Display generated value in admin; document Google Console setup |
| R-7 | **id_token signature** — MVP validates `iss`, `aud`, `exp` only; does not verify RS256 signature | Low | Safe for server-side code flow (token received directly from Google); document as known trade-off |
| R-8 | **Referer validation** — stored referer must be validated as same-origin before redirecting to prevent open redirect | High | Check `parse_url($referer, PHP_URL_HOST)` matches store base URL before use |
| O-1 | Should `google_sub` (Google user ID) be stored as a customer attribute for future account linking? | Open | Out of scope for MVP; email matching only |
| O-2 | ~~Name fallback~~ | **Resolved** | Fallback to `firstname='Google'`, `lastname='User'` if not provided |
