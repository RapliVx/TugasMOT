import { appState } from '../core/state.js';
import { ref, renderTemplate } from '../core/templates.js';
import { renderShell } from '../modules/shell.js';

export async function renderErrorPage({ status = 404, title = 'Halaman Tidak Ditemukan (404)', body = 'Halaman atau data yang Anda cari tidak tersedia.' } = {}) {
  await renderShell({ pageTitle: String(status) });

  const homePath = appState.authenticated
    ? (appState.user?.role === 'admin' ? '/admin/monitor' : '/tasks')
    : '/login';

  const pageSlot = document.getElementById('page-slot');
  const frag = await renderTemplate('pages/error.html', (f) => {
    ref(f, 'icon').textContent = status === 403 ? 'lock' : 'search_off';
    ref(f, 'title').textContent = title;
    ref(f, 'body').textContent = body;
    ref(f, 'home-link').setAttribute('href', homePath);
  });
  pageSlot.replaceChildren(frag);
}
