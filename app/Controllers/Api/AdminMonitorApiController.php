<?php

namespace App\Controllers\Api;

use App\Models\TaskLogModel;
use App\Models\TaskModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class AdminMonitorApiController extends BaseApiController
{
    public function exportPreview(): ResponseInterface
    {
        try {
            $filters = \App\Libraries\TaskExport::filters($this->request->getGet());
            $preview = [];
            $total = 0;
            foreach (\App\Libraries\TaskExport::rows($filters) as $row) {
                if ($total < 10) {
                    $preview[] = $row;
                }
                $total++;
            }
            return $this->jsonOk(['headers' => \App\Libraries\TaskExport::HEADERS, 'filters' => $filters,
                'preview' => $preview, 'total' => $total, 'members' => \App\Libraries\TaskExport::members(),
                'server_date' => \App\Libraries\AttendanceRules::now()->format('Y-m-d')]);
        } catch (\InvalidArgumentException $exception) {
            return $this->jsonError($exception->getMessage(), 422);
        }
    }

    public function index(): ResponseInterface
    {
        $filters   = $this->parseFilters();
        $taskModel = new TaskModel();

        $kpi     = $taskModel->getAdminKpi();
        $rows    = $taskModel->getForAdminMonitor($filters);
        $members = (new UserModel())->findActiveMembers();

        $tasks = array_map(fn (array $row): array => $this->serializeTask($row, 'admin'), $rows);

        $advancedCount = 0;
        if ($filters['user_id'] !== null) {
            $advancedCount++;
        }
        if ($filters['date_from'] !== null || $filters['date_to'] !== null) {
            $advancedCount++;
        }
        if ($filters['search'] !== null) {
            $advancedCount++;
        }

        $exportQuery = $this->buildQueryString($filters);

        $selectedMemberName = null;
        if ($filters['user_id'] !== null) {
            foreach ($members as $member) {
                if ((int) $member['id'] === $filters['user_id']) {
                    $selectedMemberName = (string) $member['name'];
                    break;
                }
            }
        }

        return $this->jsonOk([
            'kpi'                => $kpi,
            'tasks'              => $tasks,
            'members'            => array_map(static fn (array $m): array => [
                'id'    => (int) $m['id'],
                'name'  => (string) $m['name'],
                'email' => (string) $m['email'],
            ], $members),
            'filters'            => $filters,
            'selectedMemberName' => $selectedMemberName,
            'advancedCount'      => $advancedCount,
            'exportQuery'        => $exportQuery,
        ]);
    }

    public function history(int $id): ResponseInterface
    {
        $taskModel = new TaskModel();
        $task      = $taskModel->find($id);
        if (! is_array($task) || ! \App\Libraries\PklAccess::canViewStudent((int) $task['user_id'])) {
            return $this->jsonError('Tugas tidak ditemukan.', 404, ['code' => 'NOT_FOUND']);
        }

        $logModel = new TaskLogModel();
        $history = array_map(static function (array $row): array {
            $label = match ($row['action']) {
                'created'  => 'Disetor',
                'updated'  => 'Diperbarui anggota',
                'approved' => 'Disetujui',
                'revised'  => 'Diminta revisi',
                'revision' => 'Diminta revisi',
                default    => (string) $row['action'],
            };
            return [
                'id'               => (int) $row['id'],
                'action'           => (string) $row['action'],
                'action_label'     => $label,
                'actor_name'       => (string) ($row['actor_name'] ?? 'Sistem'),
                'old_status'       => $row['old_status'],
                'new_status'       => $row['new_status'],
                'note'             => $row['note'],
                'created_at'       => (string) $row['created_at'],
                'created_at_label' => format_id_datetime((string) $row['created_at']),
            ];
        }, $logModel->historyForTask($id));

        return $this->jsonOk(['history' => $history]);
    }

    public function verify(int $id): ResponseInterface
    {
        $taskModel = new TaskModel();
        $task      = $taskModel->find($id);

        if (! is_array($task) || ! \App\Libraries\PklAccess::canViewStudent((int) $task['user_id'])) {
            return $this->jsonError('Tugas tidak ditemukan.', 404, ['code' => 'NOT_FOUND']);
        }

        $newStatus = (string) $this->inputValue('status', '');
        $adminNote = trim((string) $this->inputValue('admin_note', ''));

        if (! in_array($newStatus, ['approved', 'revision'], true)) {
            return $this->jsonError('Pilihan status verifikasi tidak valid.', 422);
        }

        if ($newStatus === 'revision' && $adminNote === '') {
            return $this->jsonError('Catatan verifikasi wajib diisi saat meminta revisi.', 422);
        }

        if (mb_strlen($adminNote) > 2000) {
            return $this->jsonError('Catatan verifikasi maksimal 2000 karakter.', 422);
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
                $this->request->getIPAddress(),
                (int) $task['user_id'],
                (string) $task['title']
            );
        }

        if (! $saved || $db->transStatus() === false) {
            $db->transRollback();

            return $this->jsonError('Gagal menyimpan hasil verifikasi. Silakan coba lagi.', 500);
        }

        $db->transCommit();

        $label = $newStatus === 'approved' ? 'disetujui' : 'dikembalikan untuk revisi';

        return $this->jsonOk([
            'message' => "Tugas \"{$task['title']}\" berhasil {$label}.",
        ]);
    }

    public function delete(int $id): ResponseInterface
    {
        $taskModel = new TaskModel();
        $task      = $taskModel->find($id);

        if (! is_array($task) || ! \App\Libraries\PklAccess::canViewStudent((int) $task['user_id'])) {
            return $this->jsonError('Tugas tidak ditemukan.', 404, ['code' => 'NOT_FOUND']);
        }

        $db       = Database::connect();
        $logModel = new TaskLogModel();
        $adminId  = (int) session()->get('user_id');

        $db->transBegin();
        $logModel->record(
            $id,
            $adminId,
            'deleted',
            (string) $task['status'],
            'deleted',
            'Tugas dihapus oleh pembimbing PKL.',
            $this->request->getIPAddress(),
            (int) $task['user_id'],
            (string) $task['title']
        );

        $deleted = $taskModel->deleteByAdmin($id);
        if (! $deleted || $db->transStatus() === false) {
            $db->transRollback();

            return $this->jsonError('Gagal menghapus tugas. Data mungkin sudah tidak tersedia.', 409);
        }

        $db->transCommit();

        if (! empty($task['attachment_path'])) {
            remove_task_attachment((string) $task['attachment_path']);
        }

        return $this->jsonOk([
            'message' => "Tugas \"{$task['title']}\" dan lampirannya berhasil dihapus.",
        ]);
    }

    /**
     * @return array{status: ?string, user_id: ?int, date_from: ?string, date_to: ?string, search: ?string}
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

        $rawSearch = trim((string) $this->request->getGet('search'));
        $search    = $rawSearch !== '' ? mb_substr($rawSearch, 0, 100) : null;

        return [
            'status'    => $status,
            'user_id'   => $userId,
            'date_from' => $dateFrom,
            'date_to'   => $dateTo,
            'search'    => $search,
        ];
    }

    private function buildQueryString(array $filters): string
    {
        $params = array_filter([
            'status'    => $filters['status'] ?? null,
            'user_id'   => $filters['user_id'] ?? null,
            'date_from' => $filters['date_from'] ?? null,
            'date_to'   => $filters['date_to'] ?? null,
            'search'    => $filters['search'] ?? null,
        ], static fn ($val): bool => $val !== null && $val !== '');

        return http_build_query($params);
    }
}
