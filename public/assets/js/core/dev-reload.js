export function initDevHotReload() {
  const isLocal = ['localhost', '127.0.0.1'].includes(window.location.hostname)
    || window.location.hostname.startsWith('192.168.');
  if (!isLocal) return;

  let currentStamp = null;
  let timerId = null;

  const checkStamp = async () => {
    if (document.hidden) return;
    try {
      const response = await fetch('/api/dev/stamp', {
        cache: 'no-store',
        headers: { Accept: 'application/json' },
      });
      if (response.status === 404) {
        if (timerId !== null) clearInterval(timerId);
        return;
      }
      if (!response.ok) return;
      const data = await response.json();
      if (currentStamp === null) {
        currentStamp = data.stamp;
      } else if (data.stamp && data.stamp !== currentStamp) {
        window.location.reload();
      }
    } catch {
      // Ignore transient network errors while container restarts.
    }
  };

  checkStamp();
  timerId = window.setInterval(checkStamp, 1500);
}
