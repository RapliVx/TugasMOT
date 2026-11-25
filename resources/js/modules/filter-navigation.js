let activeFilterController = null;

export async function loadFilteredContent(href, pushState = true) {
  const container = document.querySelector('[data-tasks-content]');
  if (!container) {
    window.location.assign(href);
    return;
  }

  if (activeFilterController) {
    activeFilterController.abort();
  }
  activeFilterController = new AbortController();

  const targetUrl = new URL(href, window.location.origin);
  const currentUrl = new URL(window.location.href);

  if (pushState && targetUrl.pathname === currentUrl.pathname && targetUrl.search === currentUrl.search) {
    return;
  }

  container.classList.add('is-loading');

  try {
    const response = await fetch(targetUrl.href, {
      signal: activeFilterController.signal,
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
      },
    });

    if (!response.ok) {
      throw new Error(`HTTP ${response.status}`);
    }

    const html = await response.text();
    const doc = new DOMParser().parseFromString(html, 'text/html');
    const newContainer = doc.querySelector('[data-tasks-content]');

    if (!newContainer) {
      window.location.assign(targetUrl.href);
      return;
    }

    const performUpdate = () => {
      container.innerHTML = newContainer.innerHTML;

      const currentStrip = document.querySelector('.status-strip, .kpi-grid');
      const newStrip = doc.querySelector('.status-strip, .kpi-grid');
      if (currentStrip && newStrip) {
        currentStrip.innerHTML = newStrip.innerHTML;
      }

      const currentChips = document.querySelector('m-chips[data-filter-chips]');
      const newChips = doc.querySelector('m-chips[data-filter-chips]');
      if (currentChips && newChips) {
        const targetValue = newChips.getAttribute('value') || newChips.value || 'all';
        currentChips.value = targetValue;
        currentChips.setAttribute('value', targetValue);

        newChips.querySelectorAll('m-chip').forEach((newChip) => {
          const val = newChip.getAttribute('value');
          const oldChip = currentChips.querySelector(`m-chip[value="${CSS.escape(val)}"]`);
          if (oldChip) {
            oldChip.textContent = newChip.textContent;
            const isSelected = val === targetValue;
            if ('selected' in oldChip) oldChip.selected = isSelected;
            if (isSelected) {
              oldChip.setAttribute('selected', '');
            } else {
              oldChip.removeAttribute('selected');
            }
          }
        });
      }

      const currentPills = document.querySelector('.active-filter-pills');
      const newPills = doc.querySelector('.active-filter-pills');
      if (currentPills && newPills) {
        currentPills.innerHTML = newPills.innerHTML;
      } else if (currentPills && !newPills) {
        currentPills.remove();
      }

      if (pushState) {
        window.history.pushState({ href: targetUrl.href }, '', targetUrl.href);
      }
    };

    if (document.startViewTransition) {
      document.startViewTransition(performUpdate);
    } else {
      performUpdate();
    }
  } catch (err) {
    if (err.name === 'AbortError') {
      return;
    }
    console.error('Filter fetch error, fallback to page navigation:', err);
    window.location.assign(targetUrl.href);
  } finally {
    container.classList.remove('is-loading');
  }
}

export function initFilterChips() {
  document.querySelectorAll('m-chips[data-filter-chips]').forEach((chipsEl) => {
    chipsEl.addEventListener('change', (event) => {
      const selectedValue = event.detail?.value ?? chipsEl.value;
      const value = Array.isArray(selectedValue) ? selectedValue[0] : selectedValue;
      const targetChip = value
        ? chipsEl.querySelector(`m-chip[value="${CSS.escape(String(value))}"]`)
        : chipsEl.querySelector('m-chip[value="all"]');

      const href = targetChip?.getAttribute('data-href');
      if (href) {
        loadFilteredContent(href);
      }
    });
  });

  document.addEventListener('click', (event) => {
    const chip = event.target.closest('m-chip[data-href]');
    if (!chip) return;
    const chipsEl = chip.closest('m-chips[data-filter-chips]');
    if (!chipsEl) return;
    const href = chip.getAttribute('data-href');
    if (href) {
      event.preventDefault();
      loadFilteredContent(href);
    }
  });

  document.addEventListener('click', (event) => {
    const tile = event.target.closest('.status-strip a[href]');
    if (!tile) return;
    if (!document.querySelector('[data-tasks-content]')) return;
    const href = tile.getAttribute('href');
    if (href) {
      event.preventDefault();
      loadFilteredContent(href);
    }
  });

  document.addEventListener('click', (event) => {
    const link = event.target.closest('[data-tasks-content] .empty-state a[href]');
    if (!link) return;
    const href = link.getAttribute('href');
    if (href && (href.includes('/tasks') || href.includes('/admin/monitor'))) {
      event.preventDefault();
      loadFilteredContent(href);
    }
  });

  window.addEventListener('popstate', () => {
    if (document.querySelector('[data-tasks-content]')) {
      loadFilteredContent(window.location.href, false);
    }
  });
}
