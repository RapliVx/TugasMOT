function getThemeMode() {
  return document.documentElement.dataset.themeMode === 'dark' ? 'dark' : 'light';
}

function updateThemeControls(mode) {
  const isDark = mode === 'dark';
  const icon = isDark ? 'light_mode' : 'dark_mode';
  const label = isDark ? 'Beralih ke mode terang' : 'Beralih ke mode gelap';
  const iconMarkup = `<span class="material-symbols-outlined" aria-hidden="true">${icon}</span>`;

  document.querySelectorAll('[data-theme-toggle]').forEach((btn) => {
    if (btn.tagName.toLowerCase() === 'm-icon-button') {
      btn.setAttribute('icon', iconMarkup);
    }
    btn.setAttribute('aria-label', label);
    btn.setAttribute('aria-pressed', String(isDark));
  });
}

export function initThemeToggle() {
  updateThemeControls(getThemeMode());

  document.querySelectorAll('[data-theme-toggle]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const next = getThemeMode() === 'dark' ? 'light' : 'dark';
      document.documentElement.dataset.themeMode = next;
      try {
        localStorage.setItem('tugasmot_theme_mode', next);
      } catch {
        // Ignore storage errors in restricted browsing contexts.
      }
      updateThemeControls(next);
    });
  });
}
