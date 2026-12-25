<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseBuilder;
use Config\Database;
use RuntimeException;

/** Assignment-based authorization. Coordinator is an account-management permission, never a data-scope bypass. */
final class PklAccess
{
    public static function role(?string $role = null): string
    {
        $value = $role ?? (string) session()->get('role');
        return in_array($value, ['student', 'teacher', 'supervisor'], true) ? $value : '';
    }

    public static function actor(): ?array
    {
        $id = (int) session()->get('user_id');
        return $id > 0 ? Database::connect()->table('users')->where('id', $id)->where('is_active', 1)->get()->getRowArray() : null;
    }

    public static function isStaff(): bool { return in_array(self::role(), ['teacher', 'supervisor'], true); }
    public static function isSupervisor(): bool { return self::role() === 'supervisor'; }
    public static function isCoordinator(): bool
    {
        $actor = self::actor();
        return $actor !== null && self::role($actor['role']) !== 'student'
            && (int) ($actor['is_coordinator'] ?? 0) === 1;
    }

    /** @return list<int> */
    public static function studentIds(): array
    {
        $actor = self::actor();
        if ($actor === null) return [];
        $role = self::role($actor['role']);
        if ($role === 'student') return [(int) $actor['id']];
        if (! in_array($role, ['teacher', 'supervisor'], true)) return [];
        $builder = Database::connect()->table('users')->select('id')->whereIn('role', ['student'])
            ->where($role === 'teacher' ? 'teacher_id' : 'supervisor_id', (int) $actor['id']);
        return array_map('intval', array_column($builder->get()->getResultArray(), 'id'));
    }

    public static function scope(BaseBuilder $builder, string $userColumn): BaseBuilder
    {
        $ids = self::studentIds();
        return $ids === [] ? $builder->where('1 = 0', null, false) : $builder->whereIn($userColumn, $ids);
    }

    public static function canViewStudent(int $studentId): bool { return in_array($studentId, self::studentIds(), true); }

    public static function assertStudent(int $studentId, bool $write = false): void
    {
        if (! self::canViewStudent($studentId) || ($write && ! self::isSupervisor())) {
            throw new RuntimeException('Anda tidak berwenang mengakses siswa ini.', 403);
        }
    }

    public static function capabilities(): array
    {
        return ['view_students' => self::isStaff(), 'verify_journal' => self::isSupervisor(),
            'verify_attendance' => self::isSupervisor(), 'sign_attendance' => self::isSupervisor(),
            'manage_users' => self::isCoordinator(), 'manage_settings' => self::isCoordinator(),
            'write_journal' => self::role() === 'student', 'comment' => self::isStaff()];
    }

    public static function label(string $role): string
    {
        return match (self::role($role)) { 'teacher' => 'Guru Pembimbing', 'supervisor' => 'Pembimbing PKL', 'student' => 'Siswa', default => 'Tidak dikenal' };
    }
}
