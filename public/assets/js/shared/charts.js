const CHART_JS_URL = '/assets/vendor/chartjs/chart.umd.min.js';
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

let chartJsPromise = null;
let themeObserver = null;
const registry = new Map();
const generations = new WeakMap();

function shortDate(ymd) {
  const parts = String(ymd || '').split('-');
  if (parts.length !== 3) return String(ymd || '');
  return `${Number(parts[2])} ${MONTHS[Number(parts[1]) - 1] || parts[1]}`;
}

function loadChartJs() {
  if (window.Chart) return Promise.resolve(window.Chart);
  if (chartJsPromise) return chartJsPromise;

  chartJsPromise = new Promise((resolve, reject) => {
    const script = document.createElement('script');
    script.src = CHART_JS_URL;
    script.async = true;
    script.onload = () => {
      if (window.Chart) {
        resolve(window.Chart);
      } else {
        chartJsPromise = null;
        reject(new Error('Chart.js gagal dimuat.'));
      }
    };
    script.onerror = () => {
      chartJsPromise = null;
      reject(new Error('Chart.js gagal dimuat.'));
    };
    document.head.appendChild(script);
  });

  return chartJsPromise;
}

function readColor(name, fallback) {
  const value = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
  return value || fallback;
}

function themeColors() {
  const isDark = document.documentElement.dataset.themeMode === 'dark';
  return {
    text: readColor('--mtrl-sys-color-on-surface-variant', isDark ? '#c1c8cd' : '#41484d'),
    grid: readColor('--mtrl-sys-color-outline-variant', isDark ? '#41484d' : '#c1c8cd'),
    surface: readColor('--mtrl-sys-color-surface-container', isDark ? '#1d2022' : '#edf3f7'),
    primary: readColor('--mtrl-sys-color-primary', isDark ? '#8dcdff' : '#006493'),
    secondary: readColor('--mtrl-sys-color-tertiary', isDark ? '#ccc2dc' : '#625b71'),
    tooltipBg: readColor(
      isDark ? '--mtrl-sys-color-surface-container-lowest' : '--mtrl-sys-color-inverse-surface',
      isDark ? '#0c0e10' : '#2b3135'
    ),
    tooltipFg: readColor(
      isDark ? '--mtrl-sys-color-on-surface' : '--mtrl-sys-color-inverse-on-surface',
      isDark ? '#e1e3e4' : '#ecf1f6'
    ),
    isDark,
  };
}

function withAlpha(hex, alpha) {
  const value = String(hex || '').trim();
  const match = value.match(/^#([0-9a-f]{6})$/i);
  if (!match) return value;
  const int = parseInt(match[1], 16);
  const r = (int >> 16) & 255;
  const g = (int >> 8) & 255;
  const b = int & 255;
  return `rgba(${r}, ${g}, ${b}, ${alpha})`;
}

function buildConfig(groups, { ariaLabel, yMax = null }) {
  const colors = themeColors();
  const labels = groups.map((group) => shortDate(group.date));
  const series = groups[0]?.values || [];

  // One shared integer scale for all series so labels, gridlines, and lines line up.
  const allValues = groups.flatMap((group) => group.values.map((v) => Number(v.value) || 0));
  const rawMax = Math.max(1, ...allValues);
  const targetMax = yMax !== null && Number.isFinite(Number(yMax)) && Number(yMax) > 0
    ? Math.max(Math.ceil(Number(yMax)), rawMax)
    : rawMax;
  let step = Math.max(1, Math.ceil(targetMax / 5));
  const magnitude = 10 ** Math.floor(Math.log10(step));
  const normalized = step / magnitude;
  const nice = normalized <= 1 ? 1 : normalized <= 2 ? 2 : normalized <= 5 ? 5 : 10;
  step = nice * magnitude;
  const max = Math.ceil(targetMax / step) * step;
  const yScale = { step, max };

  const palette = [
    { main: colors.primary, soft: withAlpha(colors.primary, 0.14) },
    { main: colors.secondary, soft: withAlpha(colors.secondary, 0.14) },
  ];

  const datasets = series.map((item, index) => {
    const color = palette[index % palette.length];
    const data = groups.map((group) => Number(group.values[index]?.value ?? 0));

    return {
      label: item.label,
      data,
      type: 'line',
      borderColor: color.main,
      backgroundColor: color.soft,
      borderWidth: 2.5,
      pointRadius: 3,
      pointHoverRadius: 5,
      pointBackgroundColor: color.main,
      pointBorderColor: colors.surface,
      pointBorderWidth: 2,
      tension: 0.35,
      fill: true,
      order: index,
    };
  });

  return {
    type: 'line',
    data: { labels, datasets },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      layout: { padding: { top: 6 } },
      animation: { duration: 420, easing: 'easeOutQuart' },
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: {
          position: 'bottom',
          align: 'start',
          labels: {
            color: colors.text,
            usePointStyle: true,
            pointStyle: 'circle',
            boxWidth: 8,
            boxHeight: 8,
            padding: 14,
            font: { family: "'Roboto', system-ui, sans-serif", size: 12, weight: '500' },
          },
        },
        tooltip: {
          backgroundColor: colors.tooltipBg,
          titleColor: colors.tooltipFg,
          bodyColor: colors.tooltipFg,
          padding: 10,
          cornerRadius: 10,
          displayColors: true,
          boxWidth: 8,
          boxHeight: 8,
          usePointStyle: true,
          titleFont: { family: "'Roboto', system-ui, sans-serif", size: 12, weight: '700' },
          bodyFont: { family: "'Roboto', system-ui, sans-serif", size: 12 },
          callbacks: {
            title: (items) => {
              const index = items[0]?.dataIndex ?? 0;
              return groups[index]?.date || '';
            },
          },
        },
      },
      scales: {
        x: {
          grid: { display: false },
          border: { color: colors.grid },
          ticks: {
            color: colors.text,
            maxRotation: 0,
            autoSkip: true,
            maxTicksLimit: 10,
            font: { family: "'Roboto', system-ui, sans-serif", size: 11 },
          },
        },
        y: {
          beginAtZero: true,
          min: 0,
          max: yScale.max,
          grid: { color: colors.grid, drawTicks: false, offset: false },
          border: { display: false },
          ticks: {
            color: colors.text,
            padding: 8,
            stepSize: yScale.step,
            precision: 0,
            font: { family: "'Roboto', system-ui, sans-serif", size: 11 },
          },
        },
      },
    },
    plugins: [{
      id: 'chartAriaLabel',
      afterInit(chart) {
        const canvas = chart.canvas;
        canvas.setAttribute('role', 'img');
        canvas.setAttribute('aria-label', ariaLabel);
      },
    }],
  };
}

