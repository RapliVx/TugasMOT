import { homeForRole } from '../../assets/js/core/access.js';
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
    const toggleBtn = form.querySelector('[data-toggle-password]');
    const submitBtn = form.querySelector('m-button[type="submit"]');
    let submitting = false;

    const applyBranding = async () => {
      try {
        const res = await fetch('/api/branding', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (!res.ok) return;
        const data = await res.json();
        const nameEl = panel.querySelector('[data-ref="brand-name"]');
        const taglineEl = panel.querySelector('[data-ref="brand-tagline"]');
        const institutionEl = panel.querySelector('[data-ref="brand-institution"]');
        const markEl = panel.querySelector('.auth-brand__mark');
        if (data.name && nameEl) nameEl.textContent = data.name;
        if (data.tagline && taglineEl) taglineEl.textContent = data.tagline;
        if (data.institution && institutionEl) {
          institutionEl.textContent = data.institution;
          institutionEl.hidden = false;
        }
        if (markEl && data.name) {
          const parts = String(data.name).trim().split(/\s+/).filter(Boolean);
          markEl.textContent = parts.length === 1 ? parts[0].slice(0, 2).toUpperCase() : `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase();
        }
        if (data.name) document.title = `Masuk | ${data.name}`;
      } catch {
        // Branding is optional; fall back to default copy.
      }
    };
    applyBranding();

    const getInnerInput = (el) => el?.shadowRoot?.querySelector('input') || null;
    const getFieldValue = (el) => String(getInnerInput(el)?.value ?? el?.value ?? '');

    const setPasswordVisible = (visible) => {
      const inner = getInnerInput(passwordField);
      if (inner) {
        inner.type = visible ? 'text' : 'password';
      } else if (passwordField) {
        passwordField.setAttribute('type', visible ? 'text' : 'password');
      }
      if (toggleBtn) {
        toggleBtn.setAttribute('aria-pressed', String(visible));
        toggleBtn.setAttribute('aria-label', visible ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
        toggleBtn.setAttribute('icon', `<span class="material-symbols-outlined" aria-hidden="true">${visible ? 'visibility_off' : 'visibility'}</span>`);
      }
    };

    panel._resetPasswordVisibility = () => setPasswordVisible(false);

    if (toggleBtn) {
      toggleBtn.addEventListener('click', () => {
        const inner = getInnerInput(passwordField);
        const currentlyVisible = inner
          ? inner.type === 'text'
          : toggleBtn.getAttribute('aria-pressed') === 'true';
        setPasswordVisible(!currentlyVisible);
        inner?.focus();
      });
    }

    const ensurePasswordPadding = () => {
      const inner = getInnerInput(passwordField);
      if (inner) inner.style.paddingRight = '44px';
    };
    if (passwordField?.updateComplete) {
      passwordField.updateComplete.then(ensurePasswordPadding).catch(() => {});
    }
    ensurePasswordPadding();

    identifierField?.addEventListener('input', () => identifierField.removeAttribute('error'));
    passwordField?.addEventListener('input', () => passwordField.removeAttribute('error'));

    form.addEventListener('keydown', (event) => {
      if (document.documentElement.dataset.device !== 'desktop') return;
      if (event.key !== 'Enter' || event.isComposing || event.repeat) return;
      if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
      const path = typeof event.composedPath === 'function' ? event.composedPath() : [event.target];
      if (!path.includes(identifierField) && !path.includes(passwordField)) return;
      event.preventDefault();
      if (submitting) return;
      if (typeof form.requestSubmit === 'function') {
        form.requestSubmit();
      } else {
        form.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
      }
    });

    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (submitting) return;
      errorSlot.replaceChildren();
      identifierField?.removeAttribute('error');
      passwordField?.removeAttribute('error');

      const identifier = getFieldValue(identifierField).trim();
      const password = getFieldValue(passwordField);

      if (!identifier || !password) {
        if (!identifier) identifierField?.setAttribute('error', '');
        if (!password) passwordField?.setAttribute('error', '');
        const errBanner = await renderAlertBanner({
          variant: 'error',
          icon: 'error',
          message: 'Email/username dan kata sandi wajib diisi.',
        });
        errorSlot.replaceChildren(errBanner);
        const firstInvalid = !identifier ? identifierField : passwordField;
        getInnerInput(firstInvalid)?.focus();
        return;
      }

      submitting = true;
      if (submitBtn) submitBtn.disabled = true;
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
        await navigate(res.redirect || homeForRole(res.user?.role), { replace: true });
      } catch (err) {
        if (err.status === 409 && err.data?.code === 'ALREADY_AUTHENTICATED') {
          const session = await refreshSession().catch(() => null);
          if (session?.authenticated) {
            preloadForRole(session.user?.role);
            await navigate(err.data.redirect || homeForRole(session.user?.role), { replace: true });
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
        submitting = false;
        if (submitBtn) submitBtn.disabled = false;
        setFormLoading(form, false);
      }
    });
  }

  const identifierField = panel.querySelector('m-text-field[name="identifier"]');
  const passwordField = panel.querySelector('m-text-field[name="password"]');
  identifierField?.removeAttribute('error');
  passwordField?.removeAttribute('error');
  if (passwordField) {
    passwordField.value = '';
    const inner = passwordField.shadowRoot?.querySelector('input');
    if (inner) inner.value = '';
  }
  panel._resetPasswordVisibility?.();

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
