import { apiRequest } from '../../assets/js/core/api.js';
import { renderTemplate } from '../../assets/js/core/templates.js';
import { observeConnectedShapes } from '../../assets/js/shared/connected-shape.js';
import { renderPageIntro, renderShell } from '../../assets/js/shared/shell.js';
import { renderEmptyState } from '../../assets/js/shared/task-list.js';

export async function renderAnnouncementsPage(panel) {
  await renderShell({ pageTitle: 'Pengumuman', activeNav: 'announcements' });

  if (!panel.dataset.mounted) {
    panel.dataset.mounted = '1';
    const frag = await renderTemplate('modules/announcements/page.html');
    panel.replaceChildren(frag);

    await renderPageIntro(
      panel.querySelector('[data-ref="intro-slot"]'),
      'Pengumuman',
      'Informasi terbaru dari koordinator untuk siswa dan pembimbing.'
    );

    const messageEl = panel.querySelector('[data-announcement-message]');
    const listEl = panel.querySelector('[data-announcement-list]');

    panel._loadAnnouncements = async () => {
      messageEl.textContent = 'Memuat pengumuman...';
      messageEl.className = 'alert-banner alert-banner--info';
      messageEl.hidden = false;
      try {
        const data = await apiRequest('/api/announcements', { noCache: true, skipDedup: true });
        const items = (data.announcements || []).filter((item) => item.is_active !== false);
        listEl.replaceChildren();
        if (!items.length) {
          await renderEmptyState(listEl, {
            icon: 'campaign',
            title: 'Belum ada pengumuman',
            body: 'Informasi terbaru dari koordinator akan tampil di halaman ini.',
          });
        }
        items.forEach((item) => {
          const card = document.createElement('article');
          card.className = 'announcement-card';
          const title = document.createElement('h2');
          title.className = 'announcement-card__title';
          title.textContent = item.title;
          const meta = document.createElement('p');
          meta.className = 'field-hint';
          meta.textContent = `${item.author_name || 'Koordinator'} | ${item.created_at_label || ''}`;
          const body = document.createElement('p');
          body.className = 'announcement-card__body';
          body.textContent = item.body;
          card.append(title, meta, body);
          listEl.appendChild(card);
        });
        observeConnectedShapes(listEl);
        messageEl.hidden = true;
      } catch (error) {
        messageEl.textContent = error.message || 'Gagal memuat pengumuman.';
        messageEl.className = 'alert-banner alert-banner--error';
      }
    };
  }

  await panel._loadAnnouncements();
}