function ensureThemeObserver() {
  if (themeObserver || typeof MutationObserver === 'undefined') return;
  themeObserver = new MutationObserver(() => {
    registry.forEach((entry, container) => {
      if (!container.isConnected) {
        entry.chart?.destroy?.();
        registry.delete(container);
        return;
      }
      if (!entry.chart) return;
      const fresh = buildConfig(entry.groups, entry.options);
      entry.chart.options = fresh.options;
      fresh.data.datasets.forEach((dataset, index) => {
        const target = entry.chart.data.datasets[index];
        if (!target) return;
        target.backgroundColor = dataset.backgroundColor;
        target.borderColor = dataset.borderColor;
        target.pointBackgroundColor = dataset.pointBackgroundColor;
        target.pointBorderColor = dataset.pointBorderColor;
      });
      entry.chart.update('none');
    });
  });
  themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme-mode'] });
}

function renderEmpty(container, message) {
  container.replaceChildren();
  const note = document.createElement('p');
  note.className = 'field-hint chart-empty';
  note.textContent = message;
  container.appendChild(note);
}

/**
 * Renders a responsive Chart.js line chart inside a fixed-height holder.
 * @param {HTMLElement|null} container
 * @param {Array<{date: string, values: Array<{label: string, value: number}>}>} groups
 * @param {{ ariaLabel?: string, yMax?: number }} [options]
 */
export async function renderLineChart(container, groups, { ariaLabel = 'Grafik', yMax = null } = {}) {
  if (!container) return;

  const generation = (generations.get(container) || 0) + 1;
  generations.set(container, generation);

  const previous = registry.get(container);
  previous?.chart?.destroy?.();

  if (!groups || groups.length === 0) {
    registry.delete(container);
    renderEmpty(container, 'Belum ada data untuk ditampilkan.');
    return;
  }

  const holder = document.createElement('div');
  holder.className = 'chart-canvas-holder';
  const canvas = document.createElement('canvas');
  holder.appendChild(canvas);
  container.replaceChildren(holder);

  let Chart;
  try {
    Chart = await loadChartJs();
  } catch {
    if (generations.get(container) !== generation) return;
    registry.delete(container);
    renderEmpty(container, 'Grafik tidak dapat dimuat. Periksa koneksi lalu muat ulang halaman.');
    return;
  }

  // Container may have been re-rendered or superseded while Chart.js was loading.
  if (!container.isConnected || generations.get(container) !== generation) return;

  const options = { ariaLabel, yMax };
  const chart = new Chart(canvas.getContext('2d'), buildConfig(groups, options));
  registry.set(container, { chart, groups, options });
  ensureThemeObserver();
}

export function destroyAllCharts() {
  registry.forEach((entry, container) => {
    entry.chart?.destroy?.();
    registry.delete(container);
  });
}

/** Warms up Chart.js so the first dashboard render does not wait for the script. */
export function ensureChartJs() {
  loadChartJs().catch(() => {});
}
