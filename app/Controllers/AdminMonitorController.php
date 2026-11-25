<?php

namespace App\Controllers;

use App\Models\TaskModel;
use CodeIgniter\HTTP\ResponseInterface;

class AdminMonitorController extends BaseController
{
    public function export(): ResponseInterface
    {
        $filters = $this->parseFilters();
        $tasks   = (new TaskModel())->getForAdminMonitor($filters);

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return $this->response->setStatusCode(500, 'Gagal membuat berkas ekspor.');
        }

        // Write UTF-8 BOM so Excel/LibreOffice opens Indonesian characters cleanly.
        fwrite($handle, "\xEF\xBB\xBF");

        fputcsv($handle, [
            'ID Tugas',
            'Nama Anggota',
            'Email Anggota',
            'Judul Tugas',
            'Deskripsi',
            'Status',
            'Waktu Selesai',
            'Nama Lampiran',
            'Catatan Pengurus',
            'Diverifikasi Oleh',
            'Waktu Verifikasi',
        ]);

        $statusLabels = [
            'pending'  => 'Pending',
            'approved' => 'Disetujui',
            'revision' => 'Revisi',
        ];

        foreach ($tasks as $row) {
            fputcsv($handle, [
                (string) $row['id'],
                $this->sanitizeCsvCell((string) ($row['member_name'] ?? '')),
                $this->sanitizeCsvCell((string) ($row['member_email'] ?? '')),
                $this->sanitizeCsvCell((string) ($row['title'] ?? '')),
                $this->sanitizeCsvCell((string) ($row['description'] ?? '')),
                $this->sanitizeCsvCell($statusLabels[$row['status'] ?? ''] ?? (string) ($row['status'] ?? '')),
                $this->sanitizeCsvCell((string) ($row['completed_at'] ?? '')),
                $this->sanitizeCsvCell((string) ($row['attachment_name'] ?? '')),
                $this->sanitizeCsvCell((string) ($row['admin_note'] ?? '')),
                $this->sanitizeCsvCell((string) ($row['verifier_name'] ?? '')),
                $this->sanitizeCsvCell((string) ($row['verified_at'] ?? '')),
            ]);
        }

        rewind($handle);
        $csvContent = stream_get_contents($handle);
        fclose($handle);

        $fileName = 'laporan-tugasmot-' . date('Ymd-His') . '.csv';

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $fileName . '"')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Cache-Control', 'private, no-store, max-age=0')
            ->setBody($csvContent !== false ? $csvContent : '');
    }

    private function sanitizeCsvCell(string $value): string
    {
        if ($value !== '' && preg_match('/^[=+\-@\t\r]/', $value) === 1) {
            return "'" . $value;
        }

        return $value;
    }

    /**
     * @return array{status: ?string, user_id: ?int, date_from: ?string, date_to: ?string}
     */
    private function parseFilters(): array
    {
        $rawStatus = (string) $this->request->getGet('status');
        $status    = in_array($rawStatus, ['pending', 'approved', 'revision'], true) ? $rawStatus : null;

        $rawUserId = (string) $this->request->getGet('user_id');
        $userId    = ctype_digit($rawUserId) && (int) $rawUserId > 0 ? (int) $rawUserId : null;

        $rawFrom  = trim((string) $this->request->getGet('date_from'));
        $dateFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawFrom) === 1 ? $rawFrom : null;

        $rawTo  = trim((string) $this->request->getGet('date_to'));
        $dateTo = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawTo) === 1 ? $rawTo : null;

        if ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        return [
            'status'    => $status,
            'user_id'   => $userId,
            'date_from' => $dateFrom,
            'date_to'   => $dateTo,
        ];
    }
}
