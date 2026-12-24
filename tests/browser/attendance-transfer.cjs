// Disposable app only. Run the PHP suite first to reset attendance fixtures.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');

(async () => {
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage({ viewport: { width: 1280, height: 960 } });
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  const base = 'http://localhost:8081';
  const header = 'username,attendance_date,type,status,check_in_at,reason,admin_note\n';
  const csv = header + Array.from({ length: 12 }, (_, i) => `test2,2010-01-${String(i + 1).padStart(2, '0')},leave,approved,,Kunjungan dokter,Impor pengujian`).join('\n');
  const file = content => ({ name: 'attendance.csv', mimeType: 'text/csv', buffer: Buffer.from(content) });
  try {
    await page.goto(`${base}/login`);
    await page.locator('m-text-field[name="identifier"] input').fill('test1');
    await page.locator('m-text-field[name="password"] input').fill('attendance-test-only');
    await page.getByRole('button', { name: 'Masuk ke TugasMOT', exact: true }).click();
    await page.waitForURL('**/admin/dashboard');
    await page.locator('.side-nav-item[data-nav-value="export"]').click();
    await page.waitForURL('**/admin/export*');
    await page.waitForFunction(() => document.querySelector('[data-export-form]')?.getAttribute('aria-busy') === 'false');
    const report = page.locator('[data-export-form]');
    await report.locator('[name="report"]').selectOption('attendance');
    const download = page.locator('[data-export-download]');
    assert.equal(await download.getAttribute('href'), null, 'Changing filters invalidates download');
    await report.locator('[name="date_from"]').fill('2010-01-01');
    await report.locator('[name="date_to"]').fill('2010-01-12');
    await report.getByRole('button', { name: 'Tampilkan Pratinjau' }).click();
    await page.waitForFunction(() => document.querySelector('[data-export-download]')?.getAttribute('aria-disabled') === 'false');
    assert.equal(await page.locator('[data-export-table] tbody tr').count(), 10);
    assert.match(await page.locator('[data-export-message]').textContent(), /24 baris cocok/);
    assert.match(await download.getAttribute('href'), /^\/admin\/attendance\/export\?/);
    const downloaded = page.waitForEvent('download');
    await download.click();
    const exported = await downloaded;
    assert.match(exported.suggestedFilename(), /\.csv$/);
    const response = await page.request.get(`${base}${await download.getAttribute('href')}`);
    assert.equal(response.status(), 200);
    const body = await response.body();
    assert.equal(body.subarray(0, 3).toString('hex'), 'efbbbf');
    assert.equal(body.toString().trim().split('\n').length, 25, 'Download is not limited to 10 preview rows');
    const upload = page.locator('[name="csv_file"]');
    await upload.setInputFiles(file(header + 'unknown,2010-01-01,leave,pending,,Sakit,\n'));
    await page.getByRole('button', { name: 'Periksa CSV', exact: true }).click();
    await page.waitForFunction(() => document.querySelector('[data-import-form]')?.getAttribute('aria-busy') === 'false');
    assert.equal(await page.getByRole('button', { name: 'Impor Absensi', exact: true }).isDisabled(), true);
    assert.match(await page.locator('[data-import-table]').textContent(), /tidak ditemukan/);
    await upload.setInputFiles(file(csv));
    await page.getByRole('button', { name: 'Periksa CSV', exact: true }).click();
    const confirm = page.getByRole('button', { name: 'Impor Absensi', exact: true });
    await page.waitForFunction(() => !document.querySelector('[data-import-confirm]')?.disabled);
    assert.equal(await page.locator('[data-import-table] tbody tr').count(), 12);
    await confirm.click();
    const dialog = page.locator('[data-import-dialog][open]');
    await dialog.waitFor();
    await dialog.getByRole('button', { name: 'Batal', exact: true }).click();
    await dialog.waitFor({ state: 'hidden' });
    await confirm.click();
    const saved = page.waitForResponse(response => response.url().endsWith('/api/admin/attendance/import') && response.request().method() === 'POST');
    await dialog.getByRole('button', { name: 'Simpan Seluruh Absensi', exact: true }).click();
    assert.equal((await saved).status(), 201);
    await dialog.waitFor({ state: 'hidden' });
    await page.waitForFunction(() => document.querySelector('[data-import-form]')?.getAttribute('aria-busy') === 'false');
    assert.match(await page.locator('[data-import-message]').textContent(), /12 absensi baru/);
    assert.equal(await confirm.isDisabled(), true);
    await upload.setInputFiles(file(csv));
    await page.getByRole('button', { name: 'Periksa CSV', exact: true }).click();
    await page.waitForFunction(() => document.querySelector('[data-import-form]')?.getAttribute('aria-busy') === 'false');
    assert.match(await page.locator('[data-import-table]').textContent(), /akan diperbarui/);
    await page.waitForFunction(() => !document.querySelector('[data-import-confirm]')?.disabled);
    await confirm.click();
    const updatedDialog = page.locator('[data-import-dialog][open]');
    await updatedDialog.waitFor();
    assert.match(await updatedDialog.locator('[data-import-confirm-summary]').textContent(), /12 catatan yang sudah ada akan diperbarui/);
    const updated = page.waitForResponse(response => response.url().endsWith('/api/admin/attendance/import') && response.request().method() === 'POST');
    await updatedDialog.getByRole('button', { name: 'Simpan Seluruh Absensi', exact: true }).click();
    assert.equal((await updated).status(), 201);
    await updatedDialog.waitFor({ state: 'hidden' });
    await page.waitForFunction(() => document.querySelector('[data-import-form]')?.getAttribute('aria-busy') === 'false');
    assert.match(await page.locator('[data-import-message]').textContent(), /12 absensi diperbarui/);

    // The server binds confirmation to the original bytes, regardless of client UI.
    const csrf = async () => (await (await page.request.get(`${base}/api/session`)).json()).csrf;
    const token = await csrf();
    const other = header + 'test3,2010-02-01,leave,pending,,Sakit,\n';
    const previewResponse = await page.request.post(`${base}/api/admin/attendance/import-preview`, {
      headers: { 'X-CSRF-TOKEN': token.hash }, multipart: { csv_file: file(other) },
    });
    assert.equal(previewResponse.status(), 200);
    const preview = await previewResponse.json();
    const changed = await page.request.post(`${base}/api/admin/attendance/import`, {
      headers: { 'X-CSRF-TOKEN': preview.csrf.hash },
      multipart: { csv_file: file(other.replace('Sakit', 'Berubah')), preview_token: preview.preview_token, confirmed: '1' },
    });
    assert.equal(changed.status(), 409, 'Changed file rejected after valid preview');
    const noConfirm = await page.request.post(`${base}/api/admin/attendance/import`, {
      headers: { 'X-CSRF-TOKEN': (await changed.json()).csrf.hash },
      multipart: { csv_file: file(other), preview_token: preview.preview_token },
    });
    assert.equal(noConfirm.status(), 409, 'Explicit confirmation is mandatory');

    await page.setViewportSize({ width: 390, height: 844 });
    await page.emulateMedia({ colorScheme: 'dark' });
    await page.evaluate(() => document.documentElement.setAttribute('data-theme-mode', 'dark'));
    await page.screenshot({ path: '/tmp/tugasmot-export-mobile.png', fullPage: true });
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true, 'No horizontal page overflow');
    await page.locator('m-navigation-bar').getByRole('button', { name: 'Dashboard', exact: true }).click();
    await page.waitForURL('**/admin/dashboard');
    await page.locator('m-navigation-bar').getByRole('button', { name: 'Ekspor', exact: true }).click();
    await page.waitForURL('**/admin/export*');
    assert.deepEqual(errors, []);
    console.log('PASS: SPA export, preview/download, 12-row import and update with audit, invalid CSV, byte-bound confirmation, mobile layout.');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
