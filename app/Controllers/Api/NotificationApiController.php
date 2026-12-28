<?php

namespace App\Controllers\Api;

use App\Libraries\AttendanceRules;
use App\Libraries\PklAccess;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class NotificationApiController extends BaseApiController
{
    /**
     * Lightweight role-aware notification feed for the topbar badge and dropdown.
     */
    public function index(): ResponseInterface
    {
        $userId       = (int) session()->get('user_id');
        $isSupervisor = PklAccess::isSupervisor();
        $db           = Database::connect();
        $items        = [];

        if (PklAccess::isStaff()) {
            $pendingTasks = PklAccess::scope($db->table('tasks t'), 't.user_id')
                ->select('t.id, t.title, t.user_id, t.completed_at, u.name AS member_name, t.updated_at')
                ->join('users u', 'u.id = t.user_id')
                ->where('t.status', 'pending')
                ->orderBy('t.updated_at', 'DESC')
                ->limit(10)
                ->get()->getResultArray();
            foreach ($pendingTasks as $row) {
                $taskDate = substr((string) ($row['completed_at'] ?? ''), 0, 10);
                $items[] = [
                    'id'         => 'task-' . $row['id'],
                    'kind'       => 'task_pending',
                    'icon'       => $isSupervisor ? 'schedule' : 'menu_book',
                    'title'      => $isSupervisor ? 'Kegiatan menunggu verifikasi' : 'Kegiatan siswa baru dicatat',
                    'body'       => $row['member_name'] . ': ' . $row['title'],
                    'time'       => $row['updated_at'],
                    'time_label' => format_id_datetime($row['updated_at']),
                    'href'       => $isSupervisor
                        ? '/admin/monitor?status=pending'
                        : '/journal?' . http_build_query(['date' => $taskDate, 'user_id' => (int) $row['user_id']]),
                ];
            }

            $pendingAttendance = PklAccess::scope($db->table('attendances a'), 'a.user_id')
                ->select('a.id, a.user_id, a.attendance_date, a.type, a.status, a.updated_at, u.name AS member_name')
                ->join('users u', 'u.id = a.user_id')
                ->where('a.status', 'pending')
                ->where('u.role', 'student')
                ->where('u.is_active', 1)
                ->orderBy('a.updated_at', 'DESC')
                ->limit(10)
                ->get()->getResultArray();
            foreach ($pendingAttendance as $row) {
                $title = $isSupervisor
                    ? ($row['type'] === 'leave' ? 'Izin menunggu persetujuan' : 'Kehadiran menunggu konfirmasi')
                    : ($row['type'] === 'leave' ? 'Pengajuan izin siswa perlu dipantau' : 'Absensi siswa perlu dipantau');
                $items[] = [
                    'id'         => 'attendance-' . $row['id'],
                    'kind'       => 'attendance_pending',
                    'icon'       => 'event_available',
                    'title'      => $title,
                    'body'       => $row['member_name'] . ' - ' . $row['attendance_date'],
                    'time'       => $row['updated_at'],
                    'time_label' => format_id_datetime($row['updated_at']),
                    'href'       => $isSupervisor
                        ? '/admin/attendance?' . http_build_query(['attendance_date' => (string) $row['attendance_date'], 'status' => 'pending'])
                        : '/journal?' . http_build_query(['date' => (string) $row['attendance_date'], 'user_id' => (int) $row['user_id']]),
                ];
            }

            if ($db->tableExists('pkl_visits')) {
                if ($isSupervisor) {
                    $pendingVisits = $db->table('pkl_visits v')
                        ->select('v.id, v.visit_date, v.location, v.updated_at, u.name AS teacher_name')
                        ->join('users u', 'u.id = v.teacher_id')
                        ->where('v.supervisor_id', $userId)
                        ->where('v.status', 'pending_supervisor')
                        ->orderBy('v.updated_at', 'DESC')
                        ->limit(10)
                        ->get()->getResultArray();
                    foreach ($pendingVisits as $row) {
                        $items[] = [
                            'id'         => 'visit-' . $row['id'],
                            'kind'       => 'visit_pending',
                            'icon'       => 'assignment_ind',
                            'title'      => 'Kunjungan menunggu tanda tangan',
                            'body'       => $row['teacher_name'] . ' - ' . $row['visit_date'] . ($row['location'] ? ' (' . $row['location'] . ')' : ''),
                            'time'       => $row['updated_at'],
                            'time_label' => format_id_datetime($row['updated_at']),
                            'href'       => '/visits?status=action_needed',
                        ];
                    }

                    $scheduledVisits = $db->table('pkl_visits v')
                        ->select('v.id, v.visit_date, v.location, v.updated_at, u.name AS teacher_name')
                        ->join('users u', 'u.id = v.teacher_id')
                        ->where('v.supervisor_id', $userId)
                        ->where('v.status', 'scheduled')
                        ->orderBy('v.updated_at', 'DESC')
                        ->limit(10)
                        ->get()->getResultArray();
                    foreach ($scheduledVisits as $row) {
                        $items[] = [
                            'id'         => 'visit-scheduled-' . $row['id'],
                            'kind'       => 'visit_scheduled',
                            'icon'       => 'event',
                            'title'      => 'Jadwal kunjungan PKL baru',
                            'body'       => $row['teacher_name'] . ' - ' . $row['visit_date'] . ($row['location'] ? ' (' . $row['location'] . ')' : ''),
                            'time'       => $row['updated_at'],
                            'time_label' => format_id_datetime($row['updated_at']),
                            'href'       => '/visits?status=scheduled',
                        ];
                    }
                } else {
                    $teacherVisits = $db->table('pkl_visits v')
                        ->select('v.id, v.visit_date, v.location, v.status, v.updated_at, u.name AS supervisor_name')
                        ->join('users u', 'u.id = v.supervisor_id')
                        ->where('v.teacher_id', $userId)
                        ->whereIn('v.status', ['revision', 'completed'])
                        ->orderBy('v.updated_at', 'DESC')
                        ->limit(10)
                        ->get()->getResultArray();
                    foreach ($teacherVisits as $row) {
                        $isRevision = $row['status'] === 'revision';
                        $items[] = [
                            'id'         => 'visit-' . $row['id'] . '-' . $row['status'],
                            'kind'       => $isRevision ? 'visit_revision' : 'visit_completed',
                            'icon'       => $isRevision ? 'edit_note' : 'verified',
                            'title'      => $isRevision ? 'Kunjungan perlu revisi' : 'Kunjungan telah disahkan',
                            'body'       => $row['supervisor_name'] . ' - ' . $row['visit_date'] . ($row['location'] ? ' (' . $row['location'] . ')' : ''),
                            'time'       => $row['updated_at'],
                            'time_label' => format_id_datetime($row['updated_at']),
                            'href'       => '/visits?status=' . $row['status'],
                        ];
                    }
                }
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
                    'id'         => 'task-' . $row['id'],
                    'kind'       => $revision ? 'task_revision' : 'task_approved',
                    'icon'       => $revision ? 'edit_note' : 'check_circle',
                    'title'      => $revision ? 'Kegiatan perlu revisi' : 'Kegiatan disetujui',
                    'body'       => $row['title'] . ($revision && $row['admin_note'] ? ' - ' . $row['admin_note'] : ''),
                    'time'       => $row['verified_at'] ?? $row['updated_at'],
                    'time_label' => format_id_datetime($row['verified_at'] ?? $row['updated_at']),
                    'href'       => $revision ? '/tasks?status=revision' : '/tasks?status=approved',
                ];
            }

            $attendances = $db->table('attendances')
                ->select('id, attendance_date, type, status, admin_note, reviewed_at, updated_at')
                ->where('user_id', $userId)
                ->whereIn('status', ['approved', 'rejected'])
                ->orderBy('updated_at', 'DESC')
                ->limit(5)
                ->get()->getResultArray();
            foreach ($attendances as $row) {
                $rejected = $row['status'] === 'rejected';
                $isLeave  = $row['type'] === 'leave';
                $time     = $row['reviewed_at'] ?? $row['updated_at'];
                $items[] = [
                    'id'         => 'attendance-' . $row['id'],
                    'kind'       => $rejected ? 'attendance_rejected' : 'attendance_approved',
                    'icon'       => $rejected ? 'cancel' : 'event_available',
                    'title'      => $rejected ? 'Pengajuan izin ditolak' : ($isLeave ? 'Pengajuan izin disetujui' : 'Kehadiran dikonfirmasi'),
                    'body'       => $row['attendance_date'] . ($row['admin_note'] ? ' - ' . $row['admin_note'] : ''),
                    'time'       => $time,
                    'time_label' => format_id_datetime($time),
                    'href'       => '/journal?date=' . rawurlencode((string) $row['attendance_date']),
                ];
            }

            $comments = $db->table('pkl_comments c')
                ->select('c.id, c.journal_date, c.body, c.actor_role, c.created_at, u.name AS actor_name')
                ->join('users u', 'u.id = c.actor_id')
                ->where('c.user_id', $userId)
                ->orderBy('c.created_at', 'DESC')
                ->limit(5)
                ->get()->getResultArray();
            foreach ($comments as $row) {
                $items[] = [
                    'id'         => 'comment-' . $row['id'],
                    'kind'       => 'pkl_comment',
                    'icon'       => 'comment',
                    'title'      => 'Catatan bimbingan baru',
                    'body'       => $row['actor_name'] . ' (' . PklAccess::label((string) $row['actor_role']) . '): ' . mb_substr((string) $row['body'], 0, 120),
                    'time'       => $row['created_at'],
                    'time_label' => format_id_datetime($row['created_at']),
                    'href'       => '/journal?date=' . rawurlencode((string) $row['journal_date']),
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
            'unread'     => $unread,
            'items'      => $items,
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
