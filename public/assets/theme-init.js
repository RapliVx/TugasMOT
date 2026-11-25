(() => {
  try {
    const saved = localStorage.getItem('tugasmot_theme_mode');
    const prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
    const mode = saved === 'dark' || saved === 'light' ? saved : (prefersDark ? 'dark' : 'light');
    document.documentElement.dataset.theme = 'ocean';
    document.documentElement.dataset.themeMode = mode;
  } catch {
    document.documentElement.dataset.theme = 'ocean';
    document.documentElement.dataset.themeMode = 'light';
  }
})();
