const observedContainers = new Map();
let resizeObserver = null;
let resizeTimer = null;

function ensureObserver() {
  if (resizeObserver || typeof ResizeObserver === 'undefined') return;
  resizeObserver = new ResizeObserver((entries) => {
    for (const entry of entries) {
      const options = observedContainers.get(entry.target);
      if (options) {
        applyConnectedShapes(entry.target, options);
      }
    }
  });
}

if (typeof window !== 'undefined') {
  window.addEventListener('resize', () => {
    if (resizeTimer) window.clearTimeout(resizeTimer);
    resizeTimer = window.setTimeout(() => {
      for (const [container, options] of observedContainers.entries()) {
        if (container.isConnected) {
          applyConnectedShapes(container, options);
        } else {
          observedContainers.delete(container);
          resizeObserver?.unobserve(container);
        }
      }
    }, 50);
  });
}

function countGridTracks(rawCols) {
  let depth = 0;
  let count = 0;
  let token = '';

  const flush = () => {
    const trimmed = token.trim();
    token = '';
    if (!trimmed) return;
    const repeatMatch = /^repeat\(\s*(\d+)\s*,/i.exec(trimmed);
    count += repeatMatch ? Number(repeatMatch[1]) : 1;
  };

  for (const ch of rawCols) {
    if (ch === '(') {
      depth += 1;
      token += ch;
    } else if (ch === ')') {
      depth = Math.max(0, depth - 1);
      token += ch;
    } else if (/\s/.test(ch) && depth === 0) {
      flush();
    } else {
      token += ch;
    }
  }
  flush();
  return count;
}

function resolveGridColumns(container, itemCount, explicitCols) {
  if (typeof explicitCols === 'number' && explicitCols > 0) {
    return explicitCols;
  }

  const mode = container.dataset.connected || 'grid';
  if (mode === 'col') return 1;
  if (mode === 'row') return Math.max(1, itemCount);

  const style = window.getComputedStyle(container);
  if (style.display.includes('grid')) {
    const rawCols = style.gridTemplateColumns.trim();
    if (rawCols && rawCols !== 'none') {
      const count = countGridTracks(rawCols);
      if (count > 0) return count;
    }
  }

  if (style.display.includes('flex') && style.flexDirection.startsWith('row')) {
    return Math.max(1, itemCount);
  }

  return 1;
}

/**
 * Applies M3 connected corner radii (`--tm-radius` + `--task-card-radius` + `--mtrl-button-shape`)
 * across any 1D or 2D container (`row`, `col`, or responsive multi-column `grid`).
 *
 * @param {HTMLElement|null} container
 * @param {{ outer?: string, inner?: string, columns?: number }} [options]
 */
export function applyConnectedShapes(container, options = {}) {
  if (!container) return;

  const mode = container.dataset.connected || 'grid';
  if (mode === 'grid' && !options.columns && container.offsetWidth === 0 && container.offsetHeight === 0) {
    return;
  }

  const items = [];
  for (const child of Array.from(container.children)) {
    if (!(child instanceof HTMLElement)) continue;
    if (child.hidden || window.getComputedStyle(child).display === 'none') {
      child.style.removeProperty('--tm-radius');
      continue;
    }
    items.push(child);
  }
  const total = items.length;
  if (total === 0) return;

  const outer = options.outer || 'var(--tm-shape-outer, 20px)';
  const inner = options.inner || 'var(--tm-shape-inner, 6px)';
  const cols = resolveGridColumns(container, total, options.columns);

  items.forEach((item, index) => {
    const row = Math.floor(index / cols);
    const col = index % cols;

    const hasUp = row > 0;
    const hasDown = index + cols < total;
    const hasLeft = col > 0;
    const hasRight = col < cols - 1 && index + 1 < total;

    const tl = !hasUp && !hasLeft ? outer : inner;
    const tr = !hasUp && !hasRight ? outer : inner;
    const br = !hasDown && !hasRight ? outer : inner;
    const bl = !hasDown && !hasLeft ? outer : inner;

    item.style.setProperty('--tm-radius', `${tl} ${tr} ${br} ${bl}`);
  });
}

/**
 * Applies connected shapes immediately and keeps them synchronized when the container resizes
 * (e.g., switching between 1-column mobile, 2-column desktop, and 3-column wide desktop).
 *
 * @param {HTMLElement|null} container
 * @param {{ outer?: string, inner?: string, columns?: number }} [options]
 */
export function observeConnectedShapes(container, options = {}) {
  if (!container) return;
  applyConnectedShapes(container, options);
  observedContainers.set(container, options);
  ensureObserver();
  resizeObserver?.observe(container);
}
