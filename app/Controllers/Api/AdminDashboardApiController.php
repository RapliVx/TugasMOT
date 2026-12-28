<?php

namespace App\Controllers\Api;

use App\Libraries\AttendanceRules;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use DateTimeImmutable;

class AdminDashboardApiController extends BaseApiController
{
    public function index(): ResponseInterface
    {
        $db = Database::connect();
        $now = AttendanceRules::now();
        $today = $now->format('Y-m-d');

        $statusRows = \App\Libraries\PklAccess::scope($db->table('tasks'), 'user_id')->select('status, COUNT(*) AS total')->groupBy('status')->get()->getResultArray();
        $taskStatus = ['pending' => 0, 'approved' => 0, 'revision' => 0];
        foreach ($statusRows as $row) {
            if (array_key_exists($row['status'], $taskStatus)) {
                $taskStatus[$row['status']] = (int) $row['total'];
            }
        }

        $taskTrend = [];
        for ($i = 13; $i >= 0; $i--) {
            $date = (new DateTimeImmutable($today))->modify("-{$i} days")->format('Y-m-d');
            $taskTrend[$date] = ['date' => $date, 'completed' => 0, 'verified' => 0];
        }
        $trendRows = \App\Libraries\PklAccess::scope($db->table('tasks'), 'user_id')
            ->select("DATE(completed_at) AS d, COUNT(*) AS total")
            ->where('completed_at >=', array_key_first($taskTrend) . ' 00:00:00')
            ->groupBy('DATE(completed_at)')
            ->get()->getResultArray();
        foreach ($trendRows as $row) {
            if (isset($taskTrend[$row['d']])) {
                $taskTrend[$row['d']]['completed'] = (int) $row['total'];
            }
        }
        $verifiedRows = \App\Libraries\PklAccess::scope($db->table('tasks'), 'user_id')
            ->select("DATE(verified_at) AS d, COUNT(*) AS total")
            ->where('verified_at IS NOT NULL', null, false)
            ->where('verified_at >=', array_key_first($taskTrend) . ' 00:00:00')
            ->groupBy('DATE(verified_at)')
            ->get()->getResultArray();
        foreach ($verifiedRows as $row) {
            if (isset($taskTrend[$row['d']])) {
                $taskTrend[$row['d']]['verified'] = (int) $row['total'];
            }
        }

        $attendanceToday = ['approved' => 0, 'pending' => 0, 'leave' => 0, 'missing' => 0, 'total_members' => 0];
        $attendanceToday['total_members'] = (int) \App\Libraries\PklAccess::scope($db->table('users'), 'id')->where('role', 'student')->where('is_active', 1)->countAllResults();
        $todayRows = \App\Libraries\PklAccess::scope($db->table('attendances a'), 'a.user_id')
            ->select('a.type, a.status, COUNT(*) AS total')
            ->join('users u', 'u.id = a.user_id')
            ->where('u.role', 'student')->where('u.is_active', 1)
            ->where('a.attendance_date', $today)
            ->groupBy('a.type, a.status')
            ->get()->getResultArray();
        $recorded = 0;
        foreach ($todayRows as $row) {
            $count = (int) $row['total'];
            $recorded += $count;
            if ($row['type'] === 'leave') {
                $attendanceToday['leave'] += $count;
            } elseif ($row['status'] === 'approved') {
                $attendanceToday['approved'] += $count;
            } else {
                $attendanceToday['pending'] += $count;
            }
        }
        $attendanceToday['missing'] = max(0, $attendanceToday['total_members'] - $recorded);

        $attendanceTrend = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = (new DateTimeImmutable($today))->modify("-{$i} days")->format('Y-m-d');
            $attendanceTrend[$date] = ['date' => $date, 'present' => 0, 'leave' => 0];
        }
        $attRows = \App\Libraries\PklAccess::scope($db->table('attendances a'), 'a.user_id')
            ->select('a.attendance_date AS d, a.type, COUNT(*) AS total')
            ->join('users u', 'u.id = a.user_id')
            ->where('u.role', 'student')->where('u.is_active', 1)
            ->where('a.attendance_date >=', array_key_first($attendanceTrend))
            ->whereIn('a.status', ['approved', 'pending'])
            ->groupBy('a.attendance_date, a.type')
            ->get()->getResultArray();
        foreach ($attRows as $row) {
            if (! isset($attendanceTrend[$row['d']])) {
                continue;
            }
            if ($row['type'] === 'leave') {
                $attendanceTrend[$row['d']]['leave'] = (int) $row['total'];
            } else {
                $attendanceTrend[$row['d']]['present'] = (int) $row['total'];
            }
        }

        $pendingAttendance = (int) \App\Libraries\PklAccess::scope($db->table('attendances a'), 'a.user_id')
            ->join('users u', 'u.id = a.user_id')
            ->where('u.role', 'student')
            ->where('u.is_active', 1)
            ->where('a.status', 'pending')
            ->countAllResults();
        $signableAttendance = (int) \App\Libraries\PklAccess::scope($db->table('attendances a'), 'a.user_id')
            ->join('users u', 'u.id = a.user_id')
            ->join('attendance_signatures s', 's.attendance_id = a.id AND s.attendance_version = a.version', 'left')
            ->where('u.role', 'student')
            ->where('u.is_active', 1)
            ->groupStart()
                ->where('a.status', 'approved')
                ->orGroupStart()
                    ->where('a.type', 'present')
                    ->where('a.status', 'pending')
                ->groupEnd()
            ->groupEnd()
            ->where('s.id IS NULL', null, false)
            ->countAllResults();
        $activeMembers = (int) \App\Libraries\PklAccess::scope($db->table('users'), 'id')->where('role', 'student')->where('is_active', 1)->countAllResults();
        $pendingVisits = 0;
        if ($db->tableExists('pkl_visits')) {
            $actorId = (int) session()->get('user_id');
            if (\App\Libraries\PklAccess::isTeacher()) {
                $pendingVisits = (int) $db->table('pkl_visits')
                    ->where('teacher_id', $actorId)
                    ->whereIn('status', ['draft', 'revision'])
                    ->countAllResults();
            } elseif (\App\Libraries\PklAccess::isSupervisor()) {
                $pendingVisits = (int) $db->table('pkl_visits')
                    ->where('supervisor_id', $actorId)
                    ->where('status', 'pending_supervisor')
                    ->countAllResults();
            }
        }
        $totalTasks = array_sum($taskStatus);
        $approvedRate = $totalTasks > 0 ? round(($taskStatus['approved'] / $totalTasks) * 100, 1) : 0.0;

        return $this->jsonOk([
            'kpi' => [
                'pending_tasks'       => $taskStatus['pending'],
                'pending_attendance'  => $pendingAttendance,
                'signable_attendance' => $signableAttendance,
                'pending_visits'      => $pendingVisits,
                'active_members'      => $activeMembers,
                'approved_rate'       => $approvedRate,
                'today_completed'     => $taskTrend[$today]['completed'] ?? 0,
                'today_present'       => $attendanceToday['approved'] + $attendanceToday['pending'],
                'today_leave'         => $attendanceToday['leave'],
                'today_missing'       => $attendanceToday['missing'],
            ],
            'task_status'      => $taskStatus,
            'task_trend'       => array_values($taskTrend),
            'attendance_today' => $attendanceToday,
            'attendance_trend' => array_values($attendanceTrend),
            'server_date'      => $today,
        ]);
    }
}
