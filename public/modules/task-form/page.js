import { apiRequest, getCachedResponse } from '../../assets/js/core/api.js';
import { navigate, setFlash } from '../../assets/js/core/state.js';
import { renderTemplate } from '../../assets/js/core/templates.js';
import { todayJakarta } from '../../assets/js/shared/attendance.js';
import { initExternalSubmitButtons, setFormLoading } from '../../assets/js/shared/dialogs.js';
import { mountFileDropzone } from '../../assets/js/components/ui.js';
import { renderAlertBanner, renderPageIntro, renderShell } from '../../assets/js/shared/shell.js';

const MAX_ATTACHMENT_BYTES = 5 * 1024 * 1024;
const ALLOWED_ATTACHMENT_EXTS = new Set(['jpg', 'jpeg', 'png', 'webp', 'pdf']);
const ALLOWED_ATTACHMENT_MIMES = new Set(['image/jpeg', 'image/png', 'image/webp', 'application/pdf']);

function validatePickedFile(file) {
  if (!file) return '';
  if (file.size > MAX_ATTACHMENT_BYTES) {
    return 'Ukuran berkas lampiran maksimal 5 MB.';
  }
  const ext = String(file.name || '').split('.').pop()?.toLowerCase() || '';
  if (!ALLOWED_ATTACHMENT_EXTS.has(ext)) {
    return 'Ekstensi berkas harus .jpg, .jpeg, .png, .webp, atau .pdf.';
  }
  if (file.type && !ALLOWED_ATTACHMENT_MIMES.has(file.type)) {
    return 'Tipe berkas harus berupa gambar JPG, PNG, WebP, atau dokumen PDF.';
  }
  return '';
}

function currentLocalDatetimeInput() {
  const now = new Date();
  now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
  return now.toISOString().slice(0, 16);
}

