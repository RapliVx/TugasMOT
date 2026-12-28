import { mountFileDropzone } from '../../assets/js/components/ui.js';
import { apiRequest } from '../../assets/js/core/api.js';
import { appState, navigate, setFlash } from '../../assets/js/core/state.js';
import { renderTemplate } from '../../assets/js/core/templates.js';
import { node, todayJakarta } from '../../assets/js/shared/attendance.js';
import { initExternalSubmitButtons, setFormLoading } from '../../assets/js/shared/dialogs.js';
import { flushFlashMessages, renderPageIntro, renderShell } from '../../assets/js/shared/shell.js';
import { openVisitSignatureCanvas } from '../../assets/js/shared/visit-signature.js';

export async function renderVisitFormPage(panel, visitId = null, url = null) {
  const editing = Number.isInteger(visitId) && visitId > 0;
  const searchParams = url?.searchParams ?? new URLSearchParams(window.location.search);
  const requestedMode = searchParams.get('mode') || '';
  await renderShell({
    pageTitle: editing
      ? (requestedMode === 'result' ? 'Tulis Hasil Kunjungan PKL' : 'Ubah Kunjungan PKL')
      : 'Terbitkan Kunjungan PKL',
    activeNav: 'visits',
  });

  if (!panel._visitForm) {
    panel._visitForm = mount(panel);
  }
  const controller = await panel._visitForm;
  await controller.load(editing ? visitId : null, requestedMode);
}

