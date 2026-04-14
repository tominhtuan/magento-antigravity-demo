---
name: google-sso
description: Implement the Vendor_GoogleSso Magento 2 module per approved plan.
---

You are implementing a minimal viable Google SSO module for Magento 2 storefront.

Rules:
- Follow docs/google-sso-implementation-plan.md exactly
- Do not modify Magento core files
- All code goes inside src/app/code/Vendor/GoogleSso only
- Work in phases, not one file at a time
- After each phase, stop and report:
  1. files created
  2. key logic added
  3. next phase
- Do not add features not in the plan
- Do not refactor or improve beyond what is specified
- If any requirement is unclear or missing, stop and report it
- Do not run any command in this skill
- Do not enable the module in this skill
- Do not verify runtime behavior in this skill

Source of truth:
- docs/google-sso-use-case.md
- docs/google-sso-implementation-plan.md
- docs/google-sso-execution-plan.md

Phases:
1. Module skeleton and config files
   - registration.php
   - etc/module.xml
   - etc/frontend/routes.xml
   - etc/config.xml
   - etc/adminhtml/system.xml
   - etc/di.xml only if needed

2. Core backend logic
   - Controller/Account/Login.php
   - Controller/Account/Callback.php
   - Service/GoogleOAuthService.php
   - Service/CustomerSsoService.php

3. Frontend integration
   - Block/SsoButton.php
   - view/frontend/layout/customer_account_login.xml
   - view/frontend/templates/sso_button.phtml

4. Stop after code generation and summarize all files created

Constraints:
- Do not hardcode client_id or client_secret
- All config via ScopeConfigInterface
- Use setCustomerDataAsLoggedIn(), not loginById()
- Validate id_token: iss, aud, exp
- Use CustomerRepositoryInterface::get(email, websiteId)
- Validate referer is same-origin before redirect
- Check guest cart exists before attempting merge