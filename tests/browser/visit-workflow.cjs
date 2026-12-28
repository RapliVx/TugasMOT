// Disposable app only: run tests/integration/prepare.php first.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');

(async () => {
  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext({ viewport: { width: 1280, height: 960 }, serviceWorkers: 'block' });
  const page = await context.newPage();
  const base = 'http://localhost:8081';
  const errors = [];
  page.on('pageerror', (error) => errors.push(error.message));

  const api = (path, options = {}) => page.evaluate(async ({ path, options }) => {
    const { apiRequest } = await import('/assets/js/core/api.js');
    return apiRequest(path, { noCache: true, skipDedup: true, ...options });
  }, { path, options });

  const login = async (username, password, destination) => {
    await page.goto(`${base}/login`);
    await page.locator('m-text-field[name="identifier"] input').fill(username);
    await page.locator('m-text-field[name="password"] input').fill(password);
    await page.getByRole('button', { name: 'Masuk ke TugasMOT', exact: true }).click();
    await page.waitForURL((url) => url.pathname === destination);
  };

  const logout = async () => {
    await api('/api/auth/logout', { method: 'POST' });
  };

  const drawSignature = async (dialog) => {
    const box = await dialog.locator('canvas').boundingBox();
    assert.ok(box.width > 0 && box.height > 0, 'Signature canvas is visible');
    await page.mouse.move(box.x + box.width * 0.12, box.y + box.height * 0.7);
    await page.mouse.down();
    await page.mouse.move(box.x + box.width * 0.38, box.y + box.height * 0.25, { steps: 10 });
    await page.mouse.move(box.x + box.width * 0.72, box.y + box.height * 0.65, { steps: 10 });
    await page.mouse.up();
  };

  try {
    await login('test1', 'attendance-test-only', '/admin/dashboard');
    const stamp = Date.now();
    const password = 'visit-browser-only';
    const teacherUsername = `visitteacher${stamp}`;
    const teacher = (await api('/api/admin/users', {
      method: 'POST',
      body: {
        name: 'Guru Kunjungan Uji',
        username: teacherUsername,
        email: `${teacherUsername}@example.test`,
        password,
        role: 'teacher',
        is_active: 1,
      },
    })).user;
    const student = (await api('/api/admin/users', {
      method: 'POST',
      body: {
        name: 'Siswa Kunjungan Uji',
        username: `visitstudent${stamp}`,
        email: `visitstudent${stamp}@example.test`,
        password,
        role: 'student',
        supervisor_id: 1,
        teacher_id: teacher.id,
        is_active: 1,
      },
    })).user;
    await logout();

    // Stage 1: Teacher publishes scheduled visit with agenda only.
    await login(teacherUsername, password, '/admin/dashboard');
    await page.locator('.side-nav-item[data-nav-value="visits"]').click();
    await page.waitForURL('**/visits');
    await page.locator('[data-visit-create]').click();
    await page.waitForURL('**/visits/create');

    await page.locator('#visit-form [name="location"]').fill('PT Browser Kunjungan');
    await page.locator('.visit-student-option input[type="checkbox"]').first().check();
    await page.locator('#visit-form [name="agenda"]').fill('Monitoring progres PKL dan pengecekan logbook siswa.');
    assert.equal(await page.locator('[data-visit-result-section]').isHidden(), true, 'Result section hidden on schedule create');
    await page.getByRole('button', { name: 'Terbitkan Kunjungan', exact: true }).click();
    await page.waitForURL('**/visits');
    const scheduledCard = page.locator('.visit-card').filter({ hasText: 'PT Browser Kunjungan' }).first();
    await scheduledCard.waitFor();
    await scheduledCard.getByText('Dijadwalkan', { exact: true }).waitFor();

    // Stage 3: Teacher writes result and signs.
    await scheduledCard.getByRole('link', { name: 'Tulis Hasil', exact: true }).click();
    await page.waitForURL('**/visits/edit/*?mode=result');
    assert.equal(await page.locator('[data-visit-result-section]').isVisible(), true, 'Result section visible in result mode');
    await page.waitForFunction(() => document.querySelector('#visit-form [name="agenda"]')?.value.length > 0);
    await page.locator('#visit-form [name="summary"]').fill('Monitoring langsung progres PKL siswa di tempat industri.');
    await page.locator('#visit-form [name="follow_up"]').fill('Jadwalkan evaluasi kedua minggu depan.');
    await page.getByRole('button', { name: 'Simpan Hasil & Tanda Tangani', exact: true }).click();

    const teacherSigDialog = page.locator('m-dialog[data-visit-signature][open]');
    await teacherSigDialog.waitFor();
    await drawSignature(teacherSigDialog);
    await teacherSigDialog.locator('m-checkbox.attendance-confirm').click();
    await teacherSigDialog.getByRole('button', { name: 'Simpan Hasil & Tanda Tangani', exact: true }).click();
    await page.waitForURL('**/visits');
    await page.locator('.visit-card').filter({ hasText: 'PT Browser Kunjungan' }).first().getByText('Menunggu Pembimbing', { exact: true }).waitFor();
    await logout();

    // Supervisor requests revision.
    await login('test1', 'attendance-test-only', '/admin/dashboard');
    await page.goto(`${base}/visits`);
    const card = page.locator('.visit-card').filter({ hasText: 'PT Browser Kunjungan' }).first();
    await card.waitFor();
    await card.getByRole('button', { name: 'Minta Revisi', exact: true }).click();
    const revDialog = page.locator('m-dialog[data-visit-revision][open]');
    await revDialog.waitFor();
    await revDialog.locator('m-text-field[name="supervisor_feedback"] textarea').fill('Mohon tambahkan detail hasil uji aplikasi.');
    await revDialog.getByRole('button', { name: 'Kirim Permintaan Revisi', exact: true }).click();
    await revDialog.waitFor({ state: 'detached' });
    await card.getByText('Perlu Revisi', { exact: true }).waitFor();
    await logout();

    // Teacher edits result and re-signs.
    await login(teacherUsername, password, '/admin/dashboard');
    await page.goto(`${base}/visits`);
    const teacherCard = page.locator('.visit-card').filter({ hasText: 'PT Browser Kunjungan' }).first();
    await teacherCard.getByRole('link', { name: 'Perbaiki Hasil', exact: true }).click();
    await page.waitForURL('**/visits/edit/*');
    await page.locator('[data-visit-revision-banner]').getByText('Mohon tambahkan detail hasil uji aplikasi.').waitFor();
    await page.waitForFunction(() => document.querySelector('#visit-form [name="summary"]')?.value.length > 0);
    await page.locator('#visit-form [name="summary"]').fill('Monitoring langsung progres PKL dan hasil uji aplikasi sudah lengkap.');
    await page.getByRole('button', { name: 'Simpan Hasil & Tanda Tangani', exact: true }).click();
    const resignDialog = page.locator('m-dialog[data-visit-signature][open]');
    await resignDialog.waitFor();
    await drawSignature(resignDialog);
    await resignDialog.locator('m-checkbox.attendance-confirm').click();
    await resignDialog.getByRole('button', { name: 'Simpan Hasil & Tanda Tangani', exact: true }).click();
    await page.waitForURL('**/visits');
    await page.locator('.visit-card').filter({ hasText: 'PT Browser Kunjungan' }).first().getByText('Menunggu Pembimbing', { exact: true }).waitFor();
    await logout();

    // Supervisor signs to complete dual signature.
    await login('test1', 'attendance-test-only', '/admin/dashboard');
    await page.goto(`${base}/visits`);
    const supCard = page.locator('.visit-card').filter({ hasText: 'PT Browser Kunjungan' }).first();
    await supCard.getByRole('button', { name: 'Sahkan & TTD', exact: true }).click();
    const supSigDialog = page.locator('m-dialog[data-visit-signature][open]');
    await supSigDialog.waitFor();
    await supSigDialog.locator('m-text-field[name="supervisor_feedback"] textarea').fill('Laporan sudah sesuai.');
    await drawSignature(supSigDialog);
    await supSigDialog.locator('m-checkbox.attendance-confirm').click();
    await supSigDialog.getByRole('button', { name: 'Sahkan & Tanda Tangani', exact: true }).click();
    await supSigDialog.waitFor({ state: 'detached' });
    await supCard.getByText('Sah / Selesai', { exact: true }).waitFor();
    await page.waitForFunction(() => [...document.querySelectorAll('.visit-sig-tile__img')].length === 2 && [...document.querySelectorAll('.visit-sig-tile__img')].every((img) => img.complete && img.naturalWidth > 0));

    // Print Berita Acara PDF with both signatures.
    const printHref = await supCard.getByRole('link', { name: 'Cetak', exact: true }).getAttribute('href');
    const printPage = await context.newPage();
    await printPage.goto(`${base}${printHref}`);
    await printPage.waitForFunction(() => [...document.querySelectorAll('img.signature')].length === 2 && [...document.querySelectorAll('img.signature')].every((img) => img.complete && img.naturalWidth > 0));
    await printPage.emulateMedia({ media: 'print' });
    await printPage.pdf({ path: '/tmp/tugasmot-visit-report.pdf', format: 'A4' });
    await printPage.close();

    // Mobile dark layout has no horizontal overflow.
    await page.setViewportSize({ width: 390, height: 844 });
    await page.evaluate(() => document.documentElement.setAttribute('data-theme-mode', 'dark'));
    await page.waitForTimeout(300);
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true, 'No mobile horizontal overflow');

    assert.deepEqual(errors, []);
    console.log('PASS: visit creation, teacher signature, supervisor revision, teacher re-sign, supervisor sign, dual PNGs, PDF print, mobile dark layout.');
  } finally {
    await browser.close();
  }
})().catch((error) => {
  console.error(error);
  process.exit(1);
});
