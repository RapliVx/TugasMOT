import { apiRequest, refreshSession } from '../../assets/js/core/api.js';
import { preloadForRole } from '../../assets/js/core/preload.js';
import { appState, navigate } from '../../assets/js/core/state.js';
import { renderTemplate } from '../../assets/js/core/templates.js';
import { setFormLoading } from '../../assets/js/shared/dialogs.js';
import { renderAlertBanner, renderShell } from '../../assets/js/shared/shell.js';

export async function renderLoginPage(panel, url) {
  await renderShell({ pageTitle: 'Masuk' });

  if (!panel.dataset.mounted) {
    panel.dataset.mounted = '1';
    const frag = await renderTemplate('modules/login/page.html');
    panel.replaceChildren(frag);

    const errorSlot = panel.querySelector('[data-ref="error-slot"]');
    const form = panel.querySelector('#login-form');
    const identifierField = form.querySelector('m-text-field[name="identifier"]');
    const passwordField = form.querySelector('m-text-field[name="password"]');

    const getFieldValue = (el) => {
      const inner = el?.shadowRoot?.querySelector('input');
      return String(inner?.value ?? el?.value ?? '');
    };

    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      errorSlot.replaceChildren();

      const identifier = getFieldValue(identifierField).trim();
      const password = getFieldValue(passwordField);

      if (!identifier || !password) {
        const errBanner = await renderAlertBanner({
          variant: 'error',
          icon: 'error',
          message: 'Email/username dan kata sandi wajib diisi.',
        });
        errorSlot.replaceChildren(errBanner);
        return;
      }

      setFormLoading(form, true);
      try {
        const res = await apiRequest('/api/auth/login', {
          method: 'POST',
          body: { identifier, password },
        });
        appState.authenticated = true;
        appState.user = res.user;
        appState.sessionLoaded = true;
        preloadForRole(res.user?.role);
        await navigate(res.redirect || '/tasks', { replace: true });
      } catch (err) {
        if (err.status === 409 && err.data?.code === 'ALREADY_AUTHENTICATED') {
          const session = await refreshSession().catch(() => null);
          if (session?.authenticated) {
            preloadForRole(session.user?.role);
            await navigate(err.data.redirect || (session.user?.role === 'admin' ? '/admin/monitor' : '/tasks'), { replace: true });
            return;
          }
        }
        const errBanner = await renderAlertBanner({
          variant: 'error',
          icon: err.status === 429 ? 'gpp_maybe' : 'error',
          message: err.message || 'Identitas akun atau kata sandi salah.',
        });
        errorSlot.replaceChildren(errBanner);
      } finally {
        setFormLoading(form, false);
      }
    });
  }

  const passwordField = panel.querySelector('m-text-field[name="password"]');
  if (passwordField) passwordField.value = '';

  const noticeSlot = panel.querySelector('[data-ref="notice-slot"]');
  const errorSlot = panel.querySelector('[data-ref="error-slot"]');
  errorSlot.replaceChildren();

  if (url.searchParams.get('keluar') === '1') {
    const infoBanner = await renderAlertBanner({
      variant: 'info',
      icon: 'info',
      message: 'Anda telah keluar dari sesi.',
    });
    noticeSlot.replaceChildren(infoBanner);
  } else {
    noticeSlot.replaceChildren();
  }
}
