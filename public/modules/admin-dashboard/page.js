import { isCoordinator, isTeacher } from '../../assets/js/core/access.js';
import { apiRequest } from '../../assets/js/core/api.js';
import { ref, renderTemplate } from '../../assets/js/core/templates.js';
import { renderLineChart } from '../../assets/js/shared/charts.js';
import { observeConnectedShapes } from '../../assets/js/shared/connected-shape.js';
import { renderPageIntro, renderShell } from '../../assets/js/shared/shell.js';

export async function renderAdminDashboardPage(panel) {
  const teacher = isTeacher();
  await renderShell({
    pageTitle: teacher ? 'Dashboard Guru Pembimbing' : 'Dashboard Pembimbing PKL',
    activeNav: 'dashboard',
  });

  if (!panel.dataset.mounted) {
    panel.dataset.mounted = '1';
    const frag = await renderTemplate('modules/admin-dashboard/page.html');
    panel.replaceChildren(frag);

    const kpiGridEl = panel.querySelector('[data-ref="kpi-grid"]');
    const attendanceStripEl = panel.querySelector('[data-ref="attendance-strip"]');
    const taskChartEl = panel.querySelector('[data-ref="task-chart"]');
    const attendanceChartEl = panel.querySelector('[data-ref="attendance-chart"]');
    const attendanceHintEl = panel.querySelector('[data-ref="attendance-hint"]');

    panel._applyDashboard = async (data) => {
      const kpi = data.kpi || {};
      const teacherMode = isTeacher();
      const cards = teacherMode
        ? [
            { label: 'Belum Diverifikasi', icon: 'schedule', value: kpi.pending_tasks ?? 0, modifier: 'highlight', href: '/admin/monitor?status=pending' },
            { label: 'Absensi Menunggu', icon: 'event_available', value: kpi.pending_attendance ?? 0, modifier: '', href: '/admin/attendance?status=pending' },
            { label: 'Siswa Bimbingan', icon: 'school', value: kpi.active_members ?? 0, modifier: '', href: isCoordinator() ? '/admin/users?role=student&active=1' : '/journal' },
            { label: 'Kegiatan Disetujui', icon: 'task_alt', value: `${Number(kpi.approved_rate ?? 0).toLocaleString('id-ID')}%`, modifier: 'approved', href: '/admin/monitor?status=approved' },
          ]
        : [
            { label: 'Antrean Verifikasi', icon: 'schedule', value: kpi.pending_tasks ?? 0, modifier: 'highlight', href: '/admin/monitor?status=pending' },
            { label: 'Menunggu Paraf', icon: 'draw', value: kpi.signable_attendance ?? kpi.pending_attendance ?? 0, modifier: '', href: '/admin/attendance?status=signable' },
            { label: 'Siswa PKL Aktif', icon: 'school', value: kpi.active_members ?? 0, modifier: '', href: isCoordinator() ? '/admin/users?role=student&active=1' : '/journal' },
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

      attendanceHintEl.textContent = `Dari ${today.total_members ?? 0} ${teacherMode ? 'siswa bimbingan' : 'siswa PKL'} aktif per ${data.server_date || 'hari ini'}.`;

      renderLineChart(taskChartEl, (data.task_trend || []).map((row) => ({
        date: row.date,
        values: [
          { label: 'Selesai', value: row.completed },
          { label: 'Diverifikasi', value: row.verified },
        ],
      })), { ariaLabel: 'Tren kegiatan selesai dan diverifikasi 14 hari terakhir', yMax: 10 });

      renderLineChart(attendanceChartEl, (data.attendance_trend || []).map((row) => ({
        date: row.date,
        values: [
          { label: 'Masuk', value: row.present },
          { label: 'Izin', value: row.leave },
        ],
      })), { ariaLabel: 'Tren kehadiran siswa 7 hari terakhir' });
    };
  }

  await renderPageIntro(
    panel.querySelector('[data-ref="intro-slot"]'),
    teacher ? 'Dashboard Guru Pembimbing' : 'Dashboard Pembimbing PKL',
    teacher
      ? 'Pantau catatan harian, kehadiran, dan progres kegiatan siswa bimbingan Anda.'
      : 'Verifikasi kegiatan harian, sahkan kehadiran dengan TTD, dan pantau siswa PKL.'
  );

  const bannerEl = panel.querySelector('[data-role-banner]');
  const bannerIconEl = panel.querySelector('[data-role-banner-icon]');
  const bannerTextEl = panel.querySelector('[data-role-banner-text]');
  if (bannerEl && bannerTextEl) {
    if (teacher) {
      bannerEl.hidden = false;
      if (bannerIconEl) bannerIconEl.textContent = 'co_present';
      bannerTextEl.textContent = 'Mode Pemantauan Guru Pembimbing: Anda dapat meninjau jurnal, absensi, dan rekap siswa bimbingan serta menulis catatan di Catatan Harian. Verifikasi kegiatan dan TTD dilakukan oleh Pembimbing PKL.';
    } else {
      bannerEl.hidden = true;
      bannerTextEl.textContent = '';
    }
  }

  const menuTitle = panel.querySelector('[data-ref="menu-title"]');
  const menuHint = panel.querySelector('[data-ref="menu-hint"]');
  if (menuTitle) menuTitle.textContent = teacher ? 'Menu Guru Pembimbing' : 'Menu Pembimbing PKL';
  if (menuHint) {
    menuHint.textContent = teacher
      ? 'Pintasan pemantauan dan laporan siswa bimbingan.'
      : 'Pintasan verifikasi, pengesahan absensi, dan laporan PKL.';
  }
  const labels = teacher
    ? { journal: 'Catatan Harian', monitor: 'Pantau Kegiatan', attendance: 'Pantau Absensi', recap: 'Rekap Bulanan', export: 'Ekspor Laporan' }
    : { journal: 'Catatan & Paraf', monitor: 'Verifikasi Kegiatan', attendance: 'Kelola Absensi', recap: 'Rekap Bulanan', export: 'Ekspor & Impor' };
  Object.entries(labels).forEach(([key, text]) => {
    const el = panel.querySelector(`[data-quick-label="${key}"]`);
    if (el) el.textContent = text;
  });

  panel.querySelectorAll('[data-coordinator-only]').forEach((el) => {
    el.hidden = !isCoordinator();
  });
  const quickLinks = panel.querySelector('.quick-links');
  if (quickLinks) observeConnectedShapes(quickLinks);

  const loadingBar = panel.querySelector('[data-ref="loading-bar"]');
  const errorBanner = panel.querySelector('[data-dashboard-error]');
  const load = async () => {
    if (loadingBar) loadingBar.hidden = false;
    if (errorBanner) {
      errorBanner.hidden = true;
      errorBanner.textContent = '';
    }
    try {
      const data = await apiRequest('/api/admin/dashboard', { noCache: true, skipDedup: true });
      await panel._applyDashboard(data);
    } catch (err) {
      if (errorBanner) {
        errorBanner.textContent = err.message || 'Gagal memuat data dashboard.';
        errorBanner.hidden = false;
      }
    } finally {
      if (loadingBar) loadingBar.hidden = true;
    }
  };

  await load();
}
