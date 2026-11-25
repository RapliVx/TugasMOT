export const appState = {
  user: null,
  authenticated: false,
  sessionLoaded: false,
  flash: null,
  navigator: null,
};

export function setFlash(type, message) {
  appState.flash = { type, message };
}

export function consumeFlash() {
  const current = appState.flash;
  appState.flash = null;
  return current;
}

export function navigate(href, { replace = false } = {}) {
  if (typeof appState.navigator === 'function') {
    return appState.navigator(href, { replace });
  }
  window.location.assign(href);
  return Promise.resolve();
}
