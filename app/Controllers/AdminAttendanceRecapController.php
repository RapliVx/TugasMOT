<?php

namespace App\Controllers;

use App\Libraries\AttendanceRecap;
use App\Libraries\AttendanceRules;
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
            $month = trim((string) $this->request->getGet('month'));
            if ($month === '') {
                $month = $now->format('Y-m');
            }
            $userIdRaw = trim((string) $this->request->getGet('user_id'));
            $userId = null;
            if ($userIdRaw !== '') {
                if (preg_match('/^[1-9]\d{0,8}$/D', $userIdRaw) !== 1) {
                    throw new InvalidArgumentException('Nomor anggota tidak valid.');
                }
                $userId = (int) $userIdRaw;
            }
            $recap = AttendanceRecap::build($month, (new SettingModel())->skipOffDaysEnabled(), $userId, $now);
        } catch (InvalidArgumentException $exception) {
            return $this->response->setStatusCode(422)->setBody($exception->getMessage());
        }

        $html = $this->renderRecap($recap);

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Content-Type', 'text/html; charset=UTF-8')
            ->setHeader('Cache-Control', 'private, no-store, max-age=0')
            ->setBody($html);
    }

    /**
     * Minimal print-friendly HTML document (no inline script; CSP-safe for print preview).
     */
    private function renderRecap(array $recap): string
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

        $headerCells = '';
        foreach ($recap['day_rows'] as $day) {
            $title = $day['date'] . ($day['is_holiday'] ? ' - ' . $day['holiday_name'] : ($day['is_weekend'] ? ' - Akhir pekan' : ''));
            $class = trim(($day['is_weekend'] ? 'weekend ' : '') . ($day['is_holiday'] ? 'holiday' : ''));
            $headerCells .= '<th scope="col" title="' . $e($title) . '" class="' . $e($class) . '">' . $day['day'] . '</th>';
        }

        $bodyRows = '';
        foreach ($recap['members'] as $member) {
            $cells = '';
            foreach ($recap['days'] as $date) {
                $cell = $member['cells'][$date];
                $label = $statusLabels[$cell['code']] ?? '?';
                $cells .= '<td class="cell-' . $e($cell['code']) . '" title="' . $e($cell['label']) . '">' . $e($label) . '</td>';
            }
            $counts = $member['counts'];
            $bodyRows .= '<tr>'
                . '<th scope="row" class="member">' . $e($member['name']) . '<span>' . $e($member['username']) . ($member['is_active'] ? '' : ' (nonaktif)') . '</span></th>'
                . $cells
                . '<td class="sum">' . (int) $counts['hadir'] . '</td>'
                . '<td class="sum">' . (int) $counts['izin'] . '</td>'
                . '<td class="sum">' . (int) $counts['pending'] . '</td>'
                . '<td class="sum">' . (int) $counts['alpha'] . '</td>'
                . '</tr>';
        }

        $generated = date('d/m/Y H:i') . ' WIB';

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Rekap Absensi {$e($recap['label'])} | TugasMOT</title>
<link rel="stylesheet" href="/assets/css/print.css">
</head>
<body>
  <div class="toolbar"><button type="button" id="print-button">Cetak / Simpan PDF</button></div>
  <h1>Rekap Absensi Bulanan - {$e($recap['label'])}</h1>
  <p class="meta">Dibuat {$e($generated)} | TugasMOT</p>
  <table>
    <thead>
      <tr>
        <th class="member" scope="col">Anggota</th>
        {$headerCells}
        <th scope="col">H</th>
        <th scope="col">I</th>
        <th scope="col">P</th>
        <th scope="col">A</th>
      </tr>
    </thead>
    <tbody>
      {$bodyRows}
    </tbody>
  </table>
  <p class="legend">
    <strong>H</strong> Hadir Terkonfirmasi &nbsp;
    <strong>P</strong> Menunggu konfirmasi &nbsp;
    <strong>I</strong> Izin disetujui &nbsp;
    <strong>IP</strong> Izin menunggu &nbsp;
    <strong>A</strong> Belum absen / izin ditolak &nbsp;
    <strong>-</strong> Akhir pekan atau hari libur &nbsp;
    <strong>·</strong> Belum berlangsung atau anggota nonaktif
  </p>
  <script src="/assets/js/print.js"></script>
</body>
</html>
HTML;
    }
}
