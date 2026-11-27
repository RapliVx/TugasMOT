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
        return $this->select('id, name, email')
            ->where('role', 'user')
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
}
