<?php

namespace App\Libraries;

use Config\Database;
use DateTimeImmutable;
use InvalidArgumentException;

final class AttendanceExport
{
    public const HEADERS = ['Tanggal', 'ID Anggota', 'Username', 'Nama Anggota', 'Email Anggota', 'Anggota Aktif', 'Jenis', 'Status', 'Waktu Masuk (WIB)', 'Alasan', 'Catatan Pengurus', 'ID Absensi', 'Dicatat Oleh', 'Waktu Pencatatan (WIB)', 'Diperiksa Oleh', 'Waktu Pemeriksaan (WIB)', 'Versi', 'Diperbarui (WIB)'];

    public static function filters(array $query, bool $allowMissing = true, bool $fullRange = false, bool $allowSignable = false): array
    {
        $text = static function (string $key, string $default = '') use ($query): string {
            return AttendanceRules::text($query[$key] ?? $default);
        };
        $today = AttendanceRules::now()->format('Y-m-d');
        $rawFrom = $text('date_from');
        $rawTo = $text('date_to');
        $rawSingle = $text('attendance_date');
        if ($rawFrom === '' && $rawTo === '') {
            if ($fullRange && $rawSingle === '') {
                [$from, $to] = self::dataRange($today);
            } else {
                $single = AttendanceRules::date($rawSingle !== '' ? $rawSingle : $today);
                $from = $single;
                $to = $single;
            }
        } elseif ($fullRange) {
            [$minDate] = self::dataRange($today);
            if ($rawFrom !== '' && $rawTo !== '') {
                $from = AttendanceRules::date($rawFrom);
                $to = AttendanceRules::date($rawTo);
            } elseif ($rawFrom !== '') {
                $from = AttendanceRules::date($rawFrom);
                $to = $today;
            } else {
                $to = AttendanceRules::date($rawTo);
                $from = $minDate <= $to ? $minDate : $to;
            }
        } else {
            $to = AttendanceRules::date($rawTo !== '' ? $rawTo : $today);
            $from = $rawFrom !== '' ? AttendanceRules::date($rawFrom) : (new DateTimeImmutable($to))->modify('-365 days')->format('Y-m-d');
        }
        if ($from > $to || $to > $today) {
            throw new InvalidArgumentException('Rentang tanggal harus berurutan dan tidak boleh di masa depan.');
        }
        if (! $fullRange && (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days >= 366) {
            throw new InvalidArgumentException('Rentang ekspor maksimal 366 hari.');
        }
        $allowedStatuses = $allowMissing ? ['all', 'missing', 'pending', 'approved', 'rejected'] : ['all', 'pending', 'approved', 'rejected'];
        if ($allowSignable) {
            $allowedStatuses[] = 'signable';
        }
        $status = QueryFilters::enum($query['status'] ?? 'all', $allowedStatuses, 'all', true, 'Filter ekspor absensi tidak valid.');
        $type = QueryFilters::enum($query['type'] ?? 'all', ['all', 'present', 'leave'], 'all', true, 'Filter ekspor absensi tidak valid.');
        $userId = QueryFilters::positiveInt($query['user_id'] ?? '', true, 'Filter ekspor absensi tidak valid.');
        return ['date_from' => $from, 'date_to' => $to, 'user_id' => $userId, 'status' => $status, 'type' => $type];
    }

    /**
     * @return array{0: string, 1: string} Stored attendance date bounds, falling back to today.
     */
    private static function dataRange(string $today): array
    {
        $row = PklAccess::scope(Database::connect()->table('attendances'), 'user_id')
            ->selectMin('attendance_date', 'min_date')
            ->selectMax('attendance_date', 'max_date')
            ->get()
            ->getRowArray();
        $min = isset($row['min_date']) && $row['min_date'] !== null && $row['min_date'] !== '' ? (string) $row['min_date'] : $today;
        $max = isset($row['max_date']) && $row['max_date'] !== null && $row['max_date'] !== '' ? (string) $row['max_date'] : $today;
        if ($max > $today) {
            $max = $today;
        }
        if ($min > $max) {
            $min = $max;
        }
        return [$min, $max];
    }

    public static function members(): array
    {
        return PklAccess::scope(Database::connect()->table('users u'), 'u.id')->select('u.id, u.name, u.username, u.is_active')->whereIn('u.role', ['student'])
            ->groupStart()->where('u.is_active', 1)->orWhere('EXISTS (SELECT 1 FROM attendances a WHERE a.user_id = u.id)', null, false)->groupEnd()
            ->orderBy('u.name')->orderBy('u.id')->get()->getResultArray();
    }

    /**
     * Structured rows shared by export CSV and the administrator roster.
     *
     * @return \Generator<int, array<string, mixed>>
     */
    public static function records(array $filters): \Generator
    {
        $db = Database::connect();
        $skipOffDays = (new \App\Models\SettingModel())->skipOffDaysEnabled();
        $holidays = $skipOffDays ? (new \App\Models\HolidayModel())->mapForRange($filters['date_from'], $filters['date_to']) : [];

        $studentBuilder = $db->table('users u')
            ->select('u.id AS member_id, u.username, u.name AS member_name, u.email, u.is_active')
            ->whereIn('u.role', ['student'])
            ->groupStart()
                ->where('u.is_active', 1)
                ->orWhere(
                    'EXISTS (SELECT 1 FROM attendances a WHERE a.user_id = u.id AND a.attendance_date >= ' . $db->escape($filters['date_from']) . ' AND a.attendance_date <= ' . $db->escape($filters['date_to']) . ')',
                    null,
                    false
                )
            ->groupEnd();
        PklAccess::scope($studentBuilder, 'u.id');
        if ($filters['user_id'] !== null) {
            $studentBuilder->where('u.id', $filters['user_id']);
        }
        $students = $studentBuilder->orderBy('u.name')->orderBy('u.id')->get()->getResultArray();
        if ($students === []) {
            return;
        }

        $studentIds = array_map(static fn (array $student): int => (int) $student['member_id'], $students);
        $attendanceRows = $db->table('attendances a')
            ->select('a.*, c.name AS creator_name, r.name AS reviewer_name')
            ->join('users c', 'c.id = a.created_by', 'left')
            ->join('users r', 'r.id = a.reviewed_by', 'left')
            ->whereIn('a.user_id', $studentIds)
            ->where('a.attendance_date >=', $filters['date_from'])
            ->where('a.attendance_date <=', $filters['date_to'])
            ->get()
            ->getResultArray();

        $byDateUser = [];
        foreach ($attendanceRows as $row) {
            $byDateUser[(string) $row['attendance_date']][(int) $row['user_id']] = $row;
        }

        $date = new DateTimeImmutable($filters['date_from']);
        while ($date->format('Y-m-d') <= $filters['date_to']) {
            $ymd = $date->format('Y-m-d');
            $isOffDay = $skipOffDays && (((int) $date->format('N')) >= 6 || isset($holidays[$ymd]));

            foreach ($students as $student) {
                $memberId = (int) $student['member_id'];
                $isActive = (int) $student['is_active'];
                $row = $byDateUser[$ymd][$memberId] ?? null;
                $missing = $row === null;

                if ($missing && ($isOffDay || $isActive !== 1)) {
                    continue;
                }
                if ($filters['status'] === 'missing' && ! $missing) {
                    continue;
                }
                if ($filters['status'] === 'signable' && ($missing || ! AttendanceRules::canSign($row))) {
                    continue;
                }
                if ($filters['status'] !== 'all' && $filters['status'] !== 'missing' && $filters['status'] !== 'signable' && ($missing || (string) $row['status'] !== $filters['status'])) {
                    continue;
                }
                if ($filters['type'] !== 'all' && ($missing || (string) $row['type'] !== $filters['type'])) {
                    continue;
                }

                yield [
                    'attendance_date' => $ymd,
                    'member_id' => $memberId,
                    'user_id' => $memberId,
                    'username' => (string) $student['username'],
                    'member_name' => (string) $student['member_name'],
                    'email' => (string) $student['email'],
                    'is_active' => $isActive,
                    'type' => $missing ? null : (string) $row['type'],
                    'status' => $missing ? null : (string) $row['status'],
                    'check_in_at' => $row['check_in_at'] ?? null,
                    'reason' => $row['reason'] ?? null,
                    'admin_note' => $row['admin_note'] ?? null,
                    'id' => $missing ? null : (int) $row['id'],
                    'created_by' => $missing ? null : (int) $row['created_by'],
                    'reviewed_by' => $missing || $row['reviewed_by'] === null ? null : (int) $row['reviewed_by'],
                    'version' => $missing ? null : (int) $row['version'],
                    'created_at' => $row['created_at'] ?? null,
                    'updated_at' => $row['updated_at'] ?? null,
                    'creator_name' => $row['creator_name'] ?? null,
                    'reviewer_name' => $row['reviewer_name'] ?? null,
                    'reviewed_at' => $row['reviewed_at'] ?? null,
                    'missing' => $missing,
                    'status_label' => $missing ? 'Belum Absen' : AttendanceRules::statusLabel((string) $row['type'], (string) $row['status']),
                ];
            }

            $date = $date->modify('+1 day');
        }
    }

    public static function rows(array $filters): \Generator
    {
        foreach (self::records($filters) as $record) {
            yield [
                $record['attendance_date'],
                (string) $record['member_id'],
                $record['username'],
                $record['member_name'],
                $record['email'],
                $record['is_active'] === 1 ? 'Ya' : 'Tidak',
                $record['missing'] ? '' : ($record['type'] === 'present' ? 'Masuk' : 'Izin'),
                $record['status_label'],
                $record['check_in_at'] ?? '',
                $record['reason'] ?? '',
                $record['admin_note'] ?? '',
                $record['id'] === null ? '' : (string) $record['id'],
                $record['creator_name'] ?? '',
                $record['created_at'] ?? '',
                $record['reviewer_name'] ?? '',
                $record['reviewed_at'] ?? '',
                $record['version'] === null ? '' : (string) $record['version'],
                $record['updated_at'] ?? '',
            ];
        }
    }
}
