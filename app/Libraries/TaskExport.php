<?php

namespace App\Libraries;

use App\Models\TaskModel;
use Config\Database;
use InvalidArgumentException;

final class TaskExport
{
    public const HEADERS = ['ID Tugas', 'Nama Anggota', 'Email Anggota', 'Judul Tugas', 'Deskripsi', 'Status', 'Waktu Selesai (WIB)', 'Nama Lampiran', 'Catatan Pengurus', 'Diverifikasi Oleh', 'Waktu Verifikasi (WIB)', 'ID Anggota', 'Jenis Lampiran', 'Tautan Lampiran Privat', 'Dibuat (WIB)', 'Diperbarui (WIB)', 'ID Pemeriksa'];

    public static function filters(array $query): array
    {
        $status = AttendanceRules::text($query['status'] ?? 'all') ?: 'all';
        $member = AttendanceRules::text($query['user_id'] ?? '');
        $from = AttendanceRules::text($query['date_from'] ?? '');
        $to = AttendanceRules::text($query['date_to'] ?? '');
        $search = AttendanceRules::text($query['search'] ?? '');
        if (! in_array($status, ['all', 'pending', 'approved', 'revision'], true)
            || ($member !== '' && ! preg_match('/^[1-9]\d{0,8}$/D', $member))) {
            throw new InvalidArgumentException('Filter ekspor tugas tidak valid.');
        }
        foreach ([$from, $to] as $date) {
            if ($date !== '') {
                AttendanceRules::date($date);
            }
        }
        if ($from !== '' && $to !== '' && $from > $to) {
            throw new InvalidArgumentException('Tanggal awal tidak boleh setelah tanggal akhir.');
        }
        return ['status' => $status, 'user_id' => $member === '' ? null : (int) $member, 'date_from' => $from ?: null, 'date_to' => $to ?: null, 'search' => $search !== '' ? mb_substr($search, 0, 100) : null];
    }

    public static function rows(array $filters): \Generator
    {
        foreach ((new TaskModel())->getForAdminMonitor($filters) as $row) {
            yield [(string) $row['id'], $row['member_name'], $row['member_email'], $row['title'], $row['description'],
                ['pending' => 'Pending', 'approved' => 'Disetujui', 'revision' => 'Revisi'][$row['status']],
                $row['completed_at'], $row['attachment_name'] ?? '', $row['admin_note'] ?? '', $row['verifier_name'] ?? '', $row['verified_at'] ?? '',
                (string) $row['user_id'], $row['attachment_mime'] ?? '', empty($row['attachment_path']) ? '' : base_url('files/task/' . $row['id']), $row['created_at'] ?? '', $row['updated_at'] ?? '', (string) ($row['verified_by'] ?? '')];
        }
    }

    public static function members(): array
    {
        return PklAccess::scope(Database::connect()->table('users u'), 'u.id')->select('u.id, u.name, u.is_active')->whereIn('u.role', ['student', 'user'])
            ->groupStart()->where('u.is_active', 1)->orWhere('EXISTS (SELECT 1 FROM tasks t WHERE t.user_id = u.id)', null, false)->groupEnd()
            ->orderBy('u.name')->orderBy('u.id')->get()->getResultArray();
    }
}
