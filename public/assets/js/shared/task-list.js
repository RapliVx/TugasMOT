import { loadTemplate, ref, renderTemplate, setMultilineText } from '../core/templates.js';
import { observeConnectedShapes } from './connected-shape.js';

export async function renderEmptyState(container, emptyConfig = {}) {
  const emptyFrag = await renderTemplate('components/empty-state.html', (f) => {
    ref(f, 'icon').textContent = emptyConfig.icon || 'inbox';
    ref(f, 'title').textContent = emptyConfig.title || '';
    const bodyEl = ref(f, 'body');
    if (emptyConfig.body) {
      bodyEl.textContent = emptyConfig.body;
      bodyEl.hidden = false;
    } else {
      bodyEl.textContent = '';
      bodyEl.hidden = true;
    }
    const actionEl = ref(f, 'action');
    if (emptyConfig.actionHref && emptyConfig.actionLabel) {
      actionEl.setAttribute('href', emptyConfig.actionHref);
      actionEl.className = `btn-link btn-link--${emptyConfig.actionVariant || 'filled'}`;
      actionEl.textContent = emptyConfig.actionLabel;
      actionEl.hidden = false;
    } else {
      actionEl.hidden = true;
    }
  });
  container.replaceChildren(emptyFrag);
}

export async function renderTaskList(container, tasks, mode, emptyConfig) {
  if (!tasks || tasks.length === 0) {
    await renderEmptyState(container, emptyConfig);
    return;
  }

  await loadTemplate('components/task-card.html');

  const cardFrags = await Promise.all(tasks.map((task) => renderTemplate('components/task-card.html', (f) => {
    const card = ref(f, 'card');
    const subhead = mode === 'admin'
      ? `${task.member_name} | ${task.completed_at_label}`
      : `Selesai: ${task.completed_at_label}`;

    card.setAttribute('headline', task.title);
    card.setAttribute('subhead', subhead);

    if (mode === 'admin') {
      const avatarEl = ref(f, 'avatar');
      avatarEl.textContent = task.member_initials || 'TM';
      avatarEl.hidden = false;
    }

    const pill = ref(f, 'status-pill');
    pill.className = `status-pill status-pill--${task.status_modifier}`;
    ref(f, 'status-icon').textContent = task.status_icon;
    ref(f, 'status-label').textContent = task.status_label;

    setMultilineText(ref(f, 'desc'), task.description);

    if (task.has_attachment && task.attachment_url) {
      const wrap = ref(f, 'attachment-wrap');
      const link = ref(f, 'attachment-link');
      const icon = ref(f, 'attachment-icon');
      const name = ref(f, 'attachment-name');
      wrap.hidden = false;
      link.setAttribute('href', task.attachment_url);
      icon.textContent = task.attachment_is_image ? 'image' : 'picture_as_pdf';
      name.textContent = task.attachment_name || 'Lihat lampiran';
    }

    if (task.admin_note) {
      const noteBox = ref(f, 'note-box');
      const noteTitle = ref(f, 'note-title');
      const noteBody = ref(f, 'note-body');
      noteBox.hidden = false;
      if (mode === 'admin') {
        noteTitle.textContent = 'Catatan Verifikasi';
      } else if (task.status === 'pending') {
        noteTitle.textContent = 'Catatan Pembimbing Sebelumnya';
      } else {
        noteTitle.textContent = `Catatan Pembimbing${task.verifier_name ? ` (${task.verifier_name})` : ''}`;
      }
      setMultilineText(noteBody, task.admin_note);
    }

    const actions = ref(f, 'actions');
    if (mode === 'admin') {
      actions.hidden = false;

      const verifyBtn = document.createElement('m-button');
      verifyBtn.setAttribute('type', 'button');
      verifyBtn.setAttribute('variant', 'tonal');
      verifyBtn.setAttribute('data-open-verify', '');
      verifyBtn.setAttribute('data-action', `/api/admin/monitor/verify/${task.id}`);
      verifyBtn.setAttribute('data-title', task.title);
      verifyBtn.setAttribute('data-member', task.member_name);
      verifyBtn.setAttribute('data-completed', task.completed_at_label);
      verifyBtn.setAttribute('data-desc', task.description);
      verifyBtn.setAttribute('data-status', task.status);
      verifyBtn.setAttribute('data-note', task.admin_note || '');
      verifyBtn.setAttribute('data-file-url', task.attachment_url || '');
      verifyBtn.setAttribute('data-file-name', task.attachment_name || '');
      verifyBtn.setAttribute('data-file-mime', task.attachment_mime || '');
      verifyBtn.textContent = 'Verifikasi';
      if (task.can_verify) actions.appendChild(verifyBtn);

      const historyBtn = document.createElement('m-button');
      historyBtn.setAttribute('type', 'button');
      historyBtn.setAttribute('variant', 'tonal');
      historyBtn.setAttribute('data-open-history', '');
      historyBtn.setAttribute('data-task-id', String(task.id));
      historyBtn.setAttribute('data-task-title', task.title);
      historyBtn.textContent = 'Riwayat';
      actions.appendChild(historyBtn);

      const delBtn = document.createElement('m-button');
      delBtn.setAttribute('type', 'button');
      delBtn.setAttribute('variant', 'tonal');
      delBtn.className = 'card-action-group__danger';
      delBtn.setAttribute('data-open-delete', '');
      delBtn.setAttribute('data-action', `/api/admin/monitor/delete/${task.id}`);
      delBtn.setAttribute('data-title', task.title);
      delBtn.textContent = 'Hapus';
      if (task.can_delete) actions.appendChild(delBtn);
    } else {
      // Members always get a history action, even for final approved tasks.
      actions.hidden = false;

      if (task.can_edit) {
        const editLink = document.createElement('a');
        editLink.className = 'btn-link btn-link--tonal';
        editLink.setAttribute('href', `/tasks/edit/${task.id}`);
        editLink.setAttribute('data-link', '');
        const editIcon = document.createElement('span');
        editIcon.className = 'material-symbols-outlined';
        editIcon.setAttribute('aria-hidden', 'true');
        editIcon.textContent = 'edit';
        const editLabel = document.createElement('span');
        editLabel.textContent = task.status === 'revision' ? 'Perbaiki Tugas' : 'Ubah';
        editLink.append(editIcon, editLabel);
        actions.appendChild(editLink);
      }

      if (task.can_delete) {
        const delBtn = document.createElement('m-button');
        delBtn.setAttribute('type', 'button');
        delBtn.setAttribute('variant', 'tonal');
        delBtn.className = 'card-action-group__danger';
        delBtn.setAttribute('data-open-delete', '');
        delBtn.setAttribute('data-action', `/api/tasks/${task.id}/delete`);
        delBtn.setAttribute('data-title', task.title);
        delBtn.textContent = 'Hapus';
        actions.appendChild(delBtn);
      }

      if (mode === 'user') {
        const historyBtn = document.createElement('m-button');
        historyBtn.setAttribute('type', 'button');
        historyBtn.setAttribute('variant', 'tonal');
        historyBtn.setAttribute('data-open-user-history', '');
        historyBtn.setAttribute('data-task-id', String(task.id));
        historyBtn.setAttribute('data-task-title', task.title);
        historyBtn.textContent = 'Riwayat';
        actions.appendChild(historyBtn);
      }
    }
  })));

  const list = document.createElement('section');
  list.className = 'task-list';
  list.setAttribute('data-connected', 'grid');
  list.setAttribute('aria-label', mode === 'admin' ? 'Daftar kegiatan siswa' : 'Daftar kegiatan saya');
  list.append(...cardFrags);
  container.replaceChildren(list);
  observeConnectedShapes(list);
}
