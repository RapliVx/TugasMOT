import { ref, renderTemplate, setMultilineText } from '../core/templates.js';

export async function renderTaskList(container, tasks, mode, emptyConfig) {
  container.replaceChildren();

  if (!tasks || tasks.length === 0) {
    const emptyFrag = await renderTemplate('components/empty-state.html', (f) => {
      ref(f, 'icon').textContent = emptyConfig.icon || 'inbox';
      ref(f, 'title').textContent = emptyConfig.title || '';
      ref(f, 'body').textContent = emptyConfig.body || '';
      const actionEl = ref(f, 'action');
      if (emptyConfig.actionHref && emptyConfig.actionLabel) {
        actionEl.setAttribute('href', emptyConfig.actionHref);
        actionEl.className = `btn-link btn-link--${emptyConfig.actionVariant || 'filled'}`;
        actionEl.textContent = emptyConfig.actionLabel;
        actionEl.hidden = false;
      }
    });
    container.appendChild(emptyFrag);
    return;
  }

  const list = document.createElement('section');
  list.className = 'task-list';
  list.setAttribute('aria-label', mode === 'admin' ? 'Daftar tugas anggota' : 'Daftar tugas saya');

  for (const task of tasks) {
    const cardFrag = await renderTemplate('components/task-card.html', (f) => {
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
        noteTitle.textContent = mode === 'admin'
          ? 'Catatan Verifikasi'
          : `Catatan Pengurus${task.verifier_name ? ` (${task.verifier_name})` : ''}`;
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
        actions.appendChild(verifyBtn);

        const delBtn = document.createElement('m-button');
        delBtn.setAttribute('type', 'button');
        delBtn.setAttribute('variant', 'tonal');
        delBtn.className = 'card-action-group__danger';
        delBtn.setAttribute('data-open-delete', '');
        delBtn.setAttribute('data-action', `/api/admin/monitor/delete/${task.id}`);
        delBtn.setAttribute('data-title', task.title);
        delBtn.textContent = 'Hapus';
        actions.appendChild(delBtn);
      } else if (task.can_edit || task.can_delete) {
        actions.hidden = false;

        if (task.can_edit) {
          const editLink = document.createElement('a');
          editLink.className = 'btn-link btn-link--tonal';
          editLink.setAttribute('href', `/tasks/edit/${task.id}`);
          editLink.setAttribute('data-link', '');
          editLink.innerHTML = `<span class="material-symbols-outlined" aria-hidden="true">edit</span><span>${task.status === 'revision' ? 'Perbaiki Tugas' : 'Ubah'}</span>`;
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
      }
    });

    list.appendChild(cardFrag);
  }

  container.appendChild(list);
}