async function mount(panel) {
  const frag = await renderTemplate('modules/visit-form/page.html');
  panel.replaceChildren(frag);
  initExternalSubmitButtons(panel);

  const form = panel.querySelector('#visit-form');
  const issuerNameEl = panel.querySelector('[data-visit-issuer-name]');
  const loadingBar = panel.querySelector('[data-ref="loading-bar"]');
  const revisionBanner = panel.querySelector('[data-visit-revision-banner]');
  const revisionText = panel.querySelector('[data-visit-revision-text]');
  const supervisorSelect = form.elements.supervisor_id;
  const studentList = panel.querySelector('[data-visit-student-list]');
  const studentEmpty = panel.querySelector('[data-visit-student-empty]');
  const selectAllBtn = panel.querySelector('[data-visit-select-all-students]');
  const existingWrap = panel.querySelector('[data-visit-existing-attachment]');
  const existingLink = panel.querySelector('[data-visit-existing-link]');
  const existingName = panel.querySelector('[data-visit-existing-name]');
  const errorBox = panel.querySelector('[data-visit-form-error]');
  const resultSection = panel.querySelector('[data-visit-result-section]');
  const scheduleBtn = panel.querySelector('[data-visit-save-schedule]');
  const goResultLink = panel.querySelector('[data-visit-go-result]');
  const draftBtn = panel.querySelector('[data-submit-form="visit-form"]');
  const publishBtn = panel.querySelector('[data-visit-publish]');

  const { input: attachmentInput, dropzone } = await mountFileDropzone(panel.querySelector('[data-ref="attachment-dropzone-slot"]'), {
    id: 'visit-attachment-input',
    name: 'attachment',
    accept: '.jpg,.jpeg,.png,.webp,.pdf',
    idleTitle: 'Pilih foto atau PDF bukti kunjungan',
    idleHint: 'Format JPG, PNG, WebP, atau PDF maksimal 5 MB.',
  });

  const state = {
    visitId: null,
    version: null,
    mode: 'create',
    supervisors: [],
    selectedStudents: new Set(),
    sending: false,
    serverDate: todayJakarta(),
  };

  const applyModeUi = (mode) => {
    state.mode = mode;
    const isResult = mode === 'result';
    resultSection.hidden = !isResult;
    scheduleBtn.hidden = isResult;
    scheduleBtn.setAttribute('variant', mode === 'create' ? 'filled' : 'tonal');
    scheduleBtn.textContent = mode === 'create' ? 'Terbitkan Kunjungan' : 'Simpan Jadwal';
    goResultLink.hidden = mode !== 'schedule' || !state.visitId;
    if (state.visitId) goResultLink.setAttribute('href', `/visits/edit/${state.visitId}?mode=result`);
    draftBtn.hidden = !isResult;
    publishBtn.hidden = !isResult;
  };

  const clearError = () => {
    errorBox.hidden = true;
    errorBox.textContent = '';
  };
  const showError = (msg) => {
    errorBox.textContent = msg;
    errorBox.hidden = false;
    errorBox.scrollIntoView({ block: 'nearest' });
  };

  const renderStudents = () => {
    const supId = Number(supervisorSelect.value || 0);
    const supervisor = state.supervisors.find((item) => Number(item.id) === supId);
    const students = supervisor?.students || [];
    studentList.replaceChildren();
    studentEmpty.hidden = students.length > 0;
    selectAllBtn.hidden = students.length < 2;
    if (!students.length) {
      studentEmpty.textContent = state.supervisors.length
        ? 'Belum ada siswa aktif yang berada di bawah pembimbing PKL ini.'
        : 'Belum ada siswa aktif yang terhubung dengan guru dan pembimbing PKL.';
      return;
    }

    students.forEach((student) => {
      const label = node('label', '', 'visit-student-option');
      const input = document.createElement('input');
      input.type = 'checkbox';
      input.value = String(student.id);
      input.checked = state.selectedStudents.has(Number(student.id));
      input.addEventListener('change', () => {
        if (input.checked) state.selectedStudents.add(Number(student.id));
        else state.selectedStudents.delete(Number(student.id));
      });
      const textWrap = node('span', '', 'visit-student-option__text');
      textWrap.append(
        node('span', student.name, 'visit-student-option__name'),
        node('span', `@${student.username}`, 'visit-student-option__user')
      );
      label.append(input, textWrap);
      studentList.append(label);
    });
  };

  supervisorSelect.addEventListener('change', () => {
    const supId = Number(supervisorSelect.value || 0);
    const supervisor = state.supervisors.find((item) => Number(item.id) === supId);
    const allowed = new Set((supervisor?.students || []).map((s) => Number(s.id)));
    state.selectedStudents = new Set([...state.selectedStudents].filter((id) => allowed.has(id)));
    renderStudents();
  });

  selectAllBtn.addEventListener('click', () => {
    const supId = Number(supervisorSelect.value || 0);
    const supervisor = state.supervisors.find((item) => Number(item.id) === supId);
    const students = supervisor?.students || [];
    const allSelected = students.length > 0 && students.every((s) => state.selectedStudents.has(Number(s.id)));
    students.forEach((s) => {
      if (allSelected) state.selectedStudents.delete(Number(s.id));
      else state.selectedStudents.add(Number(s.id));
    });
    renderStudents();
  });

  const validateClient = () => {
    clearError();
    const visitDate = form.elements.visit_date.value.trim();
    const supId = Number(supervisorSelect.value || 0);
    const agenda = form.elements.agenda.value.trim();
    const summary = form.elements.summary.value.trim();
    if (!visitDate) {
      showError('Tanggal kunjungan wajib diisi.');
      return false;
    }
    if (!supId) {
      showError('Pilih pembimbing PKL tujuan kunjungan.');
      return false;
    }
    if (state.selectedStudents.size === 0) {
      showError('Pilih minimal satu siswa yang dikunjungi.');
      return false;
    }
    if (agenda.length < 10) {
      showError('Agenda atau tujuan kunjungan wajib diisi minimal 10 karakter.');
      return false;
    }
    if (state.mode === 'result') {
      if (summary.length < 10) {
        showError('Hasil kunjungan wajib diisi minimal 10 karakter.');
        return false;
      }
      const file = attachmentInput?.files?.[0];
      if (file && file.size > 5 * 1024 * 1024) {
        showError('Ukuran lampiran maksimal 5 MB.');
        return false;
      }
    }
    return true;
  };

  const submitForm = async (signature = '') => {
    if (state.sending) return;
    const formData = new FormData();
    formData.append('visit_date', form.elements.visit_date.value.trim());
    formData.append('supervisor_id', supervisorSelect.value);
    formData.append('student_ids', [...state.selectedStudents].join(','));
    formData.append('location', form.elements.location.value.trim());
    formData.append('agenda', form.elements.agenda.value.trim());
    formData.append('mode', state.mode === 'result' ? 'result' : 'schedule');
    if (state.mode === 'result') {
      formData.append('summary', form.elements.summary.value.trim());
      formData.append('follow_up', form.elements.follow_up.value.trim());
      if (form.elements.remove_attachment?.checked) {
        formData.append('remove_attachment', '1');
      }
      if (attachmentInput?.files?.[0]) {
        formData.append('attachment', attachmentInput.files[0]);
      }
    }
    if (state.visitId && state.version) {
      formData.append('version', String(state.version));
    }
    if (signature) {
      formData.append('signature', signature);
    }

    state.sending = true;
    scheduleBtn.disabled = true;
    draftBtn.disabled = true;
    publishBtn.disabled = true;
    setFormLoading(form, true);
    try {
      const endpoint = state.visitId ? `/api/visits/${state.visitId}` : '/api/visits';
      const result = await apiRequest(endpoint, {
        method: 'POST',
        body: formData,
        noCache: true,
        skipDedup: true,
      });
      setFlash('success', result.message || 'Kunjungan berhasil disimpan.');
      await flushFlashMessages();
      navigate('/visits');
    } catch (error) {
      showError(error.message || 'Gagal menyimpan kunjungan.');
      if (signature) throw error;
    } finally {
      state.sending = false;
      scheduleBtn.disabled = false;
      draftBtn.disabled = false;
      publishBtn.disabled = false;
      setFormLoading(form, false);
    }
  };

  scheduleBtn.addEventListener('click', async () => {
    if (!validateClient()) return;
    await submitForm('');
  });

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!validateClient()) return;
    await submitForm('');
  });

  publishBtn.addEventListener('click', () => {
    if (!validateClient()) return;
    const sup = state.supervisors.find((item) => Number(item.id) === Number(supervisorSelect.value));
    openVisitSignatureCanvas({
      headline: 'Simpan hasil & tanda tangani kunjungan',
      metaTitle: form.elements.location.value.trim() || 'Kunjungan PKL',
      metaSub: `${form.elements.visit_date.value} | Pembimbing: ${sup?.name || ''} | ${state.selectedStudents.size} siswa`,
      metaHint: 'Setelah ditandatangani, hasil kunjungan akan langsung dikirim ke pembimbing PKL untuk pengesahan.',
      acknowledgementLabel: 'Saya memastikan hasil kunjungan ini benar dan menandatanganinya sebagai guru pembimbing.',
      submitLabel: 'Simpan Hasil & Tanda Tangani',
      includeFeedback: false,
      onSubmit: async ({ signature }) => {
        await submitForm(signature);
      },
    });
  });

  return {
    async load(visitId, requestedMode = '') {
      clearError();
      form.reset();
      dropzone.clear();
      revisionBanner.hidden = true;
      existingWrap.hidden = true;
      if (issuerNameEl) {
        issuerNameEl.textContent = appState.user?.name || 'Guru Pembimbing';
      }
      state.visitId = visitId;
      state.version = null;
      state.selectedStudents = new Set();
      applyModeUi(visitId ? (requestedMode === 'result' ? 'result' : 'schedule') : 'create');

      await renderPageIntro(
        panel.querySelector('[data-ref="intro-slot"]'),
        visitId
          ? (requestedMode === 'result' ? 'Tulis Hasil Kunjungan PKL' : 'Ubah Jadwal Kunjungan PKL')
          : 'Terbitkan Kunjungan PKL',
        visitId
          ? (requestedMode === 'result'
            ? 'Catat hasil monitoring setelah kunjungan dilaksanakan, lalu simpan atau langsung tanda tangani untuk pembimbing PKL.'
            : 'Perbarui jadwal dan agenda kunjungan sebelum menulis hasil.')
          : 'Jadwalkan kunjungan monitoring dan tulis agenda terlebih dahulu. Hasil kunjungan ditulis setelah kunjungan dilaksanakan.'
      );

      loadingBar.hidden = false;
      scheduleBtn.disabled = true;
      draftBtn.disabled = true;
      publishBtn.disabled = true;
      try {
        const optionsData = await apiRequest('/api/visits/options', { noCache: true, skipDedup: true });
        state.supervisors = optionsData.supervisors || [];
        state.serverDate = optionsData.server_date || todayJakarta();
        const maxDate = new Date(`${state.serverDate}T00:00:00`);
        maxDate.setDate(maxDate.getDate() + 366);
        form.elements.visit_date.max = `${maxDate.getFullYear()}-${String(maxDate.getMonth() + 1).padStart(2, '0')}-${String(maxDate.getDate()).padStart(2, '0')}`;

        supervisorSelect.replaceChildren();
        if (!state.supervisors.length) {
          const opt = node('option', 'Belum ada pembimbing PKL terhubung');
          opt.value = '';
          supervisorSelect.append(opt);
        } else {
          state.supervisors.forEach((sup) => {
            const opt = node('option', `${sup.name} (${sup.students.length} siswa)`);
            opt.value = String(sup.id);
            supervisorSelect.append(opt);
          });
        }

        if (visitId) {
          const detail = await apiRequest(`/api/visits/${visitId}`, { noCache: true, skipDedup: true });
          const visit = detail.visit;
          if (!visit.can_edit) {
            setFlash('error', 'Kunjungan ini sudah disahkan dan tidak dapat diubah.');
            navigate('/visits', { replace: true });
            return;
          }
          const resolvedMode = (requestedMode === 'result' || visit.status !== 'scheduled') ? 'result' : 'schedule';
          applyModeUi(resolvedMode);
          await renderPageIntro(
            panel.querySelector('[data-ref="intro-slot"]'),
            resolvedMode === 'result' ? 'Tulis Hasil Kunjungan PKL' : 'Ubah Jadwal Kunjungan PKL',
            resolvedMode === 'result'
              ? 'Catat hasil monitoring setelah kunjungan dilaksanakan, lalu simpan atau langsung tanda tangani untuk pembimbing PKL.'
              : 'Perbarui jadwal dan agenda kunjungan sebelum menulis hasil.'
          );
          state.version = visit.version;
          form.elements.visit_date.value = visit.visit_date;
          supervisorSelect.value = String(visit.supervisor_id);
          form.elements.location.value = visit.location || '';
          form.elements.agenda.value = visit.agenda || '';
          form.elements.summary.value = visit.summary || '';
          form.elements.follow_up.value = visit.follow_up || '';
          state.selectedStudents = new Set((visit.student_ids || []).map((id) => Number(id)));
          if (visit.status === 'revision' && visit.supervisor_feedback) {
            revisionText.textContent = visit.supervisor_feedback;
            revisionBanner.hidden = false;
          }
          if (visit.attachment_url) {
            existingLink.href = visit.attachment_url;
            existingName.textContent = visit.attachment_name || 'Lampiran bukti';
            existingWrap.hidden = false;
          }
        } else {
          form.elements.visit_date.value = state.serverDate;
          if (state.supervisors.length) {
            supervisorSelect.value = String(state.supervisors[0].id);
          }
        }
        renderStudents();
      } catch (error) {
        showError(error.message || 'Gagal memuat formulir kunjungan.');
      } finally {
        loadingBar.hidden = true;
        const disabled = !state.supervisors.length;
        scheduleBtn.disabled = disabled;
        draftBtn.disabled = disabled;
        publishBtn.disabled = disabled;
      }
    },
  };
}
