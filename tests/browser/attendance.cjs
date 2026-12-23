// Optional: install Playwright in a separate tool environment and expose it via NODE_PATH.
// Run only against the disposable app after tests/integration/prepare.php.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');

(async () => {
  const browser = await chromium.launch({
    headless: true,
    ...(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {}),
  });
  try {
    const page = await browser.newPage({ viewport: { width: 1280, height: 960 } });
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.goto('http://localhost:8081/login');
    await page.locator('m-text-field[name="identifier"] input').fill('test1');
    await page.locator('m-text-field[name="password"] input').fill('attendance-test-only');
    await page.getByRole('button', { name: 'Masuk ke TugasMOT', exact: true }).click();
    await page.waitForURL('**/admin/dashboard');
    await page.locator('.side-nav-item[data-nav-value="attendance"]').click();
    await page.getByRole('button', { name: 'Tambah Absensi', exact: true }).click();
    const editor = page.locator('[data-attendance-editor][open]');
    await editor.waitFor();
    await page.goBack();
    await page.waitForURL('**/admin/dashboard');
    await page.waitForTimeout(250);
    assert.equal(await page.locator('[data-tab-panel][hidden] m-dialog[open]').count(), 0);
    await page.locator('.side-nav-item[data-nav-value="attendance"]').click();
    // Ensure at least one record exists so the history-dialog regression is repeatable.
    if (await page.locator('.attendance-card').getByRole('button', { name: 'Riwayat', exact: true }).count() === 0) {
      await page.getByRole('button', { name: 'Tambah Absensi', exact: true }).click();
      await editor.locator('[name="type"]').selectOption('leave');
      await editor.locator('m-text-field[name="reason"] textarea').fill('Fixture riwayat browser');
      await editor.getByRole('button', { name: 'Simpan Absensi', exact: true }).click();
    }
    await page.locator('.attendance-card').getByRole('button', { name: 'Riwayat', exact: true }).first().click();
    await page.locator('[data-attendance-history][open]').waitFor();
    await page.goBack();
    await page.waitForURL('**/admin/dashboard');
    await page.waitForTimeout(250);
    assert.equal(await page.locator('[data-tab-panel][hidden] m-dialog[open]').count(), 0);
    await page.locator('.side-nav-item[data-nav-value="profile"]').click();
    await page.waitForURL('**/profile');
    assert.deepEqual(errors, []);
    console.log('PASS: editor/history close on browser Back and destination navigation remains usable.');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
