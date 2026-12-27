<?php

namespace App\Controllers;

use App\Libraries\AttendanceRecap;
use App\Libraries\AttendanceRules;
use App\Libraries\PklAccess;
use App\Libraries\QueryFilters;
use App\Models\SettingModel;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;

class AdminAttendanceRecapController extends BaseController
{
    /**
     * Printable HTML recap (browser print dialog / Save as PDF).
     */
    public function html(): ResponseInterface
    {
        try {
            $now = AttendanceRules::now();
            $month = QueryFilters::month($this->request->getGet('month'), $now->format('Y-m'), true);
            $userId = QueryFilters::positiveInt($this->request->getGet('user_id'), true, 'Nomor siswa tidak valid.');
            $settings = new SettingModel();
            $recap = AttendanceRecap::build($month, $settings->skipOffDaysEnabled(), $userId, $now);
            $branding = [
                'name'        => trim($settings->getValue('brand_name', '')) ?: 'TugasMOT',
                'institution' => trim($settings->getValue('brand_institution', '')),
            ];
        } catch (InvalidArgumentException $exception) {
            return $this->response->setStatusCode(422)->setBody($exception->getMessage());
        }

        $html = $this->renderRecap($recap, $branding);

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Content-Type', 'text/html; charset=UTF-8')
            ->setHeader('Cache-Control', 'private, no-store, max-age=0')
            ->setBody($html);
    }

