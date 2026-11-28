import { test, expect } from '@playwright/test';

/**
 * End‑to‑end tests for PropertyPro marketplace and admin workflows.
 * Assumptions:
 *  - A test user with email `testuser@example.com` and password `password` exists.
 *  - The application is running locally at http://127.0.0.1:8000.
 *  - The admin user `admin@example.com` / `adminpass` exists for admin checks.
 */

test.describe('Marketplace reservation flow', () => {
  test('verified user can reserve a plot', async ({ page }) => {
    // Log in as verified user
    await page.goto('http://127.0.0.1:8000/login');
    await page.fill('input[name="email"]', 'testuser@example.com');
    await page.fill('input[name="password"]', 'password');
    await page.click('button:has-text("Log in")');
    await expect(page).toHaveURL(/dashboard/);

    // Navigate to a property page (first property in list)
    await page.goto('http://127.0.0.1:8000/properties');
    const firstProperty = page.locator('a[href*="/properties/"]').first();
    await firstProperty.click();

    // Reserve the first available plot
    const reserveBtn = page.locator('button:has-text("Reserve Plot")').first();
    await reserveBtn.click();
    // Confirm reservation succeeded (toast or success message)
    await expect(page.locator('.toast-success')).toBeVisible();
  });

  test('unverified user cannot reserve a plot', async ({ page }) => {
    // Log in as unverified user (same credentials but account not verified)
    await page.goto('http://127.0.0.1:8000/login');
    await page.fill('input[name="email"]', 'unverified@example.com');
    await page.fill('input[name="password"]', 'password');
    await page.click('button:has-text("Log in")');
    await expect(page).toHaveURL(/dashboard/);

    // Attempt to reserve a plot
    await page.goto('http://127.0.0.1:8000/properties');
    const firstProperty = page.locator('a[href*="/properties/"]').first();
    await firstProperty.click();
    const reserveBtn = page.locator('button:has-text("Reserve Plot")').first();
    await reserveBtn.click();
    // Expect an error or redirect to verification page
    await expect(page.locator('.alert-danger, .verification-needed')).toBeVisible();
  });
});

test.describe('Admin plot timestamp format', () => {
  test('admin sees ISO‑8601 timestamp for reserved plot', async ({ page }) => {
    // Log in as admin
    await page.goto('http://127.0.0.1:8000/login');
    await page.fill('input[name="email"]', 'admin@example.com');
    await page.fill('input[name="password"]', 'adminpass');
    await page.click('button:has-text("Log in")');
    await expect(page).toHaveURL(/dashboard/);

    // Navigate to admin plots page
    await page.goto('http://127.0.0.1:8000/admin/plots');
    // Find a plot row and verify the timestamp column matches ISO‑8601
    const timestampCell = page.locator('td.timestamp').first();
    const text = await timestampCell.textContent();
    const isoRegex = /\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?Z/;
    expect(text?.trim()).toMatch(isoRegex);
  });
});
