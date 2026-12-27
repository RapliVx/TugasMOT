import { isCoordinator } from '../../assets/js/core/access.js';
import { apiRequest, getCachedResponse } from '../../assets/js/core/api.js';
import { ref, renderTemplate } from '../../assets/js/core/templates.js';
import { renderLineChart } from '../../assets/js/shared/charts.js';
import { observeConnectedShapes } from '../../assets/js/shared/connected-shape.js';
import { renderPageIntro, renderShell } from '../../assets/js/shared/shell.js';

export async function renderAdminDashboardPage(panel) {
  await renderShell({ pageTitle: 'Dashboard', activeNav: 'dashboard' });

  if (!panel.dataset.mounted) {
    panel.dataset.mounted = '1';
    const frag = await renderTemplate('modules/admin-dashboard/page.html');
    panel.replaceChildren(frag);

    await renderPageIntro(
      panel.querySelector('[data-ref="intro-slot"]'),
      'Dashboard Pembimbing',
      'Ringkasan antrean verifikasi, kehadiran hari ini, dan tren aktivitas siswa.'
    );

    const kpiGridEl = panel.querySelector('[data-ref="kpi-grid"]');
    const attendanceStripEl = panel.querySelector('[data-ref="attendance-strip"]');
    const taskChartEl = panel.querySelector('[data-ref="task-chart"]');
    const attendanceChartEl = panel.querySelector('[data-ref="attendance-chart"]');
    const attendanceHintEl = panel.querySelector('[data-ref="attendance-hint"]');

    panel._applyDashboard = async (data) => {
      const kpi = data.kpi || {};
      const cards = [
        { label: 'Antrean Tugas', icon: 'schedule', value: kpi.pending_tasks ?? 0, modifier: 'highlight', href: '/admin/monitor?status=pending' },
        { label: 'Absensi Menunggu', icon: 'event_available', value: kpi.pending_attendance ?? 0, modifier: '', href: '/admin/attendance?status=pending' },
        { label: 'Siswa Aktif', icon: 'group', value: kpi.active_members ?? 0, modifier: '', href: isCoordinator() ? '/admin/users?role=student&active=1' : '/journal' },
        { label: 'Tingkat Disetujui', icon: 'task_alt', value: `${Number(kpi.approved_rate ?? 0).toLocaleString('id-ID')}%`, modifier: 'approved', href: '/admin/monitor?status=approved' },
      ];

      const kpiFrags = await Promise.all(cards.map((card) => renderTemplate('components/kpi-card.html', (f) => {
        const cardEl = ref(f, 'card');
        cardEl.setAttribute('href', card.href);
        cardEl.classList.toggle('kpi-card--highlight', card.modifier === 'highlight');
        cardEl.classList.toggle('kpi-card--approved', card.modifier === 'approved');
        ref(f, 'label').textContent = card.label;
        ref(f, 'icon').textContent = card.icon;
        ref(f, 'value').textContent = String(card.value);
      })));
      kpiGridEl.replaceChildren(...kpiFrags);
      observeConnectedShapes(kpiGridEl);

      const today = data.attendance_today || {};
      const todayTiles = [
        { href: '/admin/attendance?status=approved', value: today.approved ?? 0, label: 'Hadir', modifier: 'approved' },
        { href: '/admin/attendance?status=pending', value: today.pending ?? 0, label: 'Menunggu', modifier: 'pending' },
        { href: '/admin/attendance?type=leave', value: today.leave ?? 0, label: 'Izin', modifier: 'info' },
        { href: '/admin/attendance?status=missing', value: today.missing ?? 0, label: 'Belum Absen', modifier: (today.missing ?? 0) > 0 ? 'attention' : '' },
      ];
      const tileFrags = await Promise.all(todayTiles.map((tile) => renderTemplate('components/status-tile.html', (f) => {
        const el = ref(f, 'tile');
        el.setAttribute('href', tile.href);
        if (tile.modifier) el.classList.add(`status-tile--${tile.modifier}`);
        ref(f, 'value').textContent = String(tile.value);
        ref(f, 'label').textContent = tile.label;
      })));
      attendanceStripEl.replaceChildren(...tileFrags);
      observeConnectedShapes(attendanceStripEl);

      attendanceHintEl.textContent = `Dari ${today.total_members ?? 0} siswa aktif per ${data.server_date || 'hari ini'}.`;

      panel.querySelectorAll('[data-coordinator-only]').forEach((el) => {
        el.hidden = !isCoordinator();
      });
      const quickLinks = panel.querySelector('.quick-links');
      if (quickLinks) observeConnectedShapes(quickLinks);

      renderLineChart(taskChartEl, (data.task_trend || []).map((row) => ({
        date: row.date,
        values: [
          { label: 'Selesai', value: row.completed },
          { label: 'Diverifikasi', value: row.verified },
        ],
      })), { ariaLabel: 'Tren tugas selesai dan diverifikasi 14 hari terakhir', yMax: 10 });

      renderLineChart(attendanceChartEl, (data.attendance_trend || []).map((row) => ({
        date: row.date,
        values: [
          { label: 'Masuk', value: row.present },
          { label: 'Izin', value: row.leave },
        ],
      })), { ariaLabel: 'Tren kehadiran anggota 7 hari terakhir' });
    };
  }

  const syncRoleLinks = () => {
    panel.querySelectorAll('[data-coordinator-only]').forEach((el) => {
      el.hidden = !isCoordinator();
    });
    const quickLinks = panel.querySelector('.quick-links');
    if (quickLinks) observeConnectedShapes(quickLinks);
  };
  syncRoleLinks();

  const load = async () => {
    try {
      const data = await apiRequest('/api/admin/dashboard', { noCache: true, skipDedup: true });
      await panel._applyDashboard(data);
    } catch {
      // Errors are surfaced globally by apiRequest.
    }
  };

  await load();
}
