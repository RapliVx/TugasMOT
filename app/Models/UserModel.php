<?php

namespace App\Models;

use CodeIgniter\Model;

class UserModel extends Model
{
    protected $table            = 'users';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';
    protected $allowedFields    = [
        'name',
        'username',
        'email',
        'password_hash',
        'role',
        'is_active',
        'last_login_at',
    ];

    public function findForLogin(string $identifier): ?array
    {
        $normalized = mb_strtolower(trim($identifier));
        if ($normalized === '') {
            return null;
        }

        $hasUsername = $this->db->fieldExists('username', $this->table);
        $escaped     = $this->db->escape($normalized);

        $builder = $this->db->table($this->table)
            ->where('is_active', 1)
            ->groupStart()
            ->where('LOWER(email)', $normalized);

        if ($hasUsername) {
            $builder->orWhere('LOWER(username)', $normalized);
        }

        $builder->orWhere('LOWER(name)', $normalized)
            ->groupEnd();

        if ($hasUsername) {
            $builder->orderBy(
                "CASE WHEN LOWER(email) = {$escaped} THEN 0 WHEN LOWER(username) = {$escaped} THEN 1 ELSE 2 END",
                '',
                false
            );
        } else {
            $builder->orderBy(
                "CASE WHEN LOWER(email) = {$escaped} THEN 0 ELSE 1 END",
                '',
                false
            );
        }

        $row = $builder->limit(1)->get()->getRowArray();

        return is_array($row) ? $row : null;
    }

    public function findActiveById(int $id): ?array
    {
        $row = $this->where('id', $id)
            ->where('is_active', 1)
            ->first();

        return is_array($row) ? $row : null;
    }

    public function findActiveMembers(): array
    {
        $ids = \App\Libraries\PklAccess::studentIds();
        return $this->select('id, name, email')->whereIn('id', $ids === [] ? [0] : $ids)
            ->where('role', 'student')
            ->where('is_active', 1)
            ->orderBy('name', 'ASC')
            ->findAll();
    }

    public function touchLastLogin(int $id): void
    {
        $this->db->table($this->table)
            ->where('id', $id)
            ->update([
                'last_login_at' => date('Y-m-d H:i:s'),
                'updated_at'    => date('Y-m-d H:i:s'),
            ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listForAdmin(?string $search = null, ?string $role = null, ?int $active = null): array
    {
        $builder = $this->db->table($this->table . ' u')
            ->select('u.id, u.name, u.username, u.email, u.role, u.teacher_id, u.supervisor_id, u.is_coordinator, u.is_active, u.last_login_at, u.created_at,
                (SELECT COUNT(*) FROM tasks t WHERE t.user_id = u.id) AS task_count,
                (SELECT COUNT(*) FROM attendances a WHERE a.user_id = u.id) AS attendance_count');

        if ($search !== null && $search !== '') {
            $like = $this->db->escapeLikeString($search);
            $builder->groupStart()
                ->like('u.name', $like, 'both', true, true)
                ->orLike('u.username', $like, 'both', true, true)
                ->orLike('u.email', $like, 'both', true, true)
                ->groupEnd();
        }
        if ($role !== null && in_array($role, ['teacher', 'supervisor', 'student'], true)) {
            $builder->where('u.role', $role);
        }
        if ($active !== null) {
            $builder->where('u.is_active', $active);
        }

        return $builder->orderBy('u.is_active', 'DESC')
            ->orderBy('u.role', 'ASC')
            ->orderBy('u.name', 'ASC')
            ->orderBy('u.id', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function findWithStats(int $id): ?array
    {
        $row = $this->db->table($this->table . ' u')
            ->select('u.id, u.name, u.username, u.email, u.role, u.teacher_id, u.supervisor_id, u.is_coordinator, u.is_active, u.last_login_at, u.created_at, u.updated_at,
                (SELECT COUNT(*) FROM tasks t WHERE t.user_id = u.id) AS task_count,
                (SELECT COUNT(*) FROM attendances a WHERE a.user_id = u.id) AS attendance_count')
            ->where('u.id', $id)
            ->get()
            ->getRowArray();

        return is_array($row) ? $row : null;
    }

    public function usernameTaken(string $username, ?int $exceptId = null): bool
    {
        $builder = $this->db->table($this->table)->where('LOWER(username)', mb_strtolower($username));
        if ($exceptId !== null) {
            $builder->where('id !=', $exceptId);
        }

        return $builder->countAllResults() > 0;
    }

    public function emailTaken(string $email, ?int $exceptId = null): bool
    {
        $builder = $this->db->table($this->table)->where('LOWER(email)', mb_strtolower($email));
        if ($exceptId !== null) {
            $builder->where('id !=', $exceptId);
        }

        return $builder->countAllResults() > 0;
    }

    public function countActiveAdmins(?int $exceptId = null): int
    {
        $builder = $this->db->table($this->table)->where('is_coordinator', 1)->whereIn('role', ['teacher', 'supervisor'])->where('is_active', 1);
        if ($exceptId !== null) {
            $builder->where('id !=', $exceptId);
        }

        return $builder->countAllResults();
    }

    public function bumpAuthVersion(int $id): void
    {
        $this->db->query('UPDATE `users` SET `auth_version` = `auth_version` + 1, `updated_at` = ? WHERE `id` = ?', [date('Y-m-d H:i:s'), $id]);
    }

    public function getAuthVersion(int $id): int
    {
        $row = $this->db->table($this->table)->select('auth_version')->where('id', $id)->get()->getRowArray();

        return (int) ($row['auth_version'] ?? 0);
    }
}
