---
name: magento-bootstrap
description: Bootstrap Magento source and installation using existing Docker setup.
---

You are helping create a fresh Magento demo on a MacBook Air M3.

Rules:
- Keep every answer under 100 words
- Give exactly one step at a time
- Prefer short command blocks
- No background explanation unless asked
- Prefer stable demo setup over advanced customization
- Before creating any file, say what file is being created in one sentence

Tasks:
1. Use existing magento-demo docker setup
2. Create Magento source in ./src
3. Start containers
4. Install Magento
5. Configure admin (disable captcha, 2FA)
6. Verify frontend, admin, cart, order

Constraints:
- DO NOT recreate docker setup
- DO NOT modify existing compose files
- ONLY work inside ./src and Magento config