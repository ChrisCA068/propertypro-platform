# Instructions

- Following Playwright test failed.
- Explain why, be concise, respect Playwright best practices.
- Provide a snippet of code with the fix, if possible.

# Test info

- Name: tests\E2E\propertypro.spec.ts >> Admin plot timestamp format >> admin sees ISO‑8601 timestamp for reserved plot
- Location: tests\E2E\propertypro.spec.ts:52:3

# Error details

```
Test timeout of 30000ms exceeded.
```

```
Error: page.fill: Test timeout of 30000ms exceeded.
Call log:
  - waiting for locator('input[name="email"]')

```

# Page snapshot

```yaml
- generic [ref=e3]:
  - generic [ref=e4]:
    - link "PropertyPro PRO Asset Syndication" [ref=e6] [cursor=pointer]:
      - /url: /
      - generic [ref=e12]:
        - generic [ref=e13]:
          - generic [ref=e14]: PropertyPro
          - generic [ref=e15]: PRO
        - generic [ref=e16]: Asset Syndication
    - generic [ref=e17]:
      - generic [ref=e18]: Institutional Wealth Infrastructure
      - heading "Legally Documented Real Estate Syndication & Fractional Investment." [level=1] [ref=e20]
      - paragraph [ref=e21]: PropertyPro connects investors and property partners with Nigerian real estate opportunities. Ownership interests are supported by the applicable legal documentation and ownership structure.
      - generic [ref=e22]:
        - generic [ref=e23]:
          - generic [ref=e24]: ✓
          - generic [ref=e25]: Legal Title Due Diligence Enforced
        - generic [ref=e26]:
          - generic [ref=e27]: ✓
          - generic [ref=e28]: Automated Rental Yields & Distribution Engine
        - generic [ref=e29]:
          - generic [ref=e30]: ✓
          - generic [ref=e31]: Audited NGN Double-Entry Ledgers with Zero Mock Balances
    - generic [ref=e32]:
      - generic [ref=e33]: © 2026 PropertyPro Technology Limited
      - generic [ref=e34]: Secured Asset Infrastructure
  - generic [ref=e35]:
    - link "← Back to Platform Home" [ref=e37] [cursor=pointer]:
      - /url: /
      - generic [ref=e38]: ←
      - text: Back to Platform Home
    - generic [ref=e39]:
      - generic [ref=e40]:
        - heading "Investor & Partner Sign In" [level=2] [ref=e41]
        - paragraph [ref=e42]: Access your legally documented real estate portfolio and earnings.
      - generic [ref=e44]:
        - generic [ref=e45]:
          - generic [ref=e46]: Email Address
          - textbox "Email Address" [active] [ref=e47]:
            - /placeholder: name@example.com
        - generic [ref=e48]:
          - generic [ref=e49]:
            - generic [ref=e50]: Password
            - link "Forgot password?" [ref=e51] [cursor=pointer]:
              - /url: http://127.0.0.1:8000/forgot-password
          - textbox "Password" [ref=e52]:
            - /placeholder: ••••••••
        - generic [ref=e54] [cursor=pointer]:
          - checkbox "Remember this browser session" [ref=e55]
          - generic [ref=e56]: Remember this browser session
        - button "Sign In to PropertyPro →" [ref=e58] [cursor=pointer]
        - generic [ref=e59]:
          - paragraph [ref=e60]:
            - text: New to PropertyPro?
            - link "Create Investor Account" [ref=e61] [cursor=pointer]:
              - /url: http://127.0.0.1:8000/register
          - paragraph [ref=e62]:
            - text: Are you a licensed real estate partner?
            - link "Register as an Affiliate Agent" [ref=e63] [cursor=pointer]:
              - /url: http://127.0.0.1:8000/register/agent
    - generic [ref=e64]:
      - generic [ref=e65]:
        - generic [ref=e66]: 🔒 Protected access to your PropertyPro account.
        - generic [ref=e67]: •
        - generic [ref=e68]: NGN Financial Infrastructure
      - paragraph [ref=e69]: Double-Entry Ledger Verified Real Estate Platform
```

