<?php

namespace App\Libraries;

use InvalidArgumentException;

/** Shared validation for administrator user management. */
final class UserRules
{
    public const ROLES = ['teacher', 'supervisor', 'student'];
    public const MIN_PASSWORD = 8;
    public const MAX_PASSWORD = 72;

    /**
     * @return array{errors: array<string, string>, data: array{name: string, username: string, email: string, role: string, is_active: int, password: ?string}}
     */
    public static function validate(array $input, bool $requirePassword): array
    {
        $errors = [];

        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '') {
            $errors['name'] = 'Nama akun wajib diisi.';
        } elseif (mb_strlen($name) < 3) {
            $errors['name'] = 'Nama akun minimal 3 karakter.';
        } elseif (mb_strlen($name) > 100) {
            $errors['name'] = 'Nama akun maksimal 100 karakter.';
        }

        $username = self::normalizeUsername((string) ($input['username'] ?? ''));
        if ($username === '') {
            $errors['username'] = 'Username wajib diisi.';
        } elseif (preg_match('/^[a-z0-9][a-z0-9._-]{2,59}$/D', $username) !== 1) {
            $errors['username'] = 'Username 3 sampai 60 karakter, hanya huruf kecil, angka, titik, garis bawah, atau tanda hubung.';
        }

        $email = mb_strtolower(trim((string) ($input['email'] ?? '')));
        if ($email === '') {
            $errors['email'] = 'Email wajib diisi.';
        } elseif (mb_strlen($email) > 150 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Format email tidak valid.';
        }

        $role = trim((string) ($input['role'] ?? 'student'));
        if (! in_array($role, self::ROLES, true)) {
            $errors['role'] = 'Peran akun tidak valid.';
        }

        $assignment = [];
        foreach (['teacher_id', 'supervisor_id'] as $field) {
            $raw = $input[$field] ?? '';
            if ($raw === null || $raw === '') { $assignment[$field] = null; }
            elseif ((! is_string($raw) && ! is_int($raw)) || ! preg_match('/^[1-9]\d{0,8}$/D', (string) $raw)) { $errors[$field] = 'Pembimbing tidak valid.'; $assignment[$field] = null; }
            else { $assignment[$field] = (int) $raw; }
        }
        $coordinator = in_array($input['is_coordinator'] ?? false, [true, 1, '1', 'true', 'on'], true) ? 1 : 0;
        if ($role === 'student' && $coordinator) $errors['is_coordinator'] = 'Siswa tidak dapat menjadi koordinator.';

        $isActiveRaw = $input['is_active'] ?? '1';
        $isActive = in_array(strtolower(trim((string) $isActiveRaw)), ['1', 'true', 'yes', 'on'], true) ? 1 : 0;

        $password = (string) ($input['password'] ?? '');
        if ($requirePassword && $password === '') {
            $errors['password'] = 'Kata sandi wajib diisi untuk akun baru.';
        } elseif ($password !== '' && mb_strlen($password) < self::MIN_PASSWORD) {
            $errors['password'] = 'Kata sandi minimal ' . self::MIN_PASSWORD . ' karakter.';
        } elseif ($password !== '' && mb_strlen($password) > self::MAX_PASSWORD) {
            $errors['password'] = 'Kata sandi maksimal ' . self::MAX_PASSWORD . ' karakter.';
        }

        return [
            'errors' => $errors,
            'data'   => [
                'name'      => $name,
                'username'  => $username,
                'email'     => $email,
                'role'      => $role,
                'teacher_id' => $role === 'student' ? $assignment['teacher_id'] : null,
                'supervisor_id' => $role === 'student' ? $assignment['supervisor_id'] : null,
                'is_coordinator' => $coordinator,
                'is_active' => $isActive,
                'password'  => $password !== '' ? $password : null,
            ],
        ];
    }

    public static function normalizeUsername(string $value): string
    {
        return mb_strtolower(trim($value));
    }

    public static function hashPassword(string $password): string
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;

        return password_hash($password, $algo);
    }

    /**
     * @return array{errors: array<string, string>, data: array{current_password: string, new_password: string}}
     */
    public static function validatePasswordChange(array $input): array
    {
        $errors = [];
        $current = (string) ($input['current_password'] ?? '');
        $new     = (string) ($input['new_password'] ?? '');
        $confirm = (string) ($input['confirm_password'] ?? '');

        if ($current === '') {
            $errors['current_password'] = 'Kata sandi saat ini wajib diisi.';
        }
        if ($new === '') {
            $errors['new_password'] = 'Kata sandi baru wajib diisi.';
        } elseif (mb_strlen($new) < self::MIN_PASSWORD) {
            $errors['new_password'] = 'Kata sandi baru minimal ' . self::MIN_PASSWORD . ' karakter.';
        } elseif (mb_strlen($new) > self::MAX_PASSWORD) {
            $errors['new_password'] = 'Kata sandi baru maksimal ' . self::MAX_PASSWORD . ' karakter.';
        } elseif ($new === $current) {
            $errors['new_password'] = 'Kata sandi baru harus berbeda dari kata sandi saat ini.';
        }
        if ($confirm !== '' && $new !== '' && $confirm !== $new) {
            $errors['confirm_password'] = 'Konfirmasi kata sandi tidak cocok.';
        } elseif ($confirm === '' && $new !== '') {
            $errors['confirm_password'] = 'Konfirmasi kata sandi wajib diisi.';
        }

        return [
            'errors' => $errors,
            'data'   => ['current_password' => $current, 'new_password' => $new],
        ];
    }

    public static function assertValid(array $errors): void
    {
        if ($errors !== []) {
            throw new InvalidArgumentException((string) reset($errors));
        }
    }
}
