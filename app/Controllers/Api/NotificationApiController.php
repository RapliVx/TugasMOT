<?php

namespace App\Controllers\Api;

use App\Libraries\AttendanceRules;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class NotificationApiController extends BaseApiController
{
    /**
     * Lightweight role-aware notification feed for the topbar badge and dropdown.
     */
    public function index(): ResponseInterface
    {
        $userId = (int) session()->get('user_id');
        $role   = (string) session()->get('role');
        $db     = Database::connect();
        $items  = [];

        if (\App\Libraries\PklAccess::isStaff()) {
            $pendingTasks = \App\Libraries\PklAccess::scope($db->table('tasks t'), 't.user_id')
                ->select('t.id, t.title, t.user_id, u.name AS member_name, t.updated_at')
                ->join('users u', 'u.id = t.user_id')
                ->where('t.status', 'pending')
                ->orderBy('t.updated_at', 'DESC')
                ->limit(10)
                ->get()->getResultArray();
            foreach ($pendingTasks as $row) {
                $items[] = [
                    'id'       => 'task-' . $row['id'],
                    'kind'     => 'task_pending',
                    'icon'     => 'schedule',
                    'title'    => 'Tugas menunggu verifikasi',
                    'body'     => $row['member_name'] . ': ' . $row['title'],
                    'time'     => $row['updated_at'],
                    'time_label' => format_id_datetime($row['updated_at']),
                    'href'     => '/admin/monitor?status=pending',
                ];
            }

            $pendingAttendance = \App\Libraries\PklAccess::scope($db->table('attendances a'), 'a.user_id')
                ->select('a.id, a.attendance_date, a.type, a.status, a.updated_at, u.name AS member_name')
                ->join('users u', 'u.id = a.user_id')
                ->where('a.status', 'pending')
                ->whereIn('u.role', ['student', 'user'])
                ->where('u.is_active', 1)
                ->orderBy('a.updated_at', 'DESC')
                ->limit(10)
                ->get()->getResultArray();
            foreach ($pendingAttendance as $row) {
                $items[] = [
                    'id'       => 'attendance-' . $row['id'],
                    'kind'     => 'attendance_pending',
                    'icon'     => 'event_available',
                    'title'    => $row['type'] === 'leave' ? 'Izin menunggu persetujuan' : 'Kehadiran menunggu konfirmasi',
                    'body'     => $row['member_name'] . ' - ' . $row['attendance_date'],
                    'time'     => $row['updated_at'],
                    'time_label' => format_id_datetime($row['updated_at']),
                    'href'     => '/admin/attendance?status=pending',
                ];
            }
        } else {
            $tasks = $db->table('tasks')
                ->select('id, title, status, admin_note, verified_at, updated_at')
                ->where('user_id', $userId)
                ->whereIn('status', ['approved', 'revision'])
                ->orderBy('updated_at', 'DESC')
                ->limit(10)
                ->get()->getResultArray();
            foreach ($tasks as $row) {
                $revision = $row['status'] === 'revision';
                $items[] = [
                    'id'       => 'task-' . $row['id'],
                    'kind'     => $revision ? 'task_revision' : 'task_approved',
                    'icon'     => $revision ? 'edit_note' : 'check_circle',
                    'title'    => $revision ? 'Tugas perlu revisi' : 'Tugas disetujui',
                    'body'     => $row['title'] . ($revision && $row['admin_note'] ? ' - ' . $row['admin_note'] : ''),
                    'time'     => $row['verified_at'] ?? $row['updated_at'],
                    'time_label' => format_id_datetime($row['verified_at'] ?? $row['updated_at']),
                    'href'     => $revision ? '/tasks?status=revision' : '/tasks?status=approved',
                ];
            }
        }

        usort($items, static fn (array $a, array $b): int => strcmp((string) $b['time'], (string) $a['time']));
        $items = array_slice($items, 0, 12);

        $lastSeen = $this->lastSeen($userId);
        $unread = 0;
        foreach ($items as &$item) {
            $item['unread'] = $item['time'] !== null && strcmp((string) $item['time'], $lastSeen) > 0;
            if ($item['unread']) {
                $unread++;
            }
        }
        unset($item);

        return $this->jsonOk([
            'unread'  => $unread,
            'items'   => $items,
            'checked_at' => AttendanceRules::now()->format('Y-m-d H:i:s'),
        ]);
    }

    public function markRead(): ResponseInterface
    {
        $userId = (int) session()->get('user_id');
        $key = 'notification_last_seen_' . $userId;
        $now = AttendanceRules::now()->format('Y-m-d H:i:s');
        session()->set($key, $now);

        return $this->jsonOk(['message' => 'Notifikasi ditandai sudah dibaca.', 'last_seen' => $now]);
    }

    private function lastSeen(int $userId): string
    {
        $stored = session()->get('notification_last_seen_' . $userId);
        if (is_string($stored) && $stored !== '') {
            return $stored;
        }

        $row = Database::connect()->table('users')->select('last_login_at')->where('id', $userId)->get()->getRowArray();
        $lastLogin = is_array($row) && ! empty($row['last_login_at']) ? (string) $row['last_login_at'] : '';

        return $lastLogin !== '' ? $lastLogin : '1970-01-01 00:00:00';
    }
}
