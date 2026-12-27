import { apiRequest, invalidateApiCache } from '../core/api.js';
import { appState } from '../core/state.js';

let pollTimer = null;
let initialized = false;
let globalListenersBound = false;
let visibilityListenerBound = false;
let activeSlot = null;
let currentItems = [];

function formatTime(iso) {
  if (!iso) return '';
  const parts = String(iso).split(' ');
  if (parts.length < 2) return String(iso);
  const [y, m, d] = parts[0].split('-');
  return `${d}/${m}/${y} ${parts[1].slice(0, 5)} WIB`;
}

function closePanel(slot) {
  if (!slot) return;
  const panel = slot.querySelector('[data-notification-panel]');
  const toggle = slot.querySelector('[data-notification-toggle]');
  if (panel) panel.hidden = true;
  if (toggle) toggle.setAttribute('aria-expanded', 'false');
}

function ensurePanel(slot) {
  let panel = slot.querySelector('[data-notification-panel]');
  if (panel) return panel;

  panel = document.createElement('div');
  panel.className = 'notification-panel';
  panel.setAttribute('data-notification-panel', '');
  panel.hidden = true;

  const header = document.createElement('div');
  header.className = 'notification-panel__header';
  const heading = document.createElement('span');
  heading.className = 'notification-panel__title';
  heading.textContent = 'Notifikasi';
  const markBtn = document.createElement('button');
  markBtn.type = 'button';
  markBtn.className = 'btn-link btn-link--text notification-panel__mark';
  markBtn.setAttribute('data-notification-mark', '');
  markBtn.textContent = 'Tandai dibaca';
  header.append(heading, markBtn);

  const list = document.createElement('div');
  list.className = 'notification-panel__list';
  list.setAttribute('data-notification-list', '');

  panel.append(header, list);

  markBtn.addEventListener('click', async (event) => {
    event.stopPropagation();
    try {
      await apiRequest('/api/notifications/read', { method: 'POST' });
      currentItems = currentItems.map((item) => ({ ...item, unread: false }));
      renderList(panel, currentItems, null);
      updateBadge(slot, 0);
    } catch {
      // Keep the panel usable when the request fails.
    }
  });

  if (!globalListenersBound) {
    globalListenersBound = true;
    document.addEventListener('click', (event) => {
      if (!(event.target instanceof Node) || !activeSlot) return;
      const currentPanel = activeSlot.querySelector('[data-notification-panel]');
      if (!currentPanel) return;
      if (currentPanel.contains(event.target) || activeSlot.contains(event.target)) return;
      closePanel(activeSlot);
    });

    document.addEventListener('keydown', (event) => {
      if (event.key !== 'Escape' || !activeSlot) return;
      closePanel(activeSlot);
    });
  }

  slot.appendChild(panel);
  return panel;
}

function updateBadge(slot, unread) {
  const badge = slot.querySelector('[data-notification-badge]');
  const bell = slot.querySelector('[data-notification-toggle]');
  if (badge) {
    badge.hidden = unread <= 0;
    badge.textContent = unread > 9 ? '9+' : String(unread);
  }
  if (bell) {
    bell.setAttribute('aria-label', unread > 0 ? `Notifikasi, ${unread} belum dibaca` : 'Notifikasi');
  }
}

function renderList(panel, items, unread) {
  const list = panel.querySelector('[data-notification-list]');
  list.replaceChildren();
  if (!items.length) {
    const empty = document.createElement('p');
    empty.className = 'notification-panel__empty';
    empty.textContent = 'Belum ada notifikasi.';
    list.appendChild(empty);
    return;
  }
  items.forEach((item) => {
    const link = document.createElement('a');
    link.className = `notification-item${item.unread ? ' notification-item--unread' : ''}`;
    link.setAttribute('href', item.href || '#');
    link.setAttribute('data-link', '');

    const icon = document.createElement('span');
    icon.className = 'material-symbols-outlined notification-item__icon';
    icon.setAttribute('aria-hidden', 'true');
    icon.textContent = item.icon || 'notifications';

    const text = document.createElement('span');
    text.className = 'notification-item__text';
    const title = document.createElement('span');
    title.className = 'notification-item__title';
    title.textContent = item.title || '';
    const body = document.createElement('span');
    body.className = 'notification-item__body';
    body.textContent = item.body || '';
    const time = document.createElement('span');
    time.className = 'notification-item__time';
    time.textContent = formatTime(item.time);
    text.append(title, body, time);

    link.append(icon, text);
    link.addEventListener('click', () => {
      closePanel(activeSlot);
    });
    list.appendChild(link);
  });
}

async function refreshNotifications(slot) {
  if (!appState.authenticated || !appState.user) return;
  try {
    invalidateApiCache('/api/notifications');
    const data = await apiRequest('/api/notifications', { noCache: true, skipDedup: true });
    currentItems = data.items || [];
    const panel = slot.querySelector('[data-notification-panel]');
    if (panel) renderList(panel, currentItems, data.unread);
    updateBadge(slot, Number(data.unread || 0));
  } catch {
    // Notifications are non-critical; ignore transient errors.
  }
}

export function initNotifications(slot) {
  if (!slot) return;
  const toggle = slot.querySelector('[data-notification-toggle]');
  if (!toggle) return;

  activeSlot = slot;
  slot.classList.add('topbar-notifications');
  if (!slot.querySelector('[data-notification-badge]')) {
    const badge = document.createElement('span');
    badge.className = 'notification-badge';
    badge.setAttribute('data-notification-badge', '');
    badge.hidden = true;
    badge.setAttribute('aria-hidden', 'true');
    slot.appendChild(badge);
  }

  ensurePanel(slot);

  // Rebind per rendered toggle (topbar is re-created when the role changes).
  if (!toggle.dataset.notificationBound) {
    toggle.dataset.notificationBound = '1';
    toggle.addEventListener('click', (event) => {
      event.stopPropagation();
      const panel = slot.querySelector('[data-notification-panel]');
      if (!panel) return;
      const willOpen = panel.hidden;
      panel.hidden = !willOpen;
      toggle.setAttribute('aria-expanded', String(willOpen));
      if (willOpen) refreshNotifications(slot);
    });
  }

  if (!initialized) {
    initialized = true;
    pollTimer = window.setInterval(() => {
      if (document.visibilityState === 'visible' && appState.authenticated && activeSlot?.isConnected) {
        refreshNotifications(activeSlot);
      }
    }, 60_000);
  }

  if (!visibilityListenerBound) {
    visibilityListenerBound = true;
    document.addEventListener('visibilitychange', () => {
      if (document.visibilityState === 'visible' && appState.authenticated && activeSlot?.isConnected) {
        refreshNotifications(activeSlot);
      }
    });
  }

  refreshNotifications(slot);
}

export function stopNotifications() {
  if (pollTimer) {
    window.clearInterval(pollTimer);
    pollTimer = null;
  }
}

export function resetNotifications() {
  stopNotifications();
  initialized = false;
  currentItems = [];
  activeSlot = null;
}
