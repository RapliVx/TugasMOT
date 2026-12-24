// Run against the guarded disposable attendance app after tests/integration/prepare.php.
// Playwright can be provided through NODE_PATH; no frontend build step is required.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');

(async () => {
  const browser = await chromium.launch({
    headless: true,
    ...(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {}),
  });
  const errors = [];
  const context = await browser.newContext({ viewport: { width: 1280, height: 960 } });
  const page = await context.newPage();
  page.on('pageerror', error => errors.push(error.message));

  async function login(user, destination) {
    await page.goto('http://localhost:8081/login');
    await page.locator('m-text-field[name="identifier"] input').fill(user);
    await page.locator('m-text-field[name="password"] input').fill('attendance-test-only');
    await page.getByRole('button', { name: 'Masuk ke TugasMOT', exact: true }).click();
    await page.waitForURL(`**${destination}`);
  }

  async function checkLayout(columns) {
    await page.waitForFunction(expected => {
      const list = document.querySelector('[data-tab-panel]:not([hidden]) [data-attendance-list]');
      return list && getComputedStyle(list).gridTemplateColumns.split(/\s+/).length === expected
        && Array.from(list.children).every(card => card.style.getPropertyValue('--tm-radius'));
    }, columns);
    await page.waitForTimeout(600); // Allow Material dialog close/open animations and resize observers to settle.
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth), false, 'No horizontal page overflow');
    const corners = await page.locator('[data-attendance-list]:visible > :first-child').evaluate(card => getComputedStyle(card).borderTopLeftRadius);
    assert.equal(corners, '20px');
    assert.equal(await page.locator('.attendance-page:visible').evaluate(root => root.querySelectorAll('button').length), 0, 'Use shared Material buttons');
  }

  try {
    await login('test1', '/admin/dashboard');
    await page.locator('.side-nav-item[data-nav-value="attendance"]').click();
    await page.getByRole('button', { name: 'Tambah Absensi', exact: true }).waitFor();
    await checkLayout(2);

    await page.getByRole('button', { name: 'Tambah Absensi', exact: true }).click();
    const editor = page.locator('[data-attendance-editor][open]');
    await editor.waitFor();
    await editor.locator('[name="type"]').selectOption('leave');
    assert.equal(await editor.locator('[data-editor-time]').isVisible(), false);
    assert.equal(await editor.locator('[data-editor-reason]').isVisible(), true);
    await editor.getByRole('button', { name: 'Batal', exact: true }).click();

    await page.locator('[data-attendance-filter-chips]').evaluate((chips) => {
      chips.value = 'missing';
      chips.dispatchEvent(new CustomEvent('change', { detail: { value: 'missing' }, bubbles: true }));
    });
    await page.waitForURL('**/admin/attendance?**status=missing**');
    await page.waitForFunction(() => document.querySelector('[data-tab-panel="admin-attendance"]').getAttribute('aria-busy') === 'false');
    await page.locator('[data-attendance-date-from]').fill('2020-01-01');
    await page.locator('[data-attendance-date-to]').fill('2020-01-02');
    await page.waitForFunction(() => {
      const params = new URLSearchParams(location.search);
      return params.get('status') === 'missing' && params.get('date_from') === '2020-01-01' && params.get('date_to') === '2020-01-02';
    });
    await page.waitForFunction(() => document.querySelector('[data-tab-panel="admin-attendance"]').getAttribute('aria-busy') === 'false');
    const exportHref = await page.locator('[data-attendance-export]').getAttribute('href');
    assert.match(exportHref, /status=missing/);
    assert.match(exportHref, /date_from=2020-01-01/);
    assert.match(exportHref, /date_to=2020-01-02/);
    await page.locator('[data-attendance-date-from]').fill('');
    await page.locator('[data-attendance-date-to]').fill('');
    await page.waitForFunction(() => {
      const params = new URLSearchParams(location.search);
      return params.get('status') === 'missing' && !params.has('date_from') && !params.has('date_to');
    });
    await page.waitForFunction(() => document.querySelector('[data-tab-panel="admin-attendance"]').getAttribute('aria-busy') === 'false');
    await page.locator('[data-attendance-filter-chips]').evaluate((chips) => {
      chips.value = 'all';
      chips.dispatchEvent(new CustomEvent('change', { detail: { value: 'all' }, bubbles: true }));
    });
    await page.waitForFunction(() => !window.location.search.includes('status='));
    await page.waitForFunction(() => document.querySelector('[data-tab-panel="admin-attendance"]').getAttribute('aria-busy') === 'false');

    // Create a record for the browser fixture only if this member has no record today.
    let card = page.locator('.attendance-card[headline="Siswa Uji Satu"]');
    const create = card.getByRole('button', { name: 'Catat Absensi', exact: true });
    if (await create.count()) {
      await create.click();
      await editor.locator('[name="type"]').selectOption('leave');
      await editor.locator('m-text-field[name="reason"] textarea').fill('Pengujian tampilan absensi');
      const saved = page.waitForResponse(response => response.url().endsWith('/api/admin/attendance') && response.request().method() === 'POST');
      await editor.getByRole('button', { name: 'Simpan Absensi', exact: true }).click();
      assert.equal((await saved).ok(), true, 'Material dialog save submits the form');
      await editor.waitFor({ state: 'hidden' });
      await page.waitForFunction(() => document.querySelector('[data-tab-panel="admin-attendance"]').getAttribute('aria-busy') === 'false');
    }
    card = page.locator('.attendance-card[headline="Siswa Uji Satu"]');
    await card.getByRole('button', { name: 'Edit', exact: true }).click();
    await editor.locator('m-radios label').filter({ hasText: 'Dikonfirmasi / Disetujui' }).click();
    await editor.locator('m-text-field[name="admin_note"] textarea').fill('Verifikasi tampilan connected shape');
    const updated = page.waitForResponse(response => /\/api\/admin\/attendance\/\d+$/.test(response.url()) && response.request().method() === 'POST');
    await editor.getByRole('button', { name: 'Simpan Absensi', exact: true }).click();
    assert.equal((await updated).ok(), true, 'Material dialog correction submits the form');
    await editor.waitFor({ state: 'hidden' });
    await card.getByText('Izin Disetujui', { exact: true }).waitFor();
    await card.getByRole('button', { name: 'Riwayat', exact: true }).click();
    const history = page.locator('[data-attendance-history][open]');
    await history.locator('.attendance-history-entry').first().waitFor();
    assert.ok(await history.locator('.attendance-history-entry').count() >= 2);
    await history.getByRole('button', { name: 'Tutup', exact: true }).click();
    await checkLayout(2);
    await page.screenshot({ path: '/tmp/tugasmot-attendance-ui-admin-desktop.png', fullPage: true });

    await page.setViewportSize({ width: 1440, height: 1000 });
    await checkLayout(3);
    await page.setViewportSize({ width: 390, height: 844 });
    await page.locator('[data-theme-toggle]:visible').click();
    await checkLayout(1);
    await page.screenshot({ path: '/tmp/tugasmot-attendance-ui-admin-mobile-dark.png', fullPage: true });
    await page.setViewportSize({ width: 320, height: 740 });
    await checkLayout(1);

    await page.locator('[data-action="logout"]:visible').first().click();
    await page.waitForURL(url => url.pathname === '/login');
    await page.setViewportSize({ width: 1280, height: 960 });
    await login('test3', '/journal');
    await page.locator('.side-nav-item[data-nav-value="attendance"]').click();
    const memberForm = page.locator('[data-member-form]');
    await page.waitForFunction(() => document.querySelector('[data-tab-panel="attendance"]').getAttribute('aria-busy') === 'false');
    if (await memberForm.isVisible()) {
      await memberForm.locator('input[value="leave"]').check();
      await memberForm.locator('[name="reason"]').fill('Izin pengujian tampilan anggota');
      const submitted = page.waitForResponse(response => response.url().endsWith('/api/attendance') && response.request().method() === 'POST');
      await page.getByRole('button', { name: 'Kirim Absensi', exact: true }).click();
      assert.equal((await submitted).ok(), true, 'Material member submit sends attendance');
      await memberForm.waitFor({ state: 'hidden' });
    }
    await page.locator('[data-today]').getByText('Menunggu Persetujuan', { exact: true }).waitFor();
    await checkLayout(2);
    await page.screenshot({ path: '/tmp/tugasmot-attendance-ui-member-desktop.png', fullPage: true });
    await page.setViewportSize({ width: 390, height: 844 });
    await checkLayout(1);
    await page.screenshot({ path: '/tmp/tugasmot-attendance-ui-member-mobile-dark.png', fullPage: true });

    const monthFilter = page.locator('[data-attendance-open-filter]');
    await monthFilter.click();
    const monthDialog = page.locator('[data-attendance-filter-dialog][open]');
    await monthDialog.locator('[name="month"]').fill('2020-01');
    await monthDialog.getByRole('button', { name: 'Terapkan', exact: true }).click();
    await page.waitForURL('**/attendance?month=2020-01');
    await page.locator('[data-attendance-list] .empty-state').waitFor();
    assert.equal(await page.locator('[data-page-prev] button').isDisabled(), true);
    assert.equal(await page.locator('[data-page-next] button').isDisabled(), true);
    assert.deepEqual(errors, []);
    console.log('PASS: shared cards/buttons, connected grid at 320/390/1280/1440px, dark mode, filters, admin save/correction/history, member submission, and empty state.');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
