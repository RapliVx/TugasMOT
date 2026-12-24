<?php

namespace App\Libraries;

use Config\Database;
use InvalidArgumentException;

/** Bounded CSV parsing and the same domain validation used by manual attendance entry. */
final class AttendanceImport
{
    public const HEADERS = ['username', 'attendance_date', 'type', 'status', 'check_in_at', 'reason', 'admin_note'];
    public const MAX_BYTES = 1048576;

    public static function inspect(string $content): array
    {
        if ($content === '' || strlen($content) > self::MAX_BYTES || ! mb_check_encoding($content, 'UTF-8') || str_contains($content, "\0")) {
            throw new InvalidArgumentException('Gunakan CSV UTF-8 yang tidak kosong, maksimal 1 MiB.');
        }
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, $content);
        rewind($stream);
        try {
            $first = strtok($content, "\r\n");
            $delimiter = str_contains((string) $first, ';') && ! str_contains((string) $first, ',') ? ';' : ',';
            $headers = fgetcsv($stream, null, $delimiter, '"', '');
            $isTemplate = is_array($headers) && self::hasHeaderSet($headers, self::HEADERS);
            $isReport = is_array($headers) && self::hasHeaderSet($headers, AttendanceExport::HEADERS);
            if (! $isTemplate && ! $isReport) {
                throw new InvalidArgumentException('Header CSV harus sama dengan template atau laporan ekspor absensi: ' . implode(',', AttendanceExport::HEADERS) . '. Format lama 7 kolom (' . implode(',', self::HEADERS) . ') masih diterima.');
            }
            $canonicalReport = $isReport && $headers === AttendanceExport::HEADERS;
            $db = Database::connect();
            $seen = [];
            $rows = [];
            $entries = [];
            $line = 2;
            while (! feof($stream)) {
                $start = ftell($stream);
                $cells = fgetcsv($stream, null, $delimiter, '"', '');
                if ($cells === false) {
                    break;
                }
                $length = ftell($stream) - $start;
                $record = substr($content, $start, $length);
                $currentLine = $line;
                $line += max(1, preg_match_all('/\r\n|\r|\n/', $record));
                if ($cells === [null] || array_filter($cells, static fn ($value): bool => trim((string) $value) !== '') === []) {
                    continue;
                }
                $errors = [];
                $data = array_fill_keys(self::HEADERS, '');
                $raw = null;
                if ($canonicalReport && count($cells) < count($headers)) {
                    // Spreadsheet apps omit trailing empty cells; the canonical template order keeps columns aligned.
                    $cells = array_pad($cells, count($headers), '');
                }
                if (count($cells) !== count($headers)) {
                    $errors[] = 'Jumlah kolom tidak sesuai header.';
                } else {
                    $raw = array_combine($headers, $cells);
                    if ($isReport) {
                        if (trim((string) ($raw['Status'] ?? '')) === 'Belum Absen') {
                            continue;
                        }
                        $data = self::fromReportRow($raw);
                    } else {
                        $data = array_map(static fn ($value): string => trim((string) $value), $raw);
                    }
                }
                $member = null;
                if ($raw === null || $data['username'] === '' || mb_strlen($data['username']) > 100) {
                    $errors[] = 'Username wajib diisi dan maksimal 100 karakter.';
                } else {
                    $member = $db->table('users')->select('id, name, is_active')->where('username', $data['username'])->whereIn('role', ['student', 'user'])->get()->getRowArray();
                    if ($member !== null && ! PklAccess::canViewStudent((int) $member['id'])) $member = null;
                    if ($member === null || (int) $member['is_active'] !== 1) {
                        $errors[] = 'Username tidak ditemukan atau anggota tidak aktif.';
                    }
                }
                $normalized = null;
                try {
                    $normalized = AttendanceRules::normalize($data, true, false);
                    // Do not silently discard contradictory values in an import.
                    if (($data['type'] === 'leave' && $data['check_in_at'] !== '') || ($data['type'] === 'present' && $data['reason'] !== '')) {
                        $errors[] = 'Izin tidak boleh memiliki waktu masuk; masuk tidak boleh memiliki alasan izin.';
                    }
                } catch (InvalidArgumentException $exception) {
                    $errors[] = $exception->getMessage();
                }
                $existingId = null;
                if ($member !== null && $normalized !== null) {
                    $key = $member['id'] . ':' . $normalized['attendance_date'];
                    if (isset($seen[$key])) {
                        $errors[] = 'Anggota dan tanggal duplikat dengan baris ' . $seen[$key] . '.';
                    }
                    $seen[$key] = $currentLine;
                    $existing = $db->table('attendances')->select('id')->where('user_id', $member['id'])->where('attendance_date', $normalized['attendance_date'])->get()->getRowArray();
                    $existingId = $existing === null ? null : (int) $existing['id'];
                }
                $rows[] = ['line' => $currentLine, 'member_name' => $member['name'] ?? '', 'existing' => $existingId !== null, 'errors' => $errors] + $data;
                if ($errors === []) {
                    $entries[] = ['user_id' => (int) $member['id'], 'data' => $normalized, 'existing_id' => $existingId];
                }
            }
            if ($rows === []) {
                throw new InvalidArgumentException('CSV belum memiliki baris data.');
            }
            $valid = count($entries) === count($rows);
            return ['valid' => $valid, 'total' => count($rows), 'rows' => $rows, 'errors' => $valid ? [] : ['Perbaiki semua baris bermasalah sebelum mengimpor.'], 'entries' => $entries];
        } finally {
            fclose($stream);
        }
    }

    private static function hasHeaderSet(array $headers, array $expected): bool
    {
        return count($headers) === count($expected)
            && count(array_unique($headers)) === count($expected)
            && array_diff($expected, $headers) === []
            && array_diff($headers, $expected) === [];
    }

    private static function fromReportRow(array $row): array
    {
        $type = trim((string) ($row['Jenis'] ?? ''));
        $status = trim((string) ($row['Status'] ?? ''));
        $typeCode = match (mb_strtolower($type)) {
            'masuk', 'hadir', 'present' => 'present',
            'izin', 'sakit', 'cuti', 'leave' => 'leave',
            default => mb_strtolower($type),
        };
        $statusCode = match (mb_strtolower($status)) {
            'menunggu', 'menunggu konfirmasi', 'menunggu persetujuan', 'pending' => 'pending',
            'hadir terkonfirmasi', 'izin disetujui', 'izin terkonfirmasi', 'sakit terkonfirmasi', 'disetujui', 'terkonfirmasi', 'approved' => 'approved',
            'izin ditolak', 'ditolak', 'rejected' => 'rejected',
            default => mb_strtolower($status),
        };
        $checkIn = self::reportCell($row['Waktu Masuk (WIB)'] ?? '');
        $reason = self::reportCell($row['Alasan'] ?? '');
        $note = self::reportCell($row['Catatan Pengurus'] ?? '');
        if ($typeCode === 'present' && $statusCode === 'rejected') {
            $typeCode = 'leave';
            $checkIn = '';
        }
        if ($typeCode === 'present' && $reason !== '') {
            $note = $note === '' ? $reason : $note . "\n" . $reason;
            $reason = '';
        }
        return [
            'username' => self::reportCell($row['Username'] ?? ''),
            'attendance_date' => trim((string) ($row['Tanggal'] ?? '')),
            'type' => $typeCode,
            'status' => $statusCode,
            'check_in_at' => $checkIn,
            'reason' => $reason,
            'admin_note' => $note,
        ];
    }

    /** Undo CsvReport formula neutralization without altering ordinary values. */
    private static function reportCell(mixed $value): string
    {
        $text = trim((string) ($value ?? ''));
        if (preg_match("/^'([\s\x00-\x1F]*[=+\-@]|[\t\r\n])/u", $text) === 1) {
            return ltrim(substr($text, 1));
        }
        return $text;
    }
}
