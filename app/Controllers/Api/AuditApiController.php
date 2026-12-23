<?php

namespace App\Controllers\Api;

use App\Libraries\AttendanceRules;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class AuditApiController extends BaseApiController
{
    /**
     * Unified read-only audit feed for administrators (task_logs + attendance_logs).
     */
    public function index(): ResponseInterface
    {
        $type = trim((string) $this->request->getGet('type'));
        if (! in_array($type, ['', 'all', 'task', 'attendance'], true)) {
            return $this->jsonError('Filter jenis audit tidak valid.', 422);
        }
        $type = $type === '' ? 'all' : $type;

        $dateFromRaw = trim((string) $this->request->getGet('date_from'));
        $dateToRaw = trim((string) $this->request->getGet('date_to'));
        $dateFrom = $dateFromRaw !== '' ? AttendanceRules::date($dateFromRaw) : null;
        $dateTo = $dateToRaw !== '' ? AttendanceRules::date($dateToRaw) : null;
        if ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $pageRaw = trim((string) $this->request->getGet('page'));
        if ($pageRaw !== '' && preg_match('/^[1-9]\d{0,8}$/D', $pageRaw) !== 1) {
            return $this->jsonError('Halaman tidak valid.', 422);
        }
        $page = $pageRaw === '' ? 1 : (int) $pageRaw;
        $perPage = 20;

        $db = Database::connect();
        $entries = [];

        if ($type === 'all' || $type === 'task') {
            $builder = $db->table('task_logs l')
                ->select('l.id, l.task_id, l.actor_id, l.action, l.old_status, l.new_status, l.note, l.ip_address, l.created_at, t.title AS task_title, t.user_id AS task_owner_id, u.name AS actor_name, owner.name AS owner_name')
                ->join('tasks t', 't.id = l.task_id', 'left')
                ->join('users u', 'u.id = l.actor_id', 'left')
                ->join('users owner', 'owner.id = t.user_id', 'left')
                ->where('l.task_id IS NOT NULL', null, false);
            \App\Libraries\PklAccess::scope($builder, 't.user_id');
            if ($dateFrom !== null) {
                $builder->where('l.created_at >=', $dateFrom . ' 00:00:00');
            }
            if ($dateTo !== null) {
                $builder->where('l.created_at <=', $dateTo . ' 23:59:59');
            }
            foreach ($builder->orderBy('l.created_at', 'DESC')->orderBy('l.id', 'DESC')->limit(500)->get()->getResultArray() as $row) {
                $entries[] = [
                    'kind'        => 'task',
                    'id'          => (int) $row['id'],
                    'reference'   => 'Tugas #' . (int) $row['task_id'],
                    'subject'     => (string) ($row['task_title'] ?? 'Tugas dihapus'),
                    'actor_name'  => (string) ($row['actor_name'] ?? 'Sistem'),
                    'owner_name'  => (string) ($row['owner_name'] ?? ''),
                    'action'      => (string) $row['action'],
                    'action_label'=> self::taskActionLabel((string) $row['action']),
                    'old_status'  => $row['old_status'],
                    'new_status'  => $row['new_status'],
                    'note'        => $row['note'],
                    'ip_address'  => $row['ip_address'],
                    'created_at'  => $row['created_at'],
                    'created_at_label' => format_id_datetime($row['created_at']),
                ];
            }
        }

        if ($type === 'all' || $type === 'attendance') {
            $builder = $db->table('attendance_logs l')
                ->select('l.id, l.attendance_id, l.actor_id, l.action, l.before_data, l.after_data, l.created_at, u.name AS actor_name, owner.name AS owner_name')
                ->join('attendances a', 'a.id = l.attendance_id', 'left')
                ->join('users u', 'u.id = l.actor_id', 'left')
                ->join('users owner', 'owner.id = a.user_id', 'left')
                ->where('l.attendance_id IS NOT NULL', null, false);
            \App\Libraries\PklAccess::scope($builder, 'a.user_id');
            if ($dateFrom !== null) {
                $builder->where('l.created_at >=', $dateFrom . ' 00:00:00');
            }
            if ($dateTo !== null) {
                $builder->where('l.created_at <=', $dateTo . ' 23:59:59');
            }
            foreach ($builder->orderBy('l.created_at', 'DESC')->orderBy('l.id', 'DESC')->limit(500)->get()->getResultArray() as $row) {
                $after = $row['after_data'] !== null ? json_decode((string) $row['after_data'], true) : null;
                $before = $row['before_data'] !== null ? json_decode((string) $row['before_data'], true) : null;
                $date = is_array($after) ? (string) ($after['attendance_date'] ?? '') : '';
                $entries[] = [
                    'kind'        => 'attendance',
                    'id'          => (int) $row['id'],
                    'reference'   => 'Absensi #' . (int) $row['attendance_id'] . ($date !== '' ? ' (' . $date . ')' : ''),
                    'subject'     => is_array($after) ? ((string) ($after['type'] ?? '') . ' / ' . (string) ($after['status'] ?? '')) : '',
                    'actor_name'  => (string) ($row['actor_name'] ?? 'Sistem'),
                    'owner_name'  => (string) ($row['owner_name'] ?? ''),
                    'action'      => (string) $row['action'],
                    'action_label'=> self::attendanceActionLabel((string) $row['action']),
                    'old_status'  => is_array($before) ? ($before['status'] ?? null) : null,
                    'new_status'  => is_array($after) ? ($after['status'] ?? null) : null,
                    'note'        => is_array($after) ? ($after['admin_note'] ?? null) : null,
                    'ip_address'  => null,
                    'created_at'  => $row['created_at'],
                    'created_at_label' => format_id_datetime($row['created_at']),
                ];
            }
        }

        usort($entries, static function (array $a, array $b): int {
            $cmp = strcmp((string) $b['created_at'], (string) $a['created_at']);
            if ($cmp !== 0) {
                return $cmp;
            }

            return strcmp((string) $b['kind'] . $b['id'], (string) $a['kind'] . $a['id']);
        });

        $total = count($entries);
        $slice = array_slice($entries, ($page - 1) * $perPage, $perPage);

        return $this->jsonOk([
            'entries'  => $slice,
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
