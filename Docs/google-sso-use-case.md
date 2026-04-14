# Use Case: Google SSO for Magento 2 Customer Login

## 1. Objective

Implement Google Single Sign-On (SSO) for Magento 2 storefront customers.

The feature must allow a customer to sign in using their Google account instead of entering a Magento password.

This feature applies only to **storefront customer authentication**.
It does **not** apply to Magento Admin users.

---

## 2. Business Goal

Reduce login friction for customers and improve conversion by allowing sign-in with Google.

Expected business outcomes:
- faster customer login
- fewer forgotten-password cases
- easier account creation
- better checkout completion for logged-in customers

---

## 3. Scope

### In scope
- Add a "Sign in with Google" button on storefront customer login page
- Support Google OAuth login flow
- Handle callback from Google
- Match existing Magento customer by email
- Create new Magento customer automatically if email does not exist
- Log customer into Magento storefront session
- Redirect customer to account dashboard or intended page after successful login
- Support use during checkout if customer chooses Google login

### Out of scope
- Magento Admin login
- Multi-provider SSO (Facebook, Apple, etc.)
- Account linking UI beyond automatic email matching
- Advanced consent management
- Customer attribute sync beyond basic profile fields
- Social login for headless/PWA frontend
- Mobile app login

---

## 4. Actors

### Primary actor
- Storefront customer

### Supporting systems
- Google OAuth / OpenID Connect provider
- Magento 2 storefront
- Magento customer session

---

## 5. Preconditions

- Magento 2 local/dev environment is running
- Customer storefront login page works normally
- Google Cloud project and OAuth credentials are available
- Redirect URI is configured correctly in Google Cloud Console
- Magento custom module can be installed and enabled

---

## 6. Postconditions

### Success
- Customer is authenticated in Magento storefront
- Magento customer session is active
- Customer can access My Account
- Customer can continue checkout as logged-in user
- If customer did not previously exist, a Magento customer record is created

### Failure
- Customer remains unauthenticated
- Clear error message is shown
- No broken/partial customer session is created

---

## 7. Functional Requirements

### FR-1: Login entry point
The storefront login page must display a button:

`Sign in with Google`

Preferred placement:
- below or near the standard email/password login form

---

### FR-2: Redirect to Google
When the customer clicks the Google login button:
- Magento must initiate the Google OAuth flow
- customer is redirected to Google authentication/consent page

---

### FR-3: Callback handling
After successful authentication with Google:
- Google redirects the user back to a Magento callback URL
- Magento validates the callback
- Magento exchanges the authorization code for tokens if using OAuth authorization code flow
- Magento extracts customer identity from Google response

Minimum identity data required:
- email
- first name (if available)
- last name (if available)

---

### FR-4: Existing customer matching
If a Magento customer already exists with the same email address:
- Magento must log in that existing customer
- Magento must not create a duplicate account

---

### FR-5: New customer creation
If no Magento customer exists with the returned Google email:
- Magento must create a new customer account
- New account should contain:
  - email
  - first name if available
  - last name if available
- Magento must then log the new customer in automatically

---

### FR-6: Session creation
After successful match or create:
- Magento must create a normal storefront customer session
- customer must be treated the same as a customer who logged in with email/password

---

### FR-7: Redirect after login
After successful Google login:
- if login started from checkout, redirect back to checkout
- otherwise redirect to customer account dashboard

Fallback redirect:
- storefront homepage

---

### FR-8: Error handling
If Google authentication fails, callback is invalid, or required data is missing:
- show a user-friendly storefront error message
- redirect customer back to login page
- do not create partial customer session

---

### FR-9: Logout behavior
Magento logout behavior does not need to log the user out of Google.
Magento logout only needs to terminate the Magento storefront session.

---

## 8. Non-Functional Requirements

### NFR-1: Security
- Do not hardcode Google client secret in source code
- Credentials must be configurable in Magento admin configuration
- Validate state parameter or equivalent anti-CSRF mechanism
- Do not trust callback input without validation

### NFR-2: Maintainability
- Implement as a custom Magento module
- Do not modify Magento core files
- Keep logic isolated in module classes/services/controllers

### NFR-3: Observability
- Log success/failure events in Magento logs at useful points
- Avoid logging secrets or tokens in plain text

### NFR-4: Performance
- Login flow should complete within normal interactive user expectations
- No unnecessary external requests after callback beyond required Google token/profile handling

---