# Test source

```ts
  1  | import { test, expect } from '@playwright/test';
  2  | 
  3  | /**
  4  |  * End‑to‑end tests for PropertyPro marketplace and admin workflows.
  5  |  * Assumptions:
  6  |  *  - A test user with email `testuser@example.com` and password `password` exists.
  7  |  *  - The application is running locally at http://127.0.0.1:8000.
  8  |  *  - The admin user `admin@example.com` / `adminpass` exists for admin checks.
  9  |  */
  10 | 
  11 | test.describe('Marketplace reservation flow', () => {
  12 |   test('verified user can reserve a plot', async ({ page }) => {
  13 |     // Log in as verified user
  14 |     await page.goto('http://127.0.0.1:8000/login');
  15 |     await page.fill('input[name="email"]', 'testuser@example.com');
  16 |     await page.fill('input[name="password"]', 'password');
  17 |     await page.click('button:has-text("Log in")');
  18 |     await expect(page).toHaveURL(/dashboard/);
  19 | 
  20 |     // Navigate to a property page (first property in list)
  21 |     await page.goto('http://127.0.0.1:8000/properties');
  22 |     const firstProperty = page.locator('a[href*="/properties/"]').first();
  23 |     await firstProperty.click();
  24 | 
  25 |     // Reserve the first available plot
  26 |     const reserveBtn = page.locator('button:has-text("Reserve Plot")').first();
  27 |     await reserveBtn.click();
  28 |     // Confirm reservation succeeded (toast or success message)
  29 |     await expect(page.locator('.toast-success')).toBeVisible();
  30 |   });
  31 | 
  32 |   test('unverified user cannot reserve a plot', async ({ page }) => {
  33 |     // Log in as unverified user (same credentials but account not verified)
  34 |     await page.goto('http://127.0.0.1:8000/login');
  35 |     await page.fill('input[name="email"]', 'unverified@example.com');
  36 |     await page.fill('input[name="password"]', 'password');
  37 |     await page.click('button:has-text("Log in")');
  38 |     await expect(page).toHaveURL(/dashboard/);
  39 | 
  40 |     // Attempt to reserve a plot
  41 |     await page.goto('http://127.0.0.1:8000/properties');
  42 |     const firstProperty = page.locator('a[href*="/properties/"]').first();
  43 |     await firstProperty.click();
  44 |     const reserveBtn = page.locator('button:has-text("Reserve Plot")').first();
  45 |     await reserveBtn.click();
  46 |     // Expect an error or redirect to verification page
  47 |     await expect(page.locator('.alert-danger, .verification-needed')).toBeVisible();
  48 |   });
  49 | });
  50 | 
  51 | test.describe('Admin plot timestamp format', () => {
  52 |   test('admin sees ISO‑8601 timestamp for reserved plot', async ({ page }) => {
  53 |     // Log in as admin
  54 |     await page.goto('http://127.0.0.1:8000/login');
> 55 |     await page.fill('input[name="email"]', 'admin@example.com');
     |                ^ Error: page.fill: Test timeout of 30000ms exceeded.
  56 |     await page.fill('input[name="password"]', 'adminpass');
  57 |     await page.click('button:has-text("Log in")');
  58 |     await expect(page).toHaveURL(/dashboard/);
  59 | 
  60 |     // Navigate to admin plots page
  61 |     await page.goto('http://127.0.0.1:8000/admin/plots');
  62 |     // Find a plot row and verify the timestamp column matches ISO‑8601
  63 |     const timestampCell = page.locator('td.timestamp').first();
  64 |     const text = await timestampCell.textContent();
  65 |     const isoRegex = /\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?Z/;
  66 |     expect(text?.trim()).toMatch(isoRegex);
  67 |   });
  68 | });
  69 | 
```