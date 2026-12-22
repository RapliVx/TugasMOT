<?php

namespace App\Libraries;

use Config\Database;
use DateTimeImmutable;
use InvalidArgumentException;

final class AttendanceExport
{
    public const HEADERS = ['Tanggal', 'ID Anggota', 'Username', 'Nama Anggota', 'Email Anggota', 'Anggota Aktif', 'Jenis', 'Status', 'Waktu Masuk (WIB)', 'Alasan', 'Catatan Pengurus', 'ID Absensi', 'Dicatat Oleh', 'Waktu Pencatatan (WIB)', 'Diperiksa Oleh', 'Waktu Pemeriksaan (WIB)', 'Versi', 'Diperbarui (WIB)'];

    public static function filters(array $query): array
    {
        $text = static function (string $key, string $default = '') use ($query): string {
            return AttendanceRules::text($query[$key] ?? $default);
        };
        $today = AttendanceRules::now()->format('Y-m-d');
        $single = $text('attendance_date', $today);
        $from = AttendanceRules::date($text('date_from') ?: $single);
        $to = AttendanceRules::date($text('date_to') ?: ($text('date_from') ? $today : $single));
        if ($from > $to || $to > $today) {
            throw new InvalidArgumentException('Rentang tanggal harus berurutan dan tidak boleh di masa depan.');
        }
        if ((new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days >= 366) {
            throw new InvalidArgumentException('Rentang ekspor maksimal 366 hari.');
        }
        $status = $text('status', 'all') ?: 'all';
        $type = $text('type', 'all') ?: 'all';
        $user = $text('user_id');
        if (! in_array($status, ['all', 'missing', 'pending', 'approved', 'rejected'], true)
            || ! in_array($type, ['all', 'present', 'leave'], true)
            || ($user !== '' && ! preg_match('/^[1-9]\d{0,8}$/D', $user))) {
            throw new InvalidArgumentException('Filter ekspor absensi tidak valid.');
        }
        return ['date_from' => $from, 'date_to' => $to, 'user_id' => $user === '' ? null : (int) $user, 'status' => $status, 'type' => $type];
    }

    public static function members(): array
    {
        return Database::connect()->table('users u')->select('u.id, u.name, u.username, u.is_active')->where('u.role', 'user')
            ->groupStart()->where('u.is_active', 1)->orWhere('EXISTS (SELECT 1 FROM attendances a WHERE a.user_id = u.id)', null, false)->groupEnd()
            ->orderBy('u.name')->orderBy('u.id')->get()->getResultArray();
    }

    public static function rows(array $filters): \Generator
    {
        $db = Database::connect();
        $date = new DateTimeImmutable($filters['date_from']);
        while ($date->format('Y-m-d') <= $filters['date_to']) {
            $ymd = $date->format('Y-m-d');
            $builder = $db->table('users u')->select('u.id AS member_id, u.username, u.name AS member_name, u.email, u.is_active, a.*, c.name AS creator_name, r.name AS reviewer_name')
                ->join('attendances a', 'a.user_id = u.id AND a.attendance_date = ' . $db->escape($ymd), 'left')
                ->join('users c', 'c.id = a.created_by', 'left')->join('users r', 'r.id = a.reviewed_by', 'left')
                ->where('u.role', 'user')->groupStart()->where('u.is_active', 1)->orWhere('a.id IS NOT NULL', null, false)->groupEnd();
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
                yield [$ymd, (string) $row['member_id'], $row['username'], $row['member_name'], $row['email'], (int) $row['is_active'] === 1 ? 'Ya' : 'Tidak',
                    $missing ? '' : ($row['type'] === 'present' ? 'Masuk' : 'Izin'), $missing ? 'Belum Absen' : AttendanceRules::statusLabel($row['type'], $row['status']),
                    $row['check_in_at'] ?? '', $row['reason'] ?? '', $row['admin_note'] ?? '', (string) ($row['id'] ?? ''), $row['creator_name'] ?? '', $row['created_at'] ?? '',
                    $row['reviewer_name'] ?? '', $row['reviewed_at'] ?? '', (string) ($row['version'] ?? ''), $row['updated_at'] ?? ''];
            }
            $date = $date->modify('+1 day');
        }
    }
}
