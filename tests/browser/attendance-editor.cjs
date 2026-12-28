// Run only against the disposable app on port 8081 after tests/integration/prepare.php.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');

(async () => {
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage({ viewport: { width: 1280, height: 960 } });
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  const editor = page.locator('[data-attendance-editor][open]');
  const card = page.locator('.attendance-card[headline="Siswa Uji Satu"]');
  const note = editor.locator('m-text-field[name="admin_note"] textarea');
  const save = editor.getByRole('button', { name: 'Simpan Absensi', exact: true });
  const status = value => editor.locator('m-radios label').filter({ hasText: value === 'pending' ? 'Menunggu' : 'Dikonfirmasi / Disetujui' });
  const loaded = () => page.waitForFunction(() => document.querySelector('[data-tab-panel="admin-attendance"]').getAttribute('aria-busy') === 'false');
  const isUpdate = response => /\/api\/admin\/attendance\/\d+$/.test(response.url()) && response.request().method() === 'POST';
  let writes = 0;
  page.on('request', request => { if (/\/api\/admin\/attendance\/\d+$/.test(request.url()) && request.method() === 'POST') writes++; });
  try {
    await page.goto('http://localhost:8081/login');
    await page.locator('m-text-field[name="identifier"] input').fill('test1');
    await page.locator('m-text-field[name="password"] input').fill('attendance-test-only');
    await page.getByRole('button', { name: 'Masuk ke TugasMOT', exact: true }).click();
    await page.waitForURL('**/admin/dashboard');
    await page.goto('http://localhost:8081/admin/attendance?date_from=2020-02-10&date_to=2020-02-10');
    await card.waitFor();
    await loaded();
    if (await card.getByRole('button', { name: 'Catat Absensi', exact: true }).count()) {
      await card.getByRole('button', { name: 'Catat Absensi', exact: true }).click();
      const saved = page.waitForResponse(response => response.url().endsWith('/api/admin/attendance') && response.request().method() === 'POST');
      await save.click();
      assert.equal((await saved).ok(), true);
      await editor.waitFor({ state: 'hidden' });
      await loaded();
    }
    await card.getByRole('button', { name: 'Edit', exact: true }).click();
    await editor.locator('[name="type"]').selectOption('leave');
    await editor.locator('m-text-field[name="reason"] textarea').fill('');
    const beforeReasonValidation = writes;
    await save.click();
    await editor.locator('[data-editor-error]').waitFor();
    assert.equal(writes, beforeReasonValidation, 'Missing leave reason does not send a request');
    assert.equal(await editor.locator('m-text-field[name="reason"]').getAttribute('error'), '');
    await editor.locator('m-text-field[name="reason"] textarea').fill('Izin uji tanpa catatan pembimbing');
    await status('approved').click();
    assert.equal(await note.inputValue(), '');
    assert.equal(await editor.locator('m-text-field[name="admin_note"]').getAttribute('required'), null);
    const leaveApproved = page.waitForResponse(isUpdate);
    await save.click();
    assert.equal((await leaveApproved).ok(), true, 'Leave approval succeeds without admin_note');
    await editor.waitFor({ state: 'hidden' });
    await loaded();
    await card.getByText('Izin Disetujui', { exact: true }).waitFor();
    assert.equal(await card.locator('.admin-note-box').count(), 0, 'Empty admin_note does not render note box');

    await card.getByRole('button', { name: 'Edit', exact: true }).click();
    await editor.locator('[name="type"]').selectOption('present');
    await status('pending').click();
    assert.equal(await editor.locator('m-radios input[value="rejected"]').isDisabled(), true);
    assert.equal(await note.inputValue(), '');
    const resetWithoutNote = page.waitForResponse(isUpdate);
    await save.click();
    assert.equal((await resetWithoutNote).ok(), true, 'Correction succeeds without admin_note');
    await editor.waitFor({ state: 'hidden' });
    await loaded();

    await card.getByRole('button', { name: 'Edit', exact: true }).click();
    await editor.locator('[name="type"]').selectOption('present');
    await status('pending').click();
    await note.fill('Persiapan uji konfirmasi langsung');
    const reset = page.waitForResponse(isUpdate);
    await save.click();
    assert.equal((await reset).ok(), true);
    await editor.waitFor({ state: 'hidden' });
    await loaded();

    await card.getByRole('button', { name: 'Riwayat', exact: true }).click();
    const history = page.locator('[data-history-dialog][open]');
    await history.locator('.attendance-history-entry').first().waitFor();
    const auditCount = await history.locator('.attendance-history-entry').count();
    await history.getByRole('button', { name: 'Tutup', exact: true }).click();
    await page.waitForTimeout(200);
    assert.equal(await card.getByRole('checkbox', { name: 'Konfirmasi hadir' }).count(), 0, 'No direct confirmation checkbox');
    const beforeApproval = writes;
    await card.getByRole('button', { name: 'Edit', exact: true }).click();
    await editor.locator('[name="type"]').selectOption('present');
    await status('approved').click();
    assert.equal(await note.inputValue(), '', 'Previous note is not reused as approval explanation');
    assert.ok((await editor.locator('[data-editor-previous-note]').textContent()).includes('Persiapan uji konfirmasi langsung'));
    await note.fill('Konfirmasi kehadiran melalui dialog');
    const approved = page.waitForResponse(isUpdate);
    await save.click();
    assert.equal((await approved).ok(), true);
    await editor.waitFor({ state: 'hidden' });
    await loaded();
    assert.equal(writes, beforeApproval + 1);
    await card.getByText('Hadir Terkonfirmasi', { exact: true }).waitFor();
    await card.locator('.admin-note-box').getByText('Konfirmasi kehadiran melalui dialog', { exact: true }).waitFor();
    await card.getByRole('button', { name: 'Riwayat', exact: true }).click();
    await history.locator('.attendance-history-entry').first().waitFor();
    assert.equal(await history.locator('.attendance-history-entry').count(), auditCount + 1);
    await history.getByRole('button', { name: 'Tutup', exact: true }).click();
    await page.waitForTimeout(200);

    await card.getByRole('button', { name: 'Edit', exact: true }).click();
    await editor.locator('[name="type"]').selectOption('present');
    await status('pending').click();
    assert.equal(await note.inputValue(), '', 'Previous note is not reused as correction explanation');
    assert.ok((await editor.locator('[data-editor-previous-note]').textContent()).includes('Konfirmasi kehadiran melalui dialog'));
    const beforeUndo = writes;
    await editor.getByRole('button', { name: 'Batal', exact: true }).click();
    await editor.waitFor({ state: 'hidden' });
    assert.equal(writes, beforeUndo, 'Cancelling undo does not send a request');
    await card.getByText('Hadir Terkonfirmasi', { exact: true }).waitFor();
    await page.waitForTimeout(200);

    await card.getByRole('button', { name: 'Edit', exact: true }).click();
    await note.fill('Catatan tetap ada ketika server menolak');
    const updatePath = '**/api/admin/attendance/*';
    await page.route(updatePath, async route => {
      if (route.request().method() !== 'POST') return route.continue();
      await new Promise(resolve => setTimeout(resolve, 700));
      await route.fulfill({ status: 422, contentType: 'application/json', body: JSON.stringify({ message: 'Validasi uji popup' }) });
    });
    const beforeFailure = writes;
    await save.click();
    await editor.locator('.form-loading-bar:visible').waitFor();
    assert.equal(await editor.locator('[data-editor-close] button').isDisabled(), true);
    await page.keyboard.press('Escape');
    assert.equal(await editor.count(), 1, 'Escape cannot dismiss a saving dialog');
    await editor.locator('form').dispatchEvent('submit');
    await editor.getByText('Validasi uji popup', { exact: true }).waitFor();
    assert.equal(writes, beforeFailure + 1, 'Repeated submit is ignored while saving');
    assert.equal(await note.inputValue(), 'Catatan tetap ada ketika server menolak');
    assert.equal(await editor.locator('.form-loading-bar').isVisible(), false);
    await page.unroute(updatePath);
    await page.route(updatePath, route => route.request().method() === 'POST'
      ? route.fulfill({ status: 409, contentType: 'application/json', body: JSON.stringify({ message: 'Versi uji sudah berubah' }) })
      : route.continue());
    await save.click();
    await editor.waitFor({ state: 'hidden' });
    await loaded();
    await page.getByText('Versi uji sudah berubah', { exact: true }).waitFor();
    await page.unroute(updatePath);
    await card.getByRole('button', { name: 'Edit', exact: true }).click();
    assert.equal(await note.inputValue(), '');
    assert.equal(await editor.locator('[data-editor-error]').isVisible(), false);
    await page.setViewportSize({ width: 390, height: 844 });
    await page.waitForTimeout(600);
    await page.screenshot({ path: '/tmp/tugasmot-attendance-edit-popup.png', fullPage: true });
    await editor.getByRole('button', { name: 'Batal', exact: true }).click();
    assert.deepEqual(errors, []);
    console.log('PASS: dialog approval with one audit, explicit undo, Material popup validation/loading, duplicate-submit guard, retained input on 422, and safe refresh on 409.');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
