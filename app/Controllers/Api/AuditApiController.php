<?php

namespace App\Controllers\Api;

use App\Libraries\PklAccess;
use App\Libraries\QueryFilters;
use App\Libraries\VisitRules;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use InvalidArgumentException;

class AuditApiController extends BaseApiController
{
    /**
     * Unified read-only audit feed for students and staff (task_logs + attendance_logs).
     */
    public function index(): ResponseInterface
    {
        try {
            $type = QueryFilters::enum($this->request->getGet('type'), ['all', 'task', 'attendance', 'visit'], 'all', true, 'Filter jenis audit tidak valid.');
            $range = QueryFilters::dateRange($this->request->getGet('date_from'), $this->request->getGet('date_to'), [
                'strict' => true,
                'swapOnReverse' => true,
            ]);
            $dateFrom = $range['date_from'];
            $dateTo = $range['date_to'];
            $page = QueryFilters::page($this->request->getGet('page'), true);
        } catch (InvalidArgumentException $exception) {
            return $this->jsonError($exception->getMessage(), 422);
        }
        $perPage = 20;
        $offset  = ($page - 1) * $perPage;

        $isStaff    = PklAccess::isStaff();
        $actorId    = (int) session()->get('user_id');
        $studentIds = PklAccess::studentIds();
        $db         = Database::connect();
        $hasVisits  = $isStaff && $db->tableExists('pkl_visit_logs') && $db->tableExists('pkl_visits');
        if ($studentIds === [] && ! $hasVisits) {
            return $this->jsonOk([
                'entries'  => [],
                'total'    => 0,
                'page'     => $page,
                'per_page' => $perPage,
                'filters'  => ['type' => $type, 'date_from' => $dateFrom, 'date_to' => $dateTo],
            ]);
        }

        $placeholders = $studentIds !== [] ? implode(',', array_fill(0, count($studentIds), '?')) : '';
        $dateConds    = [];
        $dateParams   = [];
        if ($dateFrom !== null) {
            $dateConds[]  = 'l.created_at >= ?';
            $dateParams[] = $dateFrom . ' 00:00:00';
        }
        if ($dateTo !== null) {
            $dateConds[]  = 'l.created_at <= ?';
            $dateParams[] = $dateTo . ' 23:59:59';
        }
        $dateSql = $dateConds !== [] ? ' AND ' . implode(' AND ', $dateConds) : '';

        $branches = [];
        $params   = [];

        if ($studentIds !== [] && ($type === 'all' || $type === 'task')) {
            $branches[] = "SELECT
                CONVERT('task' USING utf8mb4) COLLATE utf8mb4_unicode_ci AS kind,
                l.id AS id,
                COALESCE(l.task_id, 0) AS ref_id,
                CONVERT(COALESCE(t.title, l.task_title, '') USING utf8mb4) COLLATE utf8mb4_unicode_ci AS subject,
                CONVERT(COALESCE(u.name, 'Sistem') USING utf8mb4) COLLATE utf8mb4_unicode_ci AS actor_name,
                CONVERT(COALESCE(owner.name, '') USING utf8mb4) COLLATE utf8mb4_unicode_ci AS owner_name,
                CONVERT(l.action USING utf8mb4) COLLATE utf8mb4_unicode_ci AS action,
                CONVERT(COALESCE(l.old_status, '') USING utf8mb4) COLLATE utf8mb4_unicode_ci AS old_status,
                CONVERT(COALESCE(l.new_status, '') USING utf8mb4) COLLATE utf8mb4_unicode_ci AS new_status,
                CONVERT(COALESCE(l.note, '') USING utf8mb4) COLLATE utf8mb4_unicode_ci AS note,
                CONVERT(COALESCE(l.ip_address, '') USING utf8mb4) COLLATE utf8mb4_unicode_ci AS ip_address,
                CONVERT(NULL USING utf8mb4) COLLATE utf8mb4_unicode_ci AS before_data,
                CONVERT(NULL USING utf8mb4) COLLATE utf8mb4_unicode_ci AS after_data,
                l.created_at AS created_at
                FROM task_logs l
                LEFT JOIN tasks t ON t.id = l.task_id
                LEFT JOIN users u ON u.id = l.actor_id
                LEFT JOIN users owner ON owner.id = COALESCE(t.user_id, l.task_owner_id)
                WHERE COALESCE(t.user_id, l.task_owner_id) IN ({$placeholders}){$dateSql}";
            array_push($params, ...$studentIds, ...$dateParams);
        }

        if ($studentIds !== [] && ($type === 'all' || $type === 'attendance')) {
            $branches[] = "SELECT
                CONVERT('attendance' USING utf8mb4) COLLATE utf8mb4_unicode_ci AS kind,
                l.id AS id,
                l.attendance_id AS ref_id,
                CONVERT('' USING utf8mb4) COLLATE utf8mb4_unicode_ci AS subject,
                CONVERT(COALESCE(u.name, 'Sistem') USING utf8mb4) COLLATE utf8mb4_unicode_ci AS actor_name,
                CONVERT(COALESCE(owner.name, '') USING utf8mb4) COLLATE utf8mb4_unicode_ci AS owner_name,
                CONVERT(l.action USING utf8mb4) COLLATE utf8mb4_unicode_ci AS action,
                CONVERT('' USING utf8mb4) COLLATE utf8mb4_unicode_ci AS old_status,
                CONVERT('' USING utf8mb4) COLLATE utf8mb4_unicode_ci AS new_status,
                CONVERT('' USING utf8mb4) COLLATE utf8mb4_unicode_ci AS note,
                CONVERT(NULL USING utf8mb4) COLLATE utf8mb4_unicode_ci AS ip_address,
                CONVERT(l.before_data USING utf8mb4) COLLATE utf8mb4_unicode_ci AS before_data,
                CONVERT(l.after_data USING utf8mb4) COLLATE utf8mb4_unicode_ci AS after_data,
                l.created_at AS created_at
                FROM attendance_logs l
                INNER JOIN attendances a ON a.id = l.attendance_id
                LEFT JOIN users u ON u.id = l.actor_id
                LEFT JOIN users owner ON owner.id = a.user_id
                WHERE a.user_id IN ({$placeholders}){$dateSql}";
            array_push($params, ...$studentIds, ...$dateParams);
        }

        if ($hasVisits && ($type === 'all' || $type === 'visit')) {
            $isTeacherVisit = PklAccess::isTeacher();
            $visitOwnerColumn = $isTeacherVisit ? 'v.teacher_id' : 'v.supervisor_id';
            $visitStatusSql = $isTeacherVisit ? '' : " AND v.status != 'draft'";
            $branches[] = "SELECT
                CONVERT('visit' USING utf8mb4) COLLATE utf8mb4_unicode_ci AS kind,
                l.id AS id,
                l.visit_id AS ref_id,
                CONVERT(COALESCE(v.location, '') USING utf8mb4) COLLATE utf8mb4_unicode_ci AS subject,
                CONVERT(COALESCE(u.name, 'Sistem') USING utf8mb4) COLLATE utf8mb4_unicode_ci AS actor_name,
                CONVERT(COALESCE(issuer.name, '') USING utf8mb4) COLLATE utf8mb4_unicode_ci AS owner_name,
                CONVERT(l.action USING utf8mb4) COLLATE utf8mb4_unicode_ci AS action,
                CONVERT('' USING utf8mb4) COLLATE utf8mb4_unicode_ci AS old_status,
                CONVERT('' USING utf8mb4) COLLATE utf8mb4_unicode_ci AS new_status,
                CONVERT(COALESCE(l.note, '') USING utf8mb4) COLLATE utf8mb4_unicode_ci AS note,
                CONVERT(NULL USING utf8mb4) COLLATE utf8mb4_unicode_ci AS ip_address,
                CONVERT(l.before_data USING utf8mb4) COLLATE utf8mb4_unicode_ci AS before_data,
                CONVERT(l.after_data USING utf8mb4) COLLATE utf8mb4_unicode_ci AS after_data,
                l.created_at AS created_at
                FROM pkl_visit_logs l
                INNER JOIN pkl_visits v ON v.id = l.visit_id
                LEFT JOIN users u ON u.id = l.actor_id
                LEFT JOIN users issuer ON issuer.id = v.teacher_id
                WHERE {$visitOwnerColumn} = ?{$visitStatusSql}{$dateSql}";
            array_push($params, $actorId, ...$dateParams);
        }

        if ($branches === []) {
            return $this->jsonOk([
                'entries'  => [],
                'total'    => 0,
                'page'     => $page,
                'per_page' => $perPage,
                'filters'  => ['type' => $type, 'date_from' => $dateFrom, 'date_to' => $dateTo],
            ]);
        }

        $unionSql = implode(' UNION ALL ', $branches);
        $countRow = $db->query("SELECT COUNT(*) AS total FROM ({$unionSql}) audit_count", $params)->getRowArray();
        $total    = (int) ($countRow['total'] ?? 0);

        $rows = $total > 0
            ? $db->query(
                "SELECT * FROM ({$unionSql}) audit_rows ORDER BY created_at DESC, kind DESC, id DESC LIMIT ? OFFSET ?",
                [...$params, $perPage, $offset]
            )->getResultArray()
            : [];

        $entries = [];
        foreach ($rows as $row) {
            if ($row['kind'] === 'task') {
                $taskId    = (int) $row['ref_id'];
                $taskTitle = trim((string) $row['subject']);
                $entries[] = [
                    'kind'             => 'task',
                    'id'               => (int) $row['id'],
                    'reference'        => $taskId > 0 ? 'Tugas #' . $taskId : 'Tugas (dihapus)',
                    'subject'          => $taskTitle !== '' ? $taskTitle : 'Tugas dihapus',
                    'actor_name'       => (string) $row['actor_name'],
                    'owner_name'       => (string) $row['owner_name'],
                    'action'           => (string) $row['action'],
                    'action_label'     => self::taskActionLabel((string) $row['action']),
                    'old_status'       => $row['old_status'] !== '' ? (string) $row['old_status'] : null,
                    'new_status'       => $row['new_status'] !== '' ? (string) $row['new_status'] : null,
                    'note'             => $row['note'] !== '' ? (string) $row['note'] : null,
                    'ip_address'       => $row['ip_address'] !== '' ? (string) $row['ip_address'] : null,
                    'created_at'       => $row['created_at'],
                    'created_at_label' => format_id_datetime($row['created_at']),
                ];
            } elseif ($row['kind'] === 'visit') {
                $after  = $row['after_data'] !== null ? json_decode((string) $row['after_data'], true) : null;
                $before = $row['before_data'] !== null ? json_decode((string) $row['before_data'], true) : null;
                $date   = is_array($after) ? (string) ($after['visit_date'] ?? '') : '';
                $location = trim((string) $row['subject']);
                $entries[] = [
                    'kind'             => 'visit',
                    'id'               => (int) $row['id'],
                    'reference'        => 'Kunjungan #' . (int) $row['ref_id'] . ($date !== '' ? ' (' . $date . ')' : ''),
                    'subject'          => $location !== '' ? $location : 'Kunjungan PKL',
                    'actor_name'       => (string) $row['actor_name'],
                    'owner_name'       => (string) $row['owner_name'],
                    'action'           => (string) $row['action'],
                    'action_label'     => VisitRules::actionLabel((string) $row['action']),
                    'old_status'       => is_array($before) ? ($before['status'] ?? null) : null,
                    'new_status'       => is_array($after) ? ($after['status'] ?? null) : null,
                    'note'             => $row['note'] !== '' ? (string) $row['note'] : null,
                    'ip_address'       => null,
                    'created_at'       => $row['created_at'],
                    'created_at_label' => format_id_datetime($row['created_at']),
                ];
            } else {
                $after  = $row['after_data'] !== null ? json_decode((string) $row['after_data'], true) : null;
                $before = $row['before_data'] !== null ? json_decode((string) $row['before_data'], true) : null;
                $date   = is_array($after) ? (string) ($after['attendance_date'] ?? '') : '';
                $afterType   = is_array($after) ? (string) ($after['type'] ?? '') : '';
                $afterStatus = is_array($after) ? (string) ($after['status'] ?? '') : '';
                $typeLabel   = match ($afterType) {
                    'present' => 'Hadir',
                    'leave'   => 'Izin',
                    default   => $afterType,
                };
                $statusLabel = match ($afterStatus) {
                    'pending'  => 'Menunggu',
                    'approved' => 'Disetujui',
                    'rejected' => 'Ditolak',
                    default    => $afterStatus,
                };
                $subject = $typeLabel !== '' && $statusLabel !== ''
                    ? $typeLabel . ' / ' . $statusLabel
                    : trim($typeLabel . $statusLabel);
                $entries[] = [
                    'kind'             => 'attendance',
                    'id'               => (int) $row['id'],
                    'reference'        => 'Absensi #' . (int) $row['ref_id'] . ($date !== '' ? ' (' . $date . ')' : ''),
                    'subject'          => $subject,
                    'actor_name'       => (string) $row['actor_name'],
                    'owner_name'       => (string) $row['owner_name'],
                    'action'           => (string) $row['action'],
                    'action_label'     => self::attendanceActionLabel((string) $row['action']),
                    'old_status'       => is_array($before) ? ($before['status'] ?? null) : null,
                    'new_status'       => is_array($after) ? ($after['status'] ?? null) : null,
                    'note'             => is_array($after) ? ($after['admin_note'] ?? null) : null,
                    'ip_address'       => null,
                    'created_at'       => $row['created_at'],
                    'created_at_label' => format_id_datetime($row['created_at']),
                ];
            }
        }

        return $this->jsonOk([
            'entries'  => $entries,
            'total'    => $total,
            'page'     => $page,
            'per_page' => $perPage,
            'filters'  => ['type' => $type, 'date_from' => $dateFrom, 'date_to' => $dateTo],
        ]);
    }

    private static function taskActionLabel(string $action): string
    {
        return match ($action) {
            'created'  => 'Disetor',
            'updated'  => 'Diperbarui',
            'approved' => 'Disetujui',
            'revision' => 'Diminta revisi',
            'deleted'  => 'Dihapus',
            default    => $action,
        };
    }

    private static function attendanceActionLabel(string $action): string
    {
        return match ($action) {
            'created' => 'Dicatat',
            'signed'  => 'Ditandatangani',
            'updated' => 'Dikoreksi',
            default   => $action,
        };
    }
}
