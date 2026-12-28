(() => {
  const root = document.documentElement;
  root.dataset.theme = 'ocean';

  try {
    const saved = localStorage.getItem('tugasmot_theme_mode');
    const prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
    const mode = saved === 'dark' || saved === 'light' ? saved : (prefersDark ? 'dark' : 'light');
    root.dataset.themeMode = mode;
  } catch {
    root.dataset.themeMode = 'light';
  }

  const themeMeta = document.querySelector('meta[name="theme-color"]');
  if (themeMeta) {
    themeMeta.setAttribute('content', root.dataset.themeMode === 'dark' ? '#191c1e' : '#006493');
  }

  function detectDeviceByUa() {
    const uaData = navigator.userAgentData;
    if (uaData && typeof uaData.mobile === 'boolean') {
      if (uaData.mobile) return 'mobile';
      const platform = String(uaData.platform || '').toLowerCase();
      if (platform === 'android') return 'mobile';
      if (['windows', 'macos', 'chrome os', 'linux'].includes(platform)) return 'desktop';
    }

    const ua = String(navigator.userAgent || '').toLowerCase();
    if (!ua) return null;

    if (/(android|iphone|ipod|ipad|iemobile|opera mini|blackberry|webos|\bmobile\b)/i.test(ua)) {
      return 'mobile';
    }

    if (/(windows nt|win64|win32|wow64|macintosh|mac os x|\bcros\b|\bx11\b|\blinux\b)/i.test(ua)) {
      return 'desktop';
    }

    return null;
  }

  function detectDeviceByDpiFallback() {
    const mm = typeof window.matchMedia === 'function' ? window.matchMedia.bind(window) : null;
    const dpr = Number(window.devicePixelRatio) || 1;
    const highDpi = dpr >= 2 || Boolean(mm && mm('(min-resolution: 192dpi)').matches);
    const mediumDpi = dpr >= 1.5 || Boolean(mm && mm('(min-resolution: 144dpi)').matches);
    const coarsePointer = Boolean(mm && mm('(pointer: coarse)').matches);
    const finePointer = Boolean(mm && mm('(pointer: fine)').matches);
    const shortSide = Math.min(
      window.screen?.width || window.innerWidth || 0,
      window.screen?.height || window.innerHeight || 0
    );

    if ((highDpi && !finePointer) || (mediumDpi && coarsePointer)) {
      return 'mobile';
    }
    if (coarsePointer && shortSide > 0 && shortSide < 900) {
      return 'mobile';
    }
    if (shortSide > 0 && shortSide < 600) {
      return 'mobile';
    }
    if (dpr < 1.5 || finePointer || shortSide >= 768) {
      return 'desktop';
    }
    return (window.innerWidth || 0) >= 840 ? 'desktop' : 'mobile';
  }

  function applyDeviceDataset() {
    const detected = detectDeviceByUa() || detectDeviceByDpiFallback();
    root.dataset.device = detected;
    return detected;
  }

  applyDeviceDataset();
})();
