<?php

namespace App\Libraries;

/** Validation for administrator announcements. */
final class AnnouncementRules
{
    /**
     * @return array{errors: array<string, string>, data: array{title: string, body: string, is_active: int}}
     */
    public static function validate(array $input): array
    {
        $errors = [];

        $title = trim((string) ($input['title'] ?? ''));
        if ($title === '') {
            $errors['title'] = 'Judul pengumuman wajib diisi.';
        } elseif (mb_strlen($title) < 3) {
            $errors['title'] = 'Judul pengumuman minimal 3 karakter.';
        } elseif (mb_strlen($title) > 150) {
            $errors['title'] = 'Judul pengumuman maksimal 150 karakter.';
        }

        $body = trim((string) ($input['body'] ?? ''));
        if ($body === '') {
            $errors['body'] = 'Isi pengumuman wajib diisi.';
        } elseif (mb_strlen($body) < 5) {
            $errors['body'] = 'Isi pengumuman minimal 5 karakter.';
        } elseif (mb_strlen($body) > 2000) {
            $errors['body'] = 'Isi pengumuman maksimal 2000 karakter.';
        }

        $isActiveRaw = $input['is_active'] ?? '1';
        $isActive = in_array(strtolower(trim((string) $isActiveRaw)), ['1', 'true', 'yes', 'on'], true) ? 1 : 0;

        return [
            'errors' => $errors,
            'data'   => ['title' => $title, 'body' => $body, 'is_active' => $isActive],
        ];
    }
}