## 9. Assumptions

- Email returned by Google is trustworthy enough to identify customer account
- One Google account maps to one Magento customer account
- Email is the unique customer identity key for this feature

---

## 10. Constraints

- Must be implemented as Magento 2 custom module
- Must work in the existing Docker-based local environment
- Must not require changes to Magento core
- Must not require third-party paid Magento extensions
- Must support standard Luma storefront

---

## 11. Proposed Technical Approach

### Module name
Suggested module:

`Vendor_GoogleSso`

### Expected responsibilities
- frontend route for login start
- frontend route for OAuth callback
- config section in Magento admin for Google credentials
- service class for Google OAuth interaction
- service class for customer lookup/create/login
- optional block/template for login button rendering

### Suggested routes
- `/googlesso/account/login`
- `/googlesso/account/callback`

### Expected Magento integration points
- customer login page layout/template or block
- customer session service
- customer repository/service contracts
- Magento config system for client ID / secret / redirect URI

---

## 12. Configuration Requirements

Admin configuration should provide at least:

- Enable Google SSO (yes/no)
- Google Client ID
- Google Client Secret
- Redirect URI (display-only or generated)
- Optional: default redirect target after login

Suggested config location:
- Stores → Configuration → Customers → Google SSO

---

## 13. Main Success Flow

1. Customer opens storefront login page
2. Customer clicks "Sign in with Google"
3. Magento redirects customer to Google
4. Customer authenticates and consents
5. Google redirects back to Magento callback endpoint
6. Magento validates callback and obtains identity information
7. Magento checks whether customer email already exists
8. If exists, Magento loads existing customer
9. If not, Magento creates new customer
10. Magento creates storefront customer session
11. Magento redirects customer to intended destination
12. Customer is now logged in

---

## 14. Alternate Flows

### AF-1: Google login cancelled
- Customer cancels on Google side
- Magento redirects back to login page
- Show message: login cancelled

### AF-2: Missing email from provider
- Google response does not contain usable email
- Magento rejects login
- Show error message
- No customer created

### AF-3: Existing customer email conflict with invalid state
- Callback state invalid or expired
- Magento rejects request
- Show error message
- No login

### AF-4: Customer starts from checkout
- Customer clicks Google login during checkout
- After successful login, redirect back to checkout flow

---

## 15. Edge Cases

- Existing Magento customer has no first name / last name
- Google provides first name only
- Customer account exists but is disabled/inactive
- Repeated callback hit or callback refresh
- Customer already logged in and clicks Google login again
- Guest cart exists before login and must merge into customer cart

---

## 16. Data Mapping

### Google → Magento Customer
- Google email → customer email
- Google given_name → firstname
- Google family_name → lastname

If first/last name unavailable:
- use safe fallback values if required by Magento validation

---

## 17. Acceptance Criteria

### AC-1
Customer can see "Sign in with Google" on storefront login page.

### AC-2
Clicking the button redirects to Google authentication page.

### AC-3
Existing Magento customer with matching email is logged in successfully.

### AC-4
New Magento customer is created automatically when email does not exist.

### AC-5
After login, customer session behaves like normal Magento customer login.

### AC-6
Customer can access My Account after successful Google login.

### AC-7
Customer can use Google login during checkout and continue checkout as logged-in user.

### AC-8
Failure scenarios return user-friendly errors without broken session state.

### AC-9
Feature can be enabled/disabled from Magento admin config.

### AC-10
No Magento core files are modified.

---

## 18. Verification Checklist

- [ ] Google login button appears on storefront login page
- [ ] Redirect to Google works
- [ ] Callback endpoint works
- [ ] Existing customer login works
- [ ] New customer creation works
- [ ] Customer session is created
- [ ] Account dashboard loads after login
- [ ] Checkout redirect works after login from checkout
- [ ] Error handling works for invalid callback
- [ ] Admin config can enable/disable feature

---

## 19. Deliverables Expected from Implementation

Claude should generate:
1. Magento module skeleton
2. routes
3. controllers
4. config.xml / system.xml / default.xml as needed
5. dependency injection wiring
6. Google OAuth service class
7. customer login/create service class
8. login button rendering on storefront
9. setup/enable instructions
10. verification steps

---

## 20. Notes for Executor

- Do not start implementation immediately
- First generate an implementation plan
- Keep all custom code inside the custom module only
- Prefer minimal viable implementation first
- After initial implementation, provide walkthrough and verification steps