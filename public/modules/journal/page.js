import { apiRequest, getCachedResponse } from '../../assets/js/core/api.js';
import { renderTemplate } from '../../assets/js/core/templates.js';
import { isStudent, roleLabel } from '../../assets/js/core/access.js';
import { renderPageIntro, renderShell } from '../../assets/js/shared/shell.js';
import { attendanceCard, node, displayDate, todayJakarta } from '../../assets/js/shared/attendance.js';
import { openAttendanceSignature } from '../../assets/js/shared/attendance-signature.js';
import { initExternalSubmitButtons, setupVerifyDialog } from '../../assets/js/shared/dialogs.js';

function buildJournalUrl(filters) {
  const params = new URLSearchParams();
  if (filters.date) params.set('date', filters.date);
  if (filters.user_id) params.set('user_id', String(filters.user_id));
  const qs = params.toString();
  return `/journal${qs ? `?${qs}` : ''}`;
}

export async function renderJournalPage(panel, url) {
  const today = todayJakarta();
  const queryDate = url.searchParams.get('date') || today;
  const queryUser = url.searchParams.get('user_id') || '';
  const nextFilters = { date: queryDate, user_id: queryUser || null };

  await renderShell({ pageTitle: 'Catatan Harian PKL', activeNav: 'journal' });

  if (!panel.dataset.mounted) {
    panel.dataset.mounted = '1';
    const [pageFrag, verifyFrag] = await Promise.all([
      renderTemplate('modules/journal/page.html'),
      renderTemplate('components/verify-dialog.html'),
    ]);
    panel.replaceChildren(pageFrag, verifyFrag);
    initExternalSubmitButtons(panel);

    await renderPageIntro(
      panel.querySelector('[data-ref="intro-slot"]'),
      'Catatan Harian PKL',
      'Kehadiran, pekerjaan, pengesahan, dan catatan kedua pembimbing dalam satu tanggal.'
    );
    if (isStudent()) panel.querySelector('[data-journal-student-select]').hidden = true;

    const message = panel.querySelector('[data-journal-message]');
    const print = panel.querySelector('[data-journal-print]');
    const createLink = panel.querySelector('[data-journal-create]');
    const attendanceTarget = panel.querySelector('[data-journal-attendance]');
    const tasksTarget = panel.querySelector('[data-journal-tasks]');
    const commentsTarget = panel.querySelector('[data-journal-comments]');
    const commentForm = panel.querySelector('[data-journal-comment-form]');
    const commentSave = panel.querySelector('[data-journal-comment-save]');
    const filterDialog = panel.querySelector('[data-journal-filter-dialog]');
    const filterForm = panel.querySelector('[data-journal-filter-form]');
    const studentSelect = panel.querySelector('[data-journal-student-select]');
    const dateInput = filterForm.elements.date;
    const filterReset = panel.querySelector('[data-journal-filter-reset]');
    const filterOpen = panel.querySelector('[data-journal-open-filter]');
    const pillsWrap = panel.querySelector('[data-journal-active-filters]');

    dateInput.max = today;
    dateInput.value = queryDate;

    let currentFilters = { date: queryDate, user_id: queryUser || null };
    let latestStudents = [];
    let generation = 0;
    let loaded = null;
    let submitting = false;

    const notify = (text, error = false) => {
      message.textContent = text;
      message.className = `alert-banner alert-banner--${error ? 'error' : 'info'}`;
      message.hidden = !text;
    };

    const renderStudentOptions = (students) => {
      studentSelect.querySelectorAll('m-select-option:not([value=""])').forEach((option) => option.remove());
      students.forEach((student) => {
        const option = document.createElement('m-select-option');
        option.setAttribute('value', String(student.id));
        option.textContent = student.name;
        studentSelect.appendChild(option);
      });
      const current = currentFilters.user_id ? String(currentFilters.user_id) : '';
      if (current && !students.some((student) => String(student.id) === current)) {
        const option = document.createElement('m-select-option');
        option.setAttribute('value', current);
        option.textContent = `Siswa #${current}`;
        studentSelect.appendChild(option);
      }
      studentSelect.value = current;
    };

    const syncPills = (data) => {
      const student = data.student;
      pillsWrap.replaceChildren();
      if (!student) {
        pillsWrap.hidden = true;
        return;
      }
      const studentPill = document.createElement('span');
      studentPill.className = 'active-filter-pill';
      studentPill.textContent = `Siswa: ${student.name}`;
      const datePill = document.createElement('span');
      datePill.className = 'active-filter-pill';
      datePill.textContent = `Tanggal: ${displayDate(data.date)}`;
      pillsWrap.append(studentPill, datePill);
      pillsWrap.hidden = false;
    };

    const applyData = (data) => {
      loaded = data;
      latestStudents = data.students || latestStudents;
      currentFilters = { date: data.date, user_id: data.student ? String(data.student.id) : null };
      renderStudentOptions(latestStudents);
      dateInput.value = data.date;
      if (!isStudent()) studentSelect.hidden = false;
      createLink.hidden = !isStudent();

      attendanceTarget.replaceChildren();
      if (data.attendance) {
        const entry = { ...data.attendance, member_name: data.student?.name };
        attendanceTarget.append(attendanceCard(entry));
        if (data.can_sign) {
          const sign = node('m-button', 'Sahkan dan tanda tangani');
          sign.setAttribute('type', 'button');
          sign.setAttribute('variant', 'filled');
          sign.addEventListener('click', () => {
            if (loaded === data) openAttendanceSignature(entry, { onSaved: () => load(currentFilters, { forceRefresh: true }) });
          });
          attendanceTarget.append(sign);
        }
      } else {
        attendanceTarget.append(node('p', 'Belum ada absensi untuk tanggal ini.', 'field-hint'));
        if (isStudent() && data.date === (data.server_date || today)) {
          const fillLink = node('a', 'Isi Absensi Hari Ini', 'btn-link btn-link--filled');
          fillLink.setAttribute('href', '/attendance');
          fillLink.setAttribute('data-link', '');
          attendanceTarget.append(fillLink);
        }
      }

      tasksTarget.replaceChildren(...(data.tasks || []).map((task) => {
        const card = node('m-card', '', 'task-card');
        card.setAttribute('headline', task.title);
        const body = node('div', '', 'task-card__body');
        body.append(node('p', task.description, 'attendance-text'), node('p', `${task.status_label} | ${task.completed_at_label}`, 'field-hint'));
        if (task.admin_note) body.append(node('p', task.admin_note, 'admin-note-box attendance-text'));
        if (task.attachment_url) {
          const link = node('a', task.attachment_name || 'Lihat bukti', 'attachment-link');
          link.href = task.attachment_url; link.target = '_blank'; link.rel = 'noopener';
          body.append(link);
        }
        card.append(body);
        if (task.can_verify) {
          const actions = node('div', '', 'card-action-group');
          actions.slot = 'actions';
          actions.dataset.connected = 'row';
          const verifyBtn = node('m-button', 'Verifikasi');
          verifyBtn.setAttribute('type', 'button');
          verifyBtn.setAttribute('variant', 'tonal');
          verifyBtn.setAttribute('data-open-verify', '');
          verifyBtn.setAttribute('data-action', `/api/admin/monitor/verify/${task.id}`);
          verifyBtn.setAttribute('data-title', task.title);
          verifyBtn.setAttribute('data-member', data.student?.name || '');
          verifyBtn.setAttribute('data-completed', task.completed_at_label || '');
          verifyBtn.setAttribute('data-desc', task.description || '');
          verifyBtn.setAttribute('data-status', task.status || 'pending');
          verifyBtn.setAttribute('data-note', task.admin_note || '');
          verifyBtn.setAttribute('data-file-url', task.attachment_url || '');
          verifyBtn.setAttribute('data-file-name', task.attachment_name || '');
          verifyBtn.setAttribute('data-file-mime', task.attachment_mime || '');
          actions.append(verifyBtn);
          card.append(actions);
        }
        return card;
      }));
      if (!data.tasks?.length) tasksTarget.append(node('p', 'Belum ada kegiatan pada tanggal ini.', 'field-hint'));

      commentsTarget.replaceChildren(...(data.comments || []).map((comment) => {
        const section = node('section', '', 'attendance-history-entry');
        section.append(
          node('h3', `${comment.actor_name} | ${roleLabel(comment.actor_role)}`),
          node('p', displayDate(comment.created_at), 'field-hint'),
          node('p', comment.body, 'attendance-text')
        );
        return section;
      }));
      if (!data.comments?.length) commentsTarget.append(node('p', 'Belum ada catatan bimbingan.', 'field-hint'));

      commentForm.hidden = !data.can_comment;
      if (data.student) {
        print.href = `/journal/print?${new URLSearchParams({ date: data.date, user_id: String(data.student.id) })}`;
        print.hidden = false;
      } else {
        print.hidden = true;
        print.removeAttribute('href');
      }
      syncPills(data);
      notify(data.student ? '' : 'Belum ada siswa yang ditugaskan ke akun ini. Hubungi koordinator.');
    };

    const load = async (filters, { push = false, forceRefresh = false } = {}) => {
      const currentPath = window.location.pathname + window.location.search;
      const nextPath = buildJournalUrl(filters);
      if (push && nextPath === currentPath) return;
      if (push) window.history.pushState({}, '', nextPath);
      currentFilters = { ...filters };
      const endpoint = `/api/daily-journal?${new URLSearchParams({
        date: filters.date,
        ...(filters.user_id ? { user_id: String(filters.user_id) } : {}),
      })}`;
      const cached = forceRefresh ? null : getCachedResponse(endpoint);
      const current = ++generation;
      if (cached?.data) {
        applyData(cached.data);
        if (cached.isFresh) return;
        apiRequest(endpoint).then((fresh) => { if (current === generation) applyData(fresh); }).catch(() => {});
        return;
      }
      notify('Memuat catatan harian...');
      try {
        const data = await apiRequest(endpoint);
        if (current !== generation || panel.hidden) return;
        applyData(data);
      } catch (error) {
        if (current === generation) notify(error.message || 'Gagal memuat catatan harian.', true);
      }
    };

    const openFilter = () => {
      renderStudentOptions(latestStudents);
      dateInput.value = currentFilters.date || today;
      filterDialog.show();
    };
    filterOpen.addEventListener('click', openFilter);
    filterReset.addEventListener('click', () => {
      filterDialog.close?.();
      load({ date: today, user_id: null }, { push: true });
    });
    filterForm.addEventListener('submit', (event) => {
      event.preventDefault();
      filterDialog.close?.();
      load({ date: dateInput.value || today, user_id: String(studentSelect.value || '').trim() || null }, { push: true });
    });
    filterDialog.querySelectorAll('[data-close-dialog]').forEach((btn) => btn.addEventListener('click', () => filterDialog.close?.()));
    filterDialog.addEventListener('cancel', () => filterDialog.close?.());

    commentSave.addEventListener('click', () => commentForm.requestSubmit());
    commentForm.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (submitting || !loaded?.student || !loaded.can_comment) return;
      const body = commentForm.elements.body.value.trim();
      if (!body) return;
      const record = loaded;
      submitting = true; commentSave.disabled = true;
      try {
        await apiRequest('/api/daily-journal/comments', { method: 'POST', body: { user_id: record.student.id, date: record.date, body } });
        commentForm.reset();
        if (loaded === record) await load(currentFilters, { forceRefresh: true });
      } catch (error) { notify(error.message, true); }
      finally { submitting = false; commentSave.disabled = false; }
    });

    const openVerifyDialog = setupVerifyDialog(panel, () => load(currentFilters, { forceRefresh: true }));
    panel.addEventListener('click', (event) => {
      if (!(event.target instanceof Element)) return;
      const verifyBtn = event.target.closest('[data-open-verify]');
      if (verifyBtn && openVerifyDialog) {
        openVerifyDialog(verifyBtn);
      }
    });

    panel.journalLoad = (filters, opts) => load(filters, opts);
  }

  // Parse URL per navigasi; state form tetap hidup di panel yang sudah terpasang.
  await panel.journalLoad(nextFilters, { push: false });
}