export async function renderTaskFormPage(panel, taskId = null) {
  const isEdit = taskId !== null;

  await renderShell({
    pageTitle: isEdit ? 'Perbarui Kegiatan' : 'Catat Kegiatan',
    activeNav: isEdit ? 'tasks' : 'create',
  });

  if (!panel.dataset.mounted) {
    panel.dataset.mounted = '1';
    const frag = await renderTemplate('modules/task-form/page.html');
    panel.replaceChildren(frag);
    initExternalSubmitButtons(panel);

    const form = panel.querySelector('#task-form');
    const titleInput = form.querySelector('#task_title');
    const descInput = form.querySelector('#task_description');
    const titleCounter = form.querySelector('[data-ref="title-counter"]');
    const descCounter = form.querySelector('[data-ref="desc-counter"]');
    const titleError = form.querySelector('[data-ref="title-error"]');
    const descError = form.querySelector('[data-ref="desc-error"]');
    const completedInput = form.querySelector('#completed_at');
    const dropzoneSlot = form.querySelector('[data-ref="attachment-dropzone-slot"]');
    const localPreviewWrap = form.querySelector('[data-ref="local-preview-wrap"]');
    const localPreviewImg = form.querySelector('[data-ref="local-preview-img"]');
    const localPreviewName = form.querySelector('[data-ref="local-preview-name"]');
    const removeAttachCheckbox = form.querySelector('[data-ref="remove-attachment-checkbox"]');
    const completedError = form.querySelector('[data-ref="completed-error"]');
    const attachmentError = form.querySelector('[data-ref="attachment-error"]');
    const validationSlot = panel.querySelector('[data-ref="validation-slot"]');
    const clientError = form.querySelector('#task-client-error');
    const clientErrorText = form.querySelector('#task-client-error-text');
    let localPreviewUrl = null;

    const updateCounters = () => {
      if (titleCounter) titleCounter.textContent = `${titleInput.value.length}/150`;
      if (descCounter) descCounter.textContent = `${descInput.value.length}/5000`;
    };
    panel._updateCounters = updateCounters;

    titleInput.addEventListener('input', () => {
      updateCounters();
      titleInput.classList.remove('native-input--error');
      titleError.hidden = true;
    });
    descInput.addEventListener('input', () => {
      updateCounters();
      descInput.classList.remove('native-input--error');
      descError.hidden = true;
    });

    const clearLocalPreview = () => {
      if (localPreviewUrl) {
        URL.revokeObjectURL(localPreviewUrl);
        localPreviewUrl = null;
      }
      if (localPreviewImg) localPreviewImg.removeAttribute('src');
      if (localPreviewName) localPreviewName.textContent = '';
      if (localPreviewWrap) localPreviewWrap.hidden = true;
    };

    const updateLocalPreview = (file) => {
      clearLocalPreview();
      if (!file || !localPreviewWrap || !localPreviewImg) return;
      if (!String(file.type || '').startsWith('image/')) return;
      localPreviewUrl = URL.createObjectURL(file);
      localPreviewImg.setAttribute('src', localPreviewUrl);
      if (localPreviewName) localPreviewName.textContent = `Pratinjau: ${file.name}`;
      localPreviewWrap.hidden = false;
    };

    panel._clearLocalPreview = clearLocalPreview;

    const { input: fileInput, dropzone } = await mountFileDropzone(dropzoneSlot, {
      id: 'attachment',
      name: 'attachment',
      accept: '.jpg,.jpeg,.png,.webp,.pdf',
      idleTitle: 'Pilih berkas atau seret ke sini',
      idleHint: 'JPG, PNG, WebP, atau PDF (maks. 5 MB)',
      clearLabel: 'Batalkan berkas terpilih',
      onChange(picked) {
        if (picked && removeAttachCheckbox) removeAttachCheckbox.checked = false;
        const fileErr = validatePickedFile(picked);
        if (fileErr) {
          attachmentError.textContent = fileErr;
          attachmentError.hidden = false;
          dropzone.setError(true);
          clearLocalPreview();
        } else {
          attachmentError.hidden = true;
          dropzone.setError(false);
          updateLocalPreview(picked);
        }
      },
      onClear() {
        attachmentError.hidden = true;
        clearLocalPreview();
      },
    });
    panel._dropzone = dropzone;

    panel._clearErrors = () => {
      titleInput.classList.remove('native-input--error');
      descInput.classList.remove('native-input--error');
      completedInput.classList.remove('native-input--error');
      titleError.hidden = true;
      descError.hidden = true;
      completedError.hidden = true;
      attachmentError.hidden = true;
      dropzone.setError(false);
      clientError.hidden = true;
      validationSlot.replaceChildren();
    };

    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      panel._clearErrors();

      const title = titleInput.value.trim();
      const description = descInput.value.trim();
      const completedAt = String(completedInput.value || '').trim();
      const pickedFile = fileInput.files?.[0] || null;
      const fileError = validatePickedFile(pickedFile);

      let message = '';
      if (title.length < 3) {
        message = 'Judul kegiatan minimal 3 karakter.';
        titleInput.classList.add('native-input--error');
        titleError.textContent = message;
        titleError.hidden = false;
      } else if (description.length < 5) {
        message = 'Deskripsi pekerjaan minimal 5 karakter.';
        descInput.classList.add('native-input--error');
        descError.textContent = message;
        descError.hidden = false;
      } else if (completedAt === '') {
        message = 'Waktu selesai dikerjakan wajib diisi.';
        completedInput.classList.add('native-input--error');
        completedError.textContent = message;
        completedError.hidden = false;
      } else if (completedAt.slice(0, 10) > todayJakarta()) {
        message = 'Waktu selesai tidak boleh di masa depan.';
        completedInput.classList.add('native-input--error');
        completedError.textContent = message;
        completedError.hidden = false;
      } else if (fileError) {
        message = fileError;
        dropzone.setError(true);
        attachmentError.textContent = fileError;
        attachmentError.hidden = false;
      }

      if (message) {
        clientErrorText.textContent = message;
        clientError.hidden = false;
        clientError.scrollIntoView({ block: 'nearest' });
        return;
      }

      const formData = new FormData();
      formData.set('title', title);
      formData.set('description', description);
      formData.set('completed_at', completedAt);
      if (pickedFile) {
        formData.set('attachment', pickedFile);
      } else if (removeAttachCheckbox?.checked) {
        formData.set('remove_attachment', '1');
      }

      setFormLoading(form, true);
      try {
        const activeId = panel.dataset.taskId ? Number(panel.dataset.taskId) : null;
        const endpoint = activeId ? `/api/tasks/${activeId}` : '/api/tasks';
        const res = await apiRequest(endpoint, {
          method: 'POST',
          body: formData,
        });
        clearLocalPreview();
        setFlash('success', res.message || 'Laporan kegiatan berhasil disimpan.');
        await navigate('/tasks');
      } catch (err) {
        const errs = err.data?.errors;
        if (errs && typeof errs === 'object') {
          if (errs.title) {
            titleInput.classList.add('native-input--error');
            titleError.textContent = errs.title;
            titleError.hidden = false;
          }
          if (errs.description) {
            descInput.classList.add('native-input--error');
            descError.textContent = errs.description;
            descError.hidden = false;
          }
          if (errs.completed_at) {
            completedInput.classList.add('native-input--error');
            completedError.textContent = errs.completed_at;
            completedError.hidden = false;
          }
          if (errs.attachment) {
            dropzone.setError(true);
            attachmentError.textContent = errs.attachment;
            attachmentError.hidden = false;
          }

          const wrap = document.createElement('div');
          const heading = document.createElement('strong');
          heading.textContent = 'Periksa kembali isian formulir:';
          const ul = document.createElement('ul');
          ul.className = 'alert-banner__list';
          Object.values(errs).forEach((msg) => {
            const li = document.createElement('li');
            li.textContent = String(msg);
            ul.appendChild(li);
          });
          wrap.append(heading, ul);

          const banner = await renderAlertBanner({
            variant: 'error',
            icon: 'error',
            htmlNode: wrap,
          });
          validationSlot.replaceChildren(banner);
          banner.scrollIntoView({ block: 'nearest' });
        } else {
          clientErrorText.textContent = err.message || 'Gagal menyimpan laporan kegiatan.';
          clientError.hidden = false;
        }
      } finally {
        setFormLoading(form, false);
      }
    });
  }

  panel.dataset.taskId = isEdit ? String(taskId) : '';
  panel._clearErrors();

  const form = panel.querySelector('#task-form');
  const titleInput = form.querySelector('#task_title');
  const descInput = form.querySelector('#task_description');
  const completedInput = form.querySelector('#completed_at');
  const currentAttachWrap = form.querySelector('[data-ref="current-attachment-wrap"]');
  const currentAttachLink = form.querySelector('[data-ref="current-attachment"]');
  const currentAttachName = form.querySelector('[data-ref="current-attachment-name"]');
  const removeAttachCheckbox = form.querySelector('[data-ref="remove-attachment-checkbox"]');
  const revisionSlot = panel.querySelector('[data-ref="revision-slot"]');
  const submitBtn = form.querySelector('[data-ref="submit-btn"]');

  completedInput.max = `${todayJakarta()}T23:59`;

  await renderPageIntro(
    panel.querySelector('[data-ref="intro-slot"]'),
    isEdit ? 'Perbarui Catatan Kegiatan' : 'Catat Kegiatan',
    isEdit
      ? 'Perbaiki rincian kegiatan Anda agar dapat diperiksa ulang oleh pembimbing PKL.'
      : 'Isi rincian pekerjaan yang telah diselesaikan beserta lampiran bukti jika ada.'
  );

  panel._dropzone?.clear();
  panel._clearLocalPreview?.();
  if (removeAttachCheckbox) removeAttachCheckbox.checked = false;
  revisionSlot.replaceChildren();
  currentAttachWrap.hidden = true;

  if (isEdit) {
    submitBtn.textContent = 'Simpan Perubahan';
    const populateEditTask = async (task) => {
      titleInput.value = task.title || '';
      descInput.value = task.description || '';
      panel._updateCounters?.();
      completedInput.value = task.completed_at_input || currentLocalDatetimeInput();

      if (task.has_attachment && task.attachment_url) {
        currentAttachLink.setAttribute('href', task.attachment_url);
        currentAttachName.textContent = `Lampiran saat ini: ${task.attachment_name || 'Lihat berkas'}`;
        currentAttachWrap.hidden = false;
      } else {
        currentAttachWrap.hidden = true;
      }

      if (task.status === 'revision') {
        const container = document.createElement('div');
        const strong = document.createElement('strong');
        strong.textContent = 'Status saat ini: Perlu Revisi.';
        container.appendChild(strong);

        if (task.admin_note) {
          const noteDiv = document.createElement('div');
          noteDiv.textContent = `Catatan pembimbing PKL: ${task.admin_note}`;
          container.appendChild(noteDiv);
        }

        const infoDiv = document.createElement('div');
        infoDiv.textContent = 'Setelah disimpan, status akan kembali menjadi Pending untuk diverifikasi ulang.';
        container.appendChild(infoDiv);

        const banner = await renderAlertBanner({
          variant: 'warning',
          icon: 'edit_note',
          htmlNode: container,
        });
        revisionSlot.replaceChildren(banner);
      } else {
        revisionSlot.replaceChildren();
      }
    };

    const cachedList = getCachedResponse('/api/tasks');
    const cachedTask = cachedList?.data?.tasks?.find((t) => Number(t.id) === Number(taskId));
    if (cachedTask && cachedTask.status !== 'approved') {
      await populateEditTask(cachedTask);
    }

    try {
      const res = await apiRequest(`/api/tasks/${taskId}`, { noCache: true });
      await populateEditTask(res.task);
    } catch (err) {
      setFlash('error', err.message || 'Kegiatan tidak ditemukan atau tidak dapat diubah.');
      await navigate('/tasks', { replace: true });
    }
  } else {
    submitBtn.textContent = 'Simpan Kegiatan';
    titleInput.value = '';
    descInput.value = '';
    panel._updateCounters?.();
    completedInput.value = currentLocalDatetimeInput();
  }
}