    /**
     * Formal print-friendly HTML document (no inline script; CSP-safe for print preview).
     */
    private function renderRecap(array $recap, array $branding): string
    {
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $statusLabels = [
            'hadir'        => 'H',
            'pending'      => 'P',
            'izin'         => 'I',
            'izin_pending' => 'IP',
            'alpha'        => 'A',
            'libur'        => '-',
            'kosong'       => '·',
        ];
        $weekdays = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min'];
        $summary = $recap['summary'];
        $fmtRate = static fn (float $val): string => number_format($val, 1, ',', '.') . '%';

        $headerCells = '';
        foreach ($recap['day_rows'] as $day) {
            $weekdayLabel = $weekdays[(int) $day['weekday']] ?? '';
            $title = $day['date'] . ($day['is_holiday'] ? ' - ' . $day['holiday_name'] : ($day['is_weekend'] ? ' - Akhir pekan' : ''));
            $class = trim(($day['is_weekend'] ? 'weekend ' : '') . ($day['is_holiday'] ? 'holiday' : ''));
            $headerCells .= '<th scope="col" title="' . $e($title) . '" class="day-head ' . $e($class) . '">'
                . '<span class="weekday">' . $e($weekdayLabel) . '</span>'
                . '<span class="day-num">' . (int) $day['day'] . '</span>'
                . '</th>';
        }

        $bodyRows = '';
        foreach ($recap['members'] as $member) {
            $cells = '';
            foreach ($recap['days'] as $date) {
                $cell = $member['cells'][$date];
                $label = $statusLabels[$cell['code']] ?? '?';
                $signedClass = ! empty($cell['signed']) ? ' is-signed' : '';
                $sigDot = ! empty($cell['signed']) ? '<span class="sig-dot" aria-label="Terparaf"></span>' : '';
                $titleText = $cell['label'] . (! empty($cell['signed']) ? ' (Terparaf: ' . ($cell['signer_name'] ?? '-') . ')' : '');
                $cells .= '<td class="cell-' . $e($cell['code']) . $signedClass . '" title="' . $e($titleText) . '">' . $e($label) . $sigDot . '</td>';
            }
            $counts = $member['counts'];
            $pendingTotal = (int) ($counts['pending_total'] ?? ((int) $counts['pending'] + (int) $counts['izin_pending']));
            $bodyRows .= '<tr>'
                . '<th scope="row" class="member">' . $e($member['name']) . '<span>@' . $e($member['username']) . ($member['is_active'] ? '' : ' (nonaktif)') . '</span></th>'
                . $cells
                . '<td class="sum">' . (int) $counts['hadir'] . '</td>'
                . '<td class="sum">' . (int) $counts['izin'] . '</td>'
                . '<td class="sum">' . $pendingTotal . '</td>'
                . '<td class="sum">' . (int) $counts['alpha'] . '</td>'
                . '<td class="sum">' . (int) ($counts['signed'] ?? 0) . '</td>'
                . '<td class="sum sum-rate">' . $e($fmtRate((float) ($counts['attendance_rate'] ?? 0))) . '</td>'
                . '</tr>';
        }

        $footerHtml = '';
        if (count($recap['members']) > 0) {
            $daySpan = count($recap['days']);
            $footerHtml = '<tfoot><tr>'
                . '<th scope="row" class="member">Total / Rata-rata</th>'
                . '<td colspan="' . $daySpan . '" class="foot-note">Hari kerja efektif sampai saat ini: ' . (int) $summary['working_days_elapsed'] . ' dari ' . (int) $summary['working_days_total'] . ' hari</td>'
                . '<td class="sum">' . (int) $summary['hadir'] . '</td>'
                . '<td class="sum">' . (int) $summary['izin'] . '</td>'
                . '<td class="sum">' . (int) $summary['pending'] . '</td>'
                . '<td class="sum">' . (int) $summary['alpha'] . '</td>'
                . '<td class="sum">' . (int) $summary['signed'] . '</td>'
                . '<td class="sum sum-rate">' . $e($fmtRate((float) $summary['attendance_rate'])) . '</td>'
                . '</tr></tfoot>';
        }

        $now = AttendanceRules::now();
        $generated = $now->format('d/m/Y H:i') . ' WIB';
        $monthNames = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];
        $signDate = $now->format('j') . ' ' . ($monthNames[(int) $now->format('n')] ?? $now->format('m')) . ' ' . $now->format('Y');
        $actorName = trim((string) session()->get('user_name')) ?: 'Pembimbing';
        $actorRole = PklAccess::label((string) session()->get('role'));
        $institutionHtml = $branding['institution'] !== ''
            ? '<p class="print-institution">' . $e($branding['institution']) . '</p>'
            : '';
        $studentCount = (int) $summary['student_count'];
        $workingElapsed = (int) $summary['working_days_elapsed'];
        $workingTotal = (int) $summary['working_days_total'];

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Rekap Absensi {$e($recap['label'])} | {$e($branding['name'])}</title>
<link rel="stylesheet" href="/assets/css/print.css">
</head>
<body>
  <div class="toolbar"><button type="button" id="print-button">Cetak / Simpan PDF</button></div>
  <header class="print-header">
    {$institutionHtml}
    <h1>Rekap Absensi Bulanan - {$e($recap['label'])}</h1>
    <div class="meta-grid">
      <span><strong>Periode:</strong> {$e($recap['label'])}</span>
      <span><strong>Siswa:</strong> {$studentCount}</span>
      <span><strong>Hari kerja efektif:</strong> {$workingElapsed}/{$workingTotal} hari</span>
      <span><strong>Rata-rata hadir:</strong> {$e($fmtRate((float) $summary['attendance_rate']))}</span>
      <span><strong>Dicetak oleh:</strong> {$e($actorName)} ({$e($actorRole)})</span>
      <span><strong>Waktu cetak:</strong> {$e($generated)}</span>
    </div>
  </header>
  <table>
    <thead>
      <tr>
        <th class="member" scope="col">Siswa</th>
        {$headerCells}
        <th scope="col" title="Hadir Terkonfirmasi">H</th>
        <th scope="col" title="Izin Disetujui">I</th>
        <th scope="col" title="Menunggu (Hadir + Izin)">P</th>
        <th scope="col" title="Belum Absen / Ditolak">A</th>
        <th scope="col" title="Jumlah Terparaf">Paraf</th>
        <th scope="col" class="sum-rate" title="Persentase Kehadiran">%</th>
      </tr>
    </thead>
    <tbody>
      {$bodyRows}
    </tbody>
    {$footerHtml}
  </table>
  <p class="legend">
    <strong>H</strong> Hadir terkonfirmasi &nbsp;
    <strong>P</strong> Menunggu konfirmasi (kolom P menjumlahkan P + IP) &nbsp;
    <strong>I</strong> Izin disetujui &nbsp;
    <strong>IP</strong> Izin menunggu &nbsp;
    <strong>A</strong> Belum absen / izin ditolak &nbsp;
    <strong>-</strong> Akhir pekan atau hari libur &nbsp;
    <strong>·</strong> Belum berlangsung atau siswa nonaktif &nbsp;
    <span class="legend-dot"><span class="sig-dot"></span> Terparaf aktif</span>
  </p>
  <section class="print-signature">
    <div class="sig-box">
      <p>{$e($signDate)}</p>
      <p>Mengetahui, {$e($actorRole)}</p>
      <div class="sig-space"></div>
      <p class="sig-name">{$e($actorName)}</p>
    </div>
  </section>
  <script src="/assets/js/print.js"></script>
</body>
</html>
HTML;
    }
}
