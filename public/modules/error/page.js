import { homeForRole } from '../../assets/js/core/access.js';
import { appState } from '../../assets/js/core/state.js';
import { ref, renderTemplate } from '../../assets/js/core/templates.js';
import { renderShell } from '../../assets/js/shared/shell.js';

export async function renderErrorPage(panel, { status = 404, title = 'Halaman Tidak Ditemukan (404)', body = 'Halaman atau data yang Anda cari tidak tersedia.' } = {}) {
  await renderShell({ pageTitle: String(status) });

  const homePath = appState.authenticated
    ? homeForRole(appState.user?.role)
    : '/login';

  const frag = await renderTemplate('modules/error/page.html', (f) => {
    ref(f, 'icon').textContent = status === 403 ? 'lock' : 'search_off';
    ref(f, 'title').textContent = title;
    ref(f, 'body').textContent = body;
    ref(f, 'home-link').setAttribute('href', homePath);
  });
  panel.replaceChildren(frag);
}
