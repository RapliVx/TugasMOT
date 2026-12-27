<?php

namespace App\Libraries;

use Config\Database;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Monthly attendance matrix (member x day) with holiday/weekend awareness.
 */
final class AttendanceRecap
{
    public const STATUS_CODES = ['hadir', 'pending', 'izin', 'izin_pending', 'alpha', 'libur', 'kosong'];

    /**
     * @return array{
     *   month: string, label: string, days: list<string>, day_rows: list<array{date: string, day: int, weekday: int, is_weekend: bool, is_holiday: bool, holiday_name: string}>,
     *   members: list<array{id: int, name: string, username: string, is_active: bool, cells: array<string, array{code: string, label: string, record_id: ?int}>, counts: array<string, int>}>,
     *   skip_off_days: bool, holidays: array<string, string>
     * }
     */
    public static function build(string $month, bool $skipOffDays, ?int $userId = null, ?DateTimeImmutable $now = null): array
    {
        if (preg_match('/^\d{4}-\d{2}$/D', $month) !== 1) {
            throw new InvalidArgumentException('Bulan rekap tidak valid.');
        }
        AttendanceRules::date($month . '-01');
        $now = ($now ?? AttendanceRules::now())->setTimezone(new \DateTimeZone('Asia/Jakarta'));
        $today = $now->format('Y-m-d');
        $monthStart = $month . '-01';
        if ($monthStart > $today) {
            throw new InvalidArgumentException('Rekap bulan mendatang belum tersedia.');
        }

        $start = new DateTimeImmutable($monthStart);
        $end = $start->modify('last day of this month');
        $endYmd = $end->format('Y-m-d');
        $lastConsidered = $endYmd > $today ? $today : $endYmd;

        $db = Database::connect();
        $holidays = (new \App\Models\HolidayModel())->mapForRange($monthStart, $endYmd);

        $days = [];
        $dayRows = [];
        $cursor = $start;
        while ($cursor->format('Y-m-d') <= $endYmd) {
            $ymd = $cursor->format('Y-m-d');
            $weekday = (int) $cursor->format('N');
            $isWeekend = $weekday >= 6;
            $holidayName = $holidays[$ymd] ?? '';
            $isHoliday = $holidayName !== '';
            $days[] = $ymd;
            $dayRows[] = [
                'date'          => $ymd,
                'day'           => (int) $cursor->format('j'),
                'weekday'       => $weekday,
                'is_weekend'    => $isWeekend,
                'is_holiday'    => $isHoliday,
                'holiday_name'  => $holidayName,
            ];
            $cursor = $cursor->modify('+1 day');
        }

        $allMembersBuilder = $db->table('users u')
            ->select('u.id, u.name, u.username, u.is_active')
            ->where('u.role', 'student')
            ->groupStart()
                ->where('u.is_active', 1)
                ->orWhere('EXISTS (SELECT 1 FROM attendances a WHERE a.user_id = u.id AND a.attendance_date >= ' . $db->escape($monthStart) . ' AND a.attendance_date <= ' . $db->escape($endYmd) . ')', null, false)
            ->groupEnd()
            ->orderBy('u.name', 'ASC')
            ->orderBy('u.id', 'ASC');
        PklAccess::scope($allMembersBuilder, 'u.id');
        $allMembersRaw = $allMembersBuilder->get()->getResultArray();

        $membersRaw = $userId === null
            ? $allMembersRaw
            : array_values(array_filter($allMembersRaw, static fn (array $member): bool => (int) $member['id'] === $userId));

        $allMembers = array_map(static fn (array $member): array => [
            'id'        => (int) $member['id'],
            'name'      => (string) $member['name'],
            'username'  => (string) $member['username'],
            'is_active' => (int) $member['is_active'] === 1,
        ], $allMembersRaw);

        $recordBuilder = $db->table('attendances')
            ->select('id, user_id, attendance_date, type, status')
            ->where('attendance_date >=', $monthStart)
            ->where('attendance_date <=', $endYmd);
        if ($userId !== null) {
            $recordBuilder->where('user_id', $userId);
        }
        PklAccess::scope($recordBuilder, 'user_id');
        $recordsByUser = [];
        foreach ($recordBuilder->get()->getResultArray() as $record) {
            $recordsByUser[(int) $record['user_id']][(string) $record['attendance_date']] = $record;
        }

        $members = [];
        foreach ($membersRaw as $member) {
            $memberId = (int) $member['id'];
            $isActive = (int) $member['is_active'] === 1;
            $cells = [];
            $counts = ['hadir' => 0, 'pending' => 0, 'izin' => 0, 'izin_pending' => 0, 'alpha' => 0, 'libur' => 0];
            foreach ($dayRows as $day) {
                $ymd = $day['date'];
                $record = $recordsByUser[$memberId][$ymd] ?? null;
                $offDay = $day['is_weekend'] || $day['is_holiday'];
                if ($record !== null) {
                    if ($record['type'] === 'present' && $record['status'] === 'approved') {
                        $cell = ['code' => 'hadir', 'label' => 'Hadir', 'record_id' => (int) $record['id']];
                        $counts['hadir']++;
                    } elseif ($record['type'] === 'present') {
                        $cell = ['code' => 'pending', 'label' => AttendanceRules::statusLabel('present', (string) $record['status']), 'record_id' => (int) $record['id']];
                        $counts['pending']++;
                    } elseif ($record['status'] === 'approved') {
                        $cell = ['code' => 'izin', 'label' => 'Izin Disetujui', 'record_id' => (int) $record['id']];
                        $counts['izin']++;
                    } elseif ($record['status'] === 'rejected') {
                        $cell = ['code' => 'alpha', 'label' => 'Izin Ditolak', 'record_id' => (int) $record['id']];
                        $counts['alpha']++;
                    } else {
                        $cell = ['code' => 'izin_pending', 'label' => 'Menunggu Persetujuan', 'record_id' => (int) $record['id']];
                        $counts['izin_pending']++;
                    }
                } elseif ($offDay) {
                    $cell = ['code' => 'libur', 'label' => $day['is_holiday'] ? ('Libur: ' . $day['holiday_name']) : 'Akhir pekan', 'record_id' => null];
                    $counts['libur']++;
                } elseif ($ymd > $today) {
                    $cell = ['code' => 'kosong', 'label' => 'Belum berlangsung', 'record_id' => null];
                } elseif (! $isActive) {
                    $cell = ['code' => 'kosong', 'label' => 'Nonaktif', 'record_id' => null];
                } else {
                    $cell = ['code' => 'alpha', 'label' => 'Belum Absen', 'record_id' => null];
                    $counts['alpha']++;
                }
                $cells[$ymd] = $cell;
            }
            $members[] = [
                'id'        => $memberId,
                'name'      => (string) $member['name'],
                'username'  => (string) $member['username'],
                'is_active' => $isActive,
                'cells'     => $cells,
                'counts'    => $counts,
            ];
        }

        $monthNames = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];
        $monthNum = (int) substr($month, 5, 2);

        return [
            'month'          => $month,
            'label'          => ($monthNames[$monthNum] ?? $month) . ' ' . substr($month, 0, 4),
            'days'           => $days,
            'day_rows'       => $dayRows,
            'members'        => $members,
            'all_members'    => $allMembers,
            'skip_off_days'  => $skipOffDays,
            'holidays'       => $holidays,
            'last_considered'=> $lastConsidered,
            'today'          => $today,
        ];
    }
}
