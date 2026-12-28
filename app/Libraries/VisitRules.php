<?php

namespace App\Libraries;

use DateTimeImmutable;
use InvalidArgumentException;

final class VisitRules
{
    public const STATUSES = ['draft', 'pending_supervisor', 'revision', 'completed'];

    public static function normalize(array $input, ?DateTimeImmutable $now = null): array
    {
        $now = ($now ?? AttendanceRules::now())->setTimezone(new \DateTimeZone('Asia/Jakarta'));

        $visitDate = AttendanceRules::date(AttendanceRules::text($input['visit_date'] ?? ''));
        if ($visitDate > $now->format('Y-m-d')) {
            throw new InvalidArgumentException('Tanggal kunjungan tidak boleh melewati hari ini.');
        }

        $rawSupervisor = $input['supervisor_id'] ?? '';
        if ((! is_string($rawSupervisor) && ! is_int($rawSupervisor)) || ! preg_match('/^[1-9]\d{0,8}$/D', trim((string) $rawSupervisor))) {
            throw new InvalidArgumentException('Pilih pembimbing PKL tujuan kunjungan.');
        }
        $supervisorId = (int) trim((string) $rawSupervisor);

        $studentIds = self::parseStudentIds($input['student_ids'] ?? '');
        if ($studentIds === []) {
            throw new InvalidArgumentException('Pilih minimal satu siswa yang dikunjungi.');
        }

        $location = AttendanceRules::text($input['location'] ?? '');
        if (mb_strlen($location) > 150) {
            throw new InvalidArgumentException('Lokasi atau instansi maksimal 150 karakter.');
        }

        $summary = AttendanceRules::text($input['summary'] ?? '');
        if (mb_strlen($summary) < 10 || mb_strlen($summary) > 3000) {
            throw new InvalidArgumentException('Agenda dan hasil kunjungan wajib diisi antara 10 hingga 3000 karakter.');
        }

        $followUp = AttendanceRules::text($input['follow_up'] ?? '');
        if (mb_strlen($followUp) > 2000) {
            throw new InvalidArgumentException('Tindak lanjut atau rekomendasi maksimal 2000 karakter.');
        }

        return [
            'visit_date' => $visitDate,
            'supervisor_id' => $supervisorId,
            'student_ids' => $studentIds,
            'location' => $location !== '' ? $location : null,
            'summary' => $summary,
            'follow_up' => $followUp !== '' ? $followUp : null,
        ];
    }

    /** @return list<int> */
    public static function parseStudentIds(mixed $value): array
    {
        $items = [];
        if (is_array($value)) {
            $items = $value;
        } elseif (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '') {
                return [];
            }
            if (str_starts_with($trimmed, '[')) {
                $decoded = json_decode($trimmed, true);
                if (! is_array($decoded)) {
                    throw new InvalidArgumentException('Format daftar siswa tidak valid.');
                }
                $items = $decoded;
            } else {
                $items = explode(',', $trimmed);
            }
        } elseif (is_int($value)) {
            $items = [$value];
        } else {
            throw new InvalidArgumentException('Format daftar siswa tidak valid.');
        }

        $ids = [];
        foreach ($items as $item) {
            if ((! is_string($item) && ! is_int($item)) || ! preg_match('/^[1-9]\d{0,8}$/D', trim((string) $item))) {
                throw new InvalidArgumentException('ID siswa pada daftar kunjungan tidak valid.');
            }
            $ids[(int) trim((string) $item)] = true;
        }

        $result = array_keys($ids);
        sort($result);
        return $result;
    }

    public static function normalizeFeedback(mixed $value, bool $required): ?string
    {
        $text = AttendanceRules::text($value ?? '');
        if (mb_strlen($text) > 2000) {
            throw new InvalidArgumentException('Tanggapan atau catatan revisi maksimal 2000 karakter.');
        }
        if ($required && $text === '') {
            throw new InvalidArgumentException('Catatan revisi wajib diisi.');
        }
        return $text !== '' ? $text : null;
    }

    /** @return array{label: string, icon: string, modifier: string} */
    public static function statusMeta(string $status): array
    {
        return match ($status) {
            'pending_supervisor' => ['label' => 'Menunggu Pembimbing', 'icon' => 'schedule', 'modifier' => 'pending'],
            'revision' => ['label' => 'Perlu Revisi', 'icon' => 'edit_note', 'modifier' => 'revision'],
            'completed' => ['label' => 'Sah / Selesai', 'icon' => 'verified', 'modifier' => 'approved'],
            default => ['label' => 'Draf', 'icon' => 'draft', 'modifier' => 'missing'],
        };
    }

    public static function canTeacherEdit(array $visit, int $teacherId): bool
    {
        return (int) ($visit['teacher_id'] ?? 0) === $teacherId
            && in_array((string) ($visit['status'] ?? ''), ['draft', 'revision', 'pending_supervisor'], true);
    }

    public static function canTeacherDelete(array $visit, int $teacherId): bool
    {
        return (int) ($visit['teacher_id'] ?? 0) === $teacherId
            && (string) ($visit['status'] ?? '') === 'draft';
    }

    public static function canTeacherSign(array $visit, int $teacherId): bool
    {
        return (int) ($visit['teacher_id'] ?? 0) === $teacherId
            && in_array((string) ($visit['status'] ?? ''), ['draft', 'revision'], true)
            && empty($visit['teacher_signature_valid']);
    }

    public static function canSupervisorSign(array $visit, int $supervisorId): bool
    {
        return (int) ($visit['supervisor_id'] ?? 0) === $supervisorId
            && (string) ($visit['status'] ?? '') === 'pending_supervisor'
            && ! empty($visit['teacher_signature_valid'])
            && empty($visit['supervisor_signature_valid']);
    }

    public static function canSupervisorRequestRevision(array $visit, int $supervisorId): bool
    {
        return (int) ($visit['supervisor_id'] ?? 0) === $supervisorId
            && (string) ($visit['status'] ?? '') === 'pending_supervisor';
    }

    public static function actionLabel(string $action): string
    {
        return match ($action) {
            'created' => 'Diterbitkan',
            'updated' => 'Diperbarui',
            'signed_teacher' => 'Ditandatangani Guru',
            'signed_supervisor' => 'Disahkan Pembimbing PKL',
            'revision_requested' => 'Diminta Revisi',
            default => $action,
        };
    }
}
