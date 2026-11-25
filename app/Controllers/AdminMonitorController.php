<?php

namespace App\Controllers;

use App\Models\TaskLogModel;
use App\Models\TaskModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class AdminMonitorController extends BaseController
{
    public function index(): string
    {
        $filters   = $this->parseFilters();
        $taskModel = new TaskModel();

        $kpi     = $taskModel->getAdminKpi();
        $tasks   = $taskModel->getForAdminMonitor($filters);
        $members = (new UserModel())->findActiveMembers();

        $advancedCount = 0;
        if ($filters['user_id'] !== null) {
            $advancedCount++;
        }
        if ($filters['date_from'] !== null || $filters['date_to'] !== null) {
            $advancedCount++;
        }

        $exportQuery = $this->buildQueryString($filters);

        return view('admin/monitor', [
            'pageTitle'     => 'Monitoring Tugas',
            'activeNav'     => 'monitor',
            'kpi'           => $kpi,
            'tasks'         => $tasks,
            'members'       => $members,
            'filters'       => $filters,
            'advancedCount' => $advancedCount,
            'exportQuery'   => $exportQuery,
            'currentQuery'  => $exportQuery,
        ]);
    }

    public function verify(int $id): RedirectResponse
    {
        $taskModel = new TaskModel();
        $task      = $taskModel->find($id);

        if (! is_array($task)) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $newStatus = (string) $this->request->getPost('status');
        $adminNote = trim((string) $this->request->getPost('admin_note'));

        if (! in_array($newStatus, ['approved', 'revision'], true)) {
            return $this->redirectBackWithFilters('/admin/monitor')
                ->with('error', 'Pilihan status verifikasi tidak valid.');
        }

        if ($newStatus === 'revision' && $adminNote === '') {
            return $this->redirectBackWithFilters('/admin/monitor')
                ->with('error', 'Catatan verifikasi wajib diisi saat meminta revisi.');
        }

        if (mb_strlen($adminNote) > 2000) {
            return $this->redirectBackWithFilters('/admin/monitor')
                ->with('error', 'Catatan verifikasi maksimal 2000 karakter.');
        }

        $adminId   = (int) session()->get('user_id');
        $oldStatus = (string) $task['status'];
        $noteValue = $adminNote !== '' ? $adminNote : null;

        $db       = Database::connect();
        $logModel = new TaskLogModel();

        $db->transBegin();

        $saved = $taskModel->verifyByAdmin($id, $adminId, $newStatus, $noteValue);
        if ($saved) {
            $logModel->record(
                $id,
                $adminId,
                $newStatus,
                $oldStatus,
                $newStatus,
                $noteValue,
                $this->request->getIPAddress()
            );
        }

        if (! $saved || $db->transStatus() === false) {
            $db->transRollback();

            return $this->redirectBackWithFilters('/admin/monitor')
                ->with('error', 'Gagal menyimpan hasil verifikasi. Silakan coba lagi.');
        }

        $db->transCommit();

        $label = $newStatus === 'approved' ? 'disetujui' : 'dikembalikan untuk revisi';

        return $this->redirectBackWithFilters('/admin/monitor')
            ->with('success', "Tugas \"{$task['title']}\" berhasil {$label}.");
    }

    public function delete(int $id): RedirectResponse
    {
        $taskModel = new TaskModel();
        $task      = $taskModel->find($id);

        if (! is_array($task)) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        if (! $taskModel->deleteByAdmin($id)) {
            return $this->redirectBackWithFilters('/admin/monitor')
                ->with('error', 'Gagal menghapus tugas. Data mungkin sudah tidak tersedia.');
        }

        if (! empty($task['attachment_path'])) {
            remove_task_attachment((string) $task['attachment_path']);
        }

        return $this->redirectBackWithFilters('/admin/monitor')
            ->with('success', "Tugas \"{$task['title']}\" dan lampirannya berhasil dihapus.");
    }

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

    private function buildQueryString(array $filters): string
    {
        $params = array_filter([
            'status'    => $filters['status'] ?? null,
            'user_id'   => $filters['user_id'] ?? null,
            'date_from' => $filters['date_from'] ?? null,
            'date_to'   => $filters['date_to'] ?? null,
        ], static fn ($val): bool => $val !== null && $val !== '');

        return http_build_query($params);
    }

    private function redirectBackWithFilters(string $basePath): RedirectResponse
    {
        $rawQuery = (string) $this->request->getPost('return_query');
        parse_str($rawQuery, $parsed);

        $safeParams = [];
        if (isset($parsed['status']) && in_array($parsed['status'], ['pending', 'approved', 'revision'], true)) {
            $safeParams['status'] = $parsed['status'];
        }
        if (isset($parsed['user_id']) && is_string($parsed['user_id']) && ctype_digit($parsed['user_id']) && (int) $parsed['user_id'] > 0) {
            $safeParams['user_id'] = (int) $parsed['user_id'];
        }
        if (isset($parsed['date_from']) && is_string($parsed['date_from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $parsed['date_from']) === 1) {
            $safeParams['date_from'] = $parsed['date_from'];
        }
        if (isset($parsed['date_to']) && is_string($parsed['date_to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $parsed['date_to']) === 1) {
            $safeParams['date_to'] = $parsed['date_to'];
        }

        $qs = http_build_query($safeParams);

        return redirect()->to($qs !== '' ? $basePath . '?' . $qs : $basePath);
    }
}
