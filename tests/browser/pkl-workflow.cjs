// Disposable app only: run the PHP suite first to prepare test1 and migrations.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');

(async () => {
  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext({ viewport: { width: 1280, height: 960 }, serviceWorkers: 'block' });
  const page = await context.newPage();
  const base = 'http://localhost:8081';
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  const api = (path, options = {}) => page.evaluate(async ({ path, options }) => {
    const { apiRequest } = await import('/assets/js/core/api.js');
    return apiRequest(path, { noCache: true, skipDedup: true, ...options });
  }, { path, options });
  const login = async (username, password, destination) => {
    await page.goto(`${base}/login`);
    await page.locator('m-text-field[name="identifier"] input').fill(username);
    await page.locator('m-text-field[name="password"] input').fill(password);
    await page.getByRole('button', { name: 'Masuk ke TugasMOT', exact: true }).click();
    await page.waitForURL(url => url.pathname === destination);
  };
  const logout = async () => { await api('/api/auth/logout', { method: 'POST' }); };
  try {
    await login('test1', 'attendance-test-only', '/admin/dashboard');
    const stamp = Date.now();
    const password = 'pkl-browser-only';
    const createUser = async (role, extra = {}) => {
      const username = `browser${role}${stamp}`;
      const result = await api('/api/admin/users', { method: 'POST', body: {
        name: `Browser ${role}`, username, email: `${username}@example.test`,
        password, role, is_active: 1, ...extra,
      } });
      return { ...result.user, username };
    };
    const teacher = await createUser('teacher');
    const student = await createUser('student', { supervisor_id: 1, teacher_id: teacher.id });
    const date = '2011-02-07';
    await logout();
    await login(student.username, password, '/journal');
    await api('/api/tasks', { method: 'POST', body: { title: 'Kegiatan browser PKL', description: 'Menguji jurnal harian dari browser.', completed_at: `${date}T09:30` } });
    await logout();
    await login('test1', 'attendance-test-only', '/admin/dashboard');
    await api('/api/admin/attendance', { method: 'POST', body: { user_id: student.id, attendance_date: date, type: 'present', status: 'pending', check_in_at: `${date}T08:00`, admin_note: 'Fixture browser PKL' } });
    await page.goto(`${base}/journal?date=${date}&user_id=${student.id}`);
    await page.getByRole('button', { name: 'Sahkan dan tanda tangani', exact: true }).waitFor();
    assert.equal(await page.locator('[data-journal-tasks] m-card').first().getAttribute('headline'), 'Kegiatan browser PKL');
    await page.getByRole('button', { name: 'Sahkan dan tanda tangani', exact: true }).click();
    const dialog = page.locator('[data-attendance-signature][open]');
    await dialog.waitFor();
    await dialog.getByRole('button', { name: 'Sahkan dan tanda tangani', exact: true }).click();
    assert.match(await dialog.locator('[role="alert"]').innerText(), /Gambarkan/);
    const bounds = await dialog.locator('canvas').boundingBox();
    assert.ok(bounds.width > 0 && bounds.height > 0, 'Signature canvas is visible');
    await page.mouse.move(bounds.x + bounds.width * .1, bounds.y + bounds.height * .7);
    await page.mouse.down();
    await page.mouse.move(bounds.x + bounds.width * .3, bounds.y + bounds.height * .2, { steps: 12 });
    await page.mouse.move(bounds.x + bounds.width * .6, bounds.y + bounds.height * .7, { steps: 12 });
    await page.mouse.up();
    await dialog.locator('m-checkbox.attendance-confirm').click();
    await dialog.getByRole('button', { name: 'Sahkan dan tanda tangani', exact: true }).click();
    await dialog.waitFor({ state: 'detached' });
    await page.locator('[data-journal-attendance] img').waitFor();
    await page.waitForFunction(() => [...document.querySelectorAll('[data-journal-attendance] img')].every(image => image.complete && image.naturalWidth > 0));
    const journal = await api(`/api/daily-journal?date=${date}&user_id=${student.id}`);
    assert.equal(journal.attendance.signature_valid, true);
    assert.equal(journal.attendance.status, 'approved');
    assert.equal(journal.tasks[0].status, 'pending', 'Signing attendance does not approve tasks');
    const print = await context.newPage();
    await print.goto(`${base}${await page.locator('[data-journal-print]').getAttribute('href')}`);
    await print.locator('img.signature').waitFor();
    await print.waitForFunction(() => document.querySelector('img.signature')?.naturalWidth > 0);
    await print.emulateMedia({ media: 'print' });
    await print.pdf({ path: '/tmp/tugasmot-pkl-journal.pdf', format: 'A4' });
    await print.close();
    await page.screenshot({ path: '/tmp/tugasmot-pkl-supervisor-desktop.png', fullPage: true });
    const first = (await api('/api/admin/attendance', { method: 'POST', body: { user_id: student.id, attendance_date: '2011-02-08', type: 'present', status: 'pending', check_in_at: '2011-02-08T08:00', admin_note: 'Batch satu' } })).attendance;
    const second = (await api('/api/admin/attendance', { method: 'POST', body: { user_id: student.id, attendance_date: '2011-02-09', type: 'present', status: 'pending', check_in_at: '2011-02-09T08:00', admin_note: 'Batch dua' } })).attendance;
    const draw = async (target) => {
      const box = await target.locator('canvas').boundingBox();
      assert.ok(box.width > 0 && box.height > 0, 'Batch signature canvas is visible');
      await page.mouse.move(box.x + box.width * .15, box.y + box.height * .65);
      await page.mouse.down();
      await page.mouse.move(box.x + box.width * .4, box.y + box.height * .2, { steps: 10 });
      await page.mouse.move(box.x + box.width * .7, box.y + box.height * .7, { steps: 10 });
      await page.mouse.up();
    };
    await page.goto(`${base}/admin/attendance?date_from=2011-02-08&date_to=2011-02-09&user_id=${student.id}`);
    const selectAll = page.locator('[data-attendance-select-all]');
    await selectAll.waitFor();
    assert.equal(await page.locator('.attendance-card').count(), 2);
    assert.equal(await page.locator('[data-attendance-sign-selected]').isVisible(), false, 'Batch action waits for selection');
    await page.locator('[data-attendance-select]').first().click();
    assert.equal(await page.locator('[data-attendance-sign-selected]').isVisible(), true);
    assert.equal((await page.locator('[data-attendance-sign-selected]').innerText()).trim(), 'Paraf');
    await selectAll.click();
    assert.equal(await page.locator('[data-attendance-select]').evaluateAll((boxes) => boxes.every((box) => box.checked)), true, 'Material checkboxes select every signable card');
    assert.equal((await page.locator('[data-attendance-sign-selected]').innerText()).trim(), 'Paraf semua (2)');
    await page.locator('[data-attendance-sign-selected]').click();
    const batchDialog = page.locator('[data-attendance-signature="batch"][open]');
    await batchDialog.waitFor();
    await draw(batchDialog);
    await batchDialog.locator('m-checkbox.attendance-confirm').click();
    await api(`/api/admin/attendance/${second.id}`, { method: 'POST', body: {
      attendance_date: '2011-02-09', type: 'present', status: 'pending', check_in_at: '2011-02-09T08:00',
      version: 1, admin_note: 'Batch dua diubah',
    } });
    await batchDialog.getByRole('button', { name: 'Paraf semua', exact: true }).click();
    await batchDialog.locator('[role="alert"]').waitFor();
    assert.match(await batchDialog.locator('[role="alert"]').innerText(), /1 absensi ditandatangani, 1 dilewati.*1 absensi tersisa/);
    await page.locator('[data-attendance-sign-selected]').waitFor();
    assert.equal((await page.locator('[data-attendance-sign-selected]').innerText()).trim(), 'Paraf');
    assert.equal(await selectAll.evaluate((box) => box.checked), true, 'Only the remaining signable item stays selected after partial batch');
    await draw(batchDialog);
    await batchDialog.locator('m-checkbox.attendance-confirm').click();
    await batchDialog.getByRole('button', { name: 'Paraf 1 tersisa', exact: true }).click();
    await batchDialog.waitFor({ state: 'detached' });
    const roster = (await api(`/api/admin/attendance?date_from=2011-02-08&date_to=2011-02-09&user_id=${student.id}`)).roster;
    assert.equal(roster.length, 2);
    for (const entry of roster) {
      assert.equal(entry.signature_valid, true, `Signed batch record ${entry.id}`);
      assert.equal(entry.status, 'approved');
    }
    assert.equal(roster.find((entry) => entry.id === first.id).version, 2);
    assert.equal(roster.find((entry) => entry.id === second.id).version, 3);
    const staleOne = (await api('/api/admin/attendance', { method: 'POST', body: { user_id: student.id, attendance_date: '2011-02-10', type: 'present', status: 'pending', check_in_at: '2011-02-10T08:00', admin_note: 'Stale satu' } })).attendance;
    const staleTwo = (await api('/api/admin/attendance', { method: 'POST', body: { user_id: student.id, attendance_date: '2011-02-11', type: 'present', status: 'pending', check_in_at: '2011-02-11T08:00', admin_note: 'Stale dua' } })).attendance;
    await page.goto(`${base}/admin/attendance?date_from=2011-02-10&date_to=2011-02-11&user_id=${student.id}`);
    await page.locator('[data-attendance-select-all]').waitFor();
    await page.locator('[data-attendance-select-all]').click();
    await page.locator('[data-attendance-sign-selected]').click();
    const failDialog = page.locator('[data-attendance-signature="batch"][open]');
    await failDialog.waitFor();
    await draw(failDialog);
    await failDialog.locator('m-checkbox.attendance-confirm').click();
    for (const [entry, date, note] of [[staleOne, '2011-02-10', 'Stale satu diubah'], [staleTwo, '2011-02-11', 'Stale dua diubah']]) {
      await api(`/api/admin/attendance/${entry.id}`, { method: 'POST', body: {
        attendance_date: date, type: 'present', status: 'pending', check_in_at: `${date}T08:00`, version: 1, admin_note: note,
      } });
    }
    await failDialog.getByRole('button', { name: 'Paraf semua', exact: true }).click();
    await failDialog.locator('[role="alert"]').waitFor();
    assert.match(await failDialog.locator('[role="alert"]').innerText(), /0 absensi ditandatangani, 2 dilewati.*2 absensi tersisa/);
    assert.equal(await page.locator('#flash-slot > *').count(), 0, 'Total batch failure shows no success flash');
    assert.equal(await failDialog.getByRole('button', { name: 'Paraf 2 tersisa', exact: true }).count(), 1, 'Retry count reflects all failed items');
    await draw(failDialog);
    await failDialog.locator('m-checkbox.attendance-confirm').click();
    await failDialog.getByRole('button', { name: 'Paraf 2 tersisa', exact: true }).click();
    await failDialog.waitFor({ state: 'detached' });
    await page.locator('#flash-slot .alert-banner--success').waitFor();
    const retried = (await api(`/api/admin/attendance?date_from=2011-02-10&date_to=2011-02-11&user_id=${student.id}`)).roster;
    assert.equal(retried.length, 2);
    for (const entry of retried) {
      assert.equal(entry.signature_valid, true, `Retried batch record ${entry.id}`);
      assert.equal(entry.version, 3);
    }
    await logout();
    await login(teacher.username, password, '/admin/dashboard');
    await page.goto(`${base}/journal?date=${date}&user_id=${student.id}`);
    await page.locator('[data-journal-attendance] img').waitFor();
    assert.equal(await page.getByRole('button', { name: 'Sahkan dan tanda tangani', exact: true }).count(), 0);
    await page.locator('[data-journal-comment-form] textarea').fill('Catatan guru pembimbing dari browser.');
    await page.locator('[data-journal-comment-save]').click();
    await page.getByText('Catatan guru pembimbing dari browser.', { exact: true }).waitFor();
    await page.goto(`${base}/admin/attendance?attendance_date=${date}&user_id=${student.id}`);
    await page.locator('.attendance-card').first().waitFor();
    assert.equal(await page.locator('[data-attendance-add]').isVisible(), false);
    await logout();
    await login(student.username, password, '/journal');
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(`${base}/journal?date=${date}`);
    await page.locator('[data-journal-attendance] img').waitFor();
    await page.getByText('Catatan guru pembimbing dari browser.', { exact: true }).waitFor();
    assert.equal(await page.locator('[data-journal-comment-form]').isVisible(), false);
    assert.equal(await page.getByRole('button', { name: 'Sahkan dan tanda tangani', exact: true }).count(), 0);
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, 'No mobile page overflow');
    await page.screenshot({ path: '/tmp/tugasmot-pkl-student-mobile.png', fullPage: true });
    assert.deepEqual(errors, []);
    console.log('PASS: student task, supervisor signature, independent task approval, private image, printable PDF, teacher comment/read-only attendance, student mobile journal, no JS errors.');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exit(1); });
