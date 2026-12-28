function getThemeMode() {
  return document.documentElement.dataset.themeMode === 'dark' ? 'dark' : 'light';
}

export function syncThemeControls(root = document) {
  const isDark = getThemeMode() === 'dark';
  const icon = isDark ? 'light_mode' : 'dark_mode';
  const label = isDark ? 'Beralih ke mode terang' : 'Beralih ke mode gelap';
  const iconMarkup = `<span class="material-symbols-outlined" aria-hidden="true">${icon}</span>`;

  const themeMeta = document.querySelector('meta[name="theme-color"]');
  if (themeMeta) {
    themeMeta.setAttribute('content', isDark ? '#191c1e' : '#006493');
  }

  root.querySelectorAll('[data-theme-toggle]').forEach((btn) => {
    if (btn.tagName.toLowerCase() === 'm-icon-button') {
      btn.setAttribute('icon', iconMarkup);
    }
    btn.setAttribute('aria-label', label);
    btn.setAttribute('aria-pressed', String(isDark));
  });
}

export function initThemeToggleDelegation() {
  document.addEventListener('click', (event) => {
    const btn = event.target.closest('[data-theme-toggle]');
    if (!btn) return;
    const next = getThemeMode() === 'dark' ? 'light' : 'dark';
    document.documentElement.dataset.themeMode = next;
    try {
      localStorage.setItem('tugasmot_theme_mode', next);
    } catch {
      // Ignore storage errors in restricted browsing contexts.
    }
    syncThemeControls(document);
  });
}
