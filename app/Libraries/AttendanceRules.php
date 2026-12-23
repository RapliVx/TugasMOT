<?php

namespace App\Libraries;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class AttendanceRules
{
    public static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
    }

    public static function text(mixed $value): string
    {
        if (! is_string($value)) {
            throw new InvalidArgumentException('Format isian tidak valid. Gunakan teks.');
        }
        return trim($value);
    }

    public static function date(string $value): string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('Asia/Jakarta'));
        if (! $date || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException('Tanggal tidak valid. Gunakan tanggal kalender yang benar.');
        }
        return $value;
    }

    public static function normalize(array $input, bool $admin, bool $editing, ?DateTimeImmutable $now = null): array
    {
        $now = ($now ?? self::now())->setTimezone(new DateTimeZone('Asia/Jakarta'));
        if ($editing && ! $admin) {
            throw new InvalidArgumentException('Perubahan absensi hanya dapat dilakukan pengurus.');
        }
        $date = self::date(self::text($input['attendance_date'] ?? ''));
        if (! $admin && $date !== $now->format('Y-m-d')) {
            throw new InvalidArgumentException('Tanggal absensi sudah berubah. Muat ulang halaman sebelum mengisi absensi hari ini.');
        }
        if ($date > $now->format('Y-m-d')) {
            throw new InvalidArgumentException('Absensi tidak boleh dicatat untuk tanggal mendatang.');
        }
        $type = self::text($input['type'] ?? '');
        $status = $admin ? self::text($input['status'] ?? '') : 'pending';
        if (! in_array($type, ['present', 'leave'], true) || ! in_array($status, ['pending', 'approved', 'rejected'], true) || ($type === 'present' && $status === 'rejected')) {
            throw new InvalidArgumentException('Jenis atau keputusan absensi tidak valid.');
        }
        $reason = self::text($input['reason'] ?? '');
        $note = $admin ? self::text($input['admin_note'] ?? '') : '';
        if (mb_strlen($reason) > 2000 || mb_strlen($note) > 2000) {
            throw new InvalidArgumentException('Alasan dan catatan maksimal 2000 karakter.');
        }
        if ($type === 'leave' && $reason === '') {
            throw new InvalidArgumentException('Alasan izin wajib diisi.');
        }
        if (($editing || $status === 'rejected') && $note === '') {
            throw new InvalidArgumentException('Catatan pengurus wajib diisi untuk koreksi atau penolakan.');
        }
        $checkIn = null;
        if ($type === 'present') {
            $checkIn = $now->format('Y-m-d H:i:s');
            if ($admin) {
                $raw = self::text($input['check_in_at'] ?? '');
                $parsed = null;
                foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i:s'] as $format) {
                    $candidate = DateTimeImmutable::createFromFormat('!' . $format, $raw, new DateTimeZone('Asia/Jakarta'));
                    if ($candidate && $candidate->format($format) === $raw) {
                        $parsed = $candidate;
                        break;
                    }
                }
                if (! $parsed || $parsed->format('Y-m-d') !== $date || $parsed > $now) {
                    throw new InvalidArgumentException('Waktu masuk harus sesuai tanggal absensi dan tidak boleh melewati waktu sekarang.');
                }
                $checkIn = $parsed->format('Y-m-d H:i:s');
            }
        }
        return [
            'attendance_date' => $date,
            'type' => $type,
            'status' => $status,
            'check_in_at' => $checkIn,
            'reason' => $type === 'leave' ? $reason : null,
            'admin_note' => $note !== '' ? $note : null,
        ];
    }

    public static function statusLabel(string $type, string $status): string
    {
        return match ($status) {
            'approved' => $type === 'present' ? 'Hadir Terkonfirmasi' : 'Izin Disetujui',
            'rejected' => 'Izin Ditolak',
            default => $type === 'present' ? 'Menunggu Konfirmasi' : 'Menunggu Persetujuan',
        };
    }

    /**
     * Single source for the signable state. Mirrors the guard in AttendanceModel::signEntry:
     * rejected or unapproved leave cannot be signed; present pending may be signed (and approved).
     */
    public static function canSign(array $entry): bool
    {
        $type = (string) ($entry['type'] ?? '');
        $status = (string) ($entry['status'] ?? '');
        return $status === 'approved' || ($type === 'present' && $status === 'pending');
    }
}
