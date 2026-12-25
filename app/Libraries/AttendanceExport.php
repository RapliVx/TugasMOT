<?php

namespace App\Libraries;

use Config\Database;
use DateTimeImmutable;
use InvalidArgumentException;

final class AttendanceExport
{
    public const HEADERS = ['Tanggal', 'ID Anggota', 'Username', 'Nama Anggota', 'Email Anggota', 'Anggota Aktif', 'Jenis', 'Status', 'Waktu Masuk (WIB)', 'Alasan', 'Catatan Pengurus', 'ID Absensi', 'Dicatat Oleh', 'Waktu Pencatatan (WIB)', 'Diperiksa Oleh', 'Waktu Pemeriksaan (WIB)', 'Versi', 'Diperbarui (WIB)'];

    public static function filters(array $query, bool $allowMissing = true, bool $fullRange = false): array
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
        $status = $text('status', 'all') ?: 'all';
        $type = $text('type', 'all') ?: 'all';
        $user = $text('user_id');
        $allowedStatuses = $allowMissing ? ['all', 'missing', 'pending', 'approved', 'rejected'] : ['all', 'pending', 'approved', 'rejected'];
        if (! in_array($status, $allowedStatuses, true)
            || ! in_array($type, ['all', 'present', 'leave'], true)
            || ($user !== '' && ! preg_match('/^[1-9]\d{0,8}$/D', $user))) {
            throw new InvalidArgumentException('Filter ekspor absensi tidak valid.');
        }
        return ['date_from' => $from, 'date_to' => $to, 'user_id' => $user === '' ? null : (int) $user, 'status' => $status, 'type' => $type];
    }

    /**
     * @return array{0: string, 1: string} Stored attendance date bounds, falling back to today.
     */
    private static function dataRange(string $today): array
    {
        $row = Database::connect()->table('attendances')->selectMin('attendance_date', 'min_date')->selectMax('attendance_date', 'max_date')->get()->getRowArray();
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
        $date = new DateTimeImmutable($filters['date_from']);
        while ($date->format('Y-m-d') <= $filters['date_to']) {
            $ymd = $date->format('Y-m-d');
            $isOffDay = $skipOffDays && (((int) $date->format('N')) >= 6 || isset($holidays[$ymd]));
            $builder = $db->table('users u')->select('u.id AS member_id, u.username, u.name AS member_name, u.email, u.is_active, a.*, c.name AS creator_name, r.name AS reviewer_name')
                ->join('attendances a', 'a.user_id = u.id AND a.attendance_date = ' . $db->escape($ymd), 'left')
                ->join('users c', 'c.id = a.created_by', 'left')->join('users r', 'r.id = a.reviewed_by', 'left')
                ->whereIn('u.role', ['student'])->groupStart()->where('u.is_active', 1)->orWhere('a.id IS NOT NULL', null, false)->groupEnd();
            PklAccess::scope($builder, 'u.id');
            // When skipping off-days, members without a record are omitted entirely.
            if ($isOffDay) {
                $builder->where('a.id IS NOT NULL', null, false);
            }
            if ($filters['user_id'] !== null) {
                $builder->where('u.id', $filters['user_id']);
            }
            if ($filters['status'] === 'missing') {
                $builder->where('a.id', null);
            } elseif ($filters['status'] !== 'all') {
                $builder->where('a.status', $filters['status']);
            }
            if ($filters['type'] !== 'all') {
                $builder->where('a.type', $filters['type']);
            }
            foreach ($builder->orderBy('u.name')->orderBy('u.id')->get()->getResultArray() as $row) {
                $missing = $row['id'] === null;
                yield [
                    'attendance_date' => $ymd,
                    'member_id' => (int) $row['member_id'],
                    'user_id' => (int) $row['member_id'],
                    'username' => (string) $row['username'],
                    'member_name' => (string) $row['member_name'],
                    'email' => (string) $row['email'],
                    'is_active' => (int) $row['is_active'],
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
