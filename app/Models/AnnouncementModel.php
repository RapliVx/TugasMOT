<?php

namespace App\Models;

use App\Libraries\AttendanceRules;
use CodeIgniter\Model;
use RuntimeException;

class AnnouncementModel extends Model
{
    protected $table         = 'announcements';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $allowedFields  = ['title', 'body', 'is_active', 'created_by'];

    public function listForAdmin(): array
    {
        return $this->db->table($this->table . ' a')
            ->select('a.*, u.name AS author_name')
            ->join('users u', 'u.id = a.created_by', 'left')
            ->orderBy('a.is_active', 'DESC')
            ->orderBy('a.created_at', 'DESC')
            ->orderBy('a.id', 'DESC')
            ->get()
            ->getResultArray();
    }

    public function listActive(int $limit = 5): array
    {
        return $this->db->table($this->table . ' a')
            ->select('a.id, a.title, a.body, a.created_at, a.updated_at, u.name AS author_name')
            ->join('users u', 'u.id = a.created_by', 'left')
            ->where('a.is_active', 1)
            ->orderBy('a.created_at', 'DESC')
            ->orderBy('a.id', 'DESC')
            ->limit($limit)
            ->get()
            ->getResultArray();
    }

    public function findAnnouncement(int $id): ?array
    {
        $row = $this->db->table($this->table . ' a')
            ->select('a.*, u.name AS author_name')
            ->join('users u', 'u.id = a.created_by', 'left')
            ->where('a.id', $id)
            ->get()
            ->getRowArray();

        return is_array($row) ? $row : null;
    }

    public function createAnnouncement(array $data, int $actorId): array
    {
        $now = AttendanceRules::now()->format('Y-m-d H:i:s');
        $this->db->table($this->table)->insert([
            'title'      => $data['title'],
            'body'       => $data['body'],
            'is_active'  => $data['is_active'],
            'created_by' => $actorId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $this->findAnnouncement((int) $this->db->insertID()) ?? [];
    }

    public function updateAnnouncement(int $id, array $data): array
    {
        if ($this->find($id) === null) {
            throw new RuntimeException('Pengumuman tidak ditemukan.', 404);
        }

        $this->db->table($this->table)->where('id', $id)->update([
            'title'      => $data['title'],
            'body'       => $data['body'],
            'is_active'  => $data['is_active'],
            'updated_at' => AttendanceRules::now()->format('Y-m-d H:i:s'),
        ]);

        return $this->findAnnouncement($id) ?? [];
    }

    public function deleteAnnouncement(int $id): bool
    {
        $this->db->table($this->table)->where('id', $id)->delete();

        return $this->db->affectedRows() > 0;
    }
}
