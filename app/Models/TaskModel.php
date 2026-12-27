<?php

namespace App\Models;

use CodeIgniter\Model;

class TaskModel extends Model
{
    protected $table          = 'tasks';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useSoftDeletes = false;
    protected $useTimestamps  = true;
    protected $createdField   = 'created_at';
    protected $updatedField   = 'updated_at';

    // Strictly isolate user-editable fields from admin verification columns.
    protected $allowedFields = [
        'title',
        'description',
        'attachment_path',
        'attachment_name',
        'attachment_mime',
        'completed_at',
    ];

    public function createForUser(int $userId, array $data): int
    {
        $now = date('Y-m-d H:i:s');

        $this->db->table($this->table)->insert([
            'user_id'         => $userId,
            'title'           => $data['title'],
            'description'     => $data['description'],
            'attachment_path' => $data['attachment_path'] ?? null,
            'attachment_name' => $data['attachment_name'] ?? null,
            'attachment_mime' => $data['attachment_mime'] ?? null,
            'completed_at'    => $data['completed_at'],
            'status'          => 'pending',
            'created_at'      => $now,
            'updated_at'      => $now,
        ]);

        return (int) $this->db->insertID();
    }

    public function updateForUser(int $taskId, int $userId, array $data, bool $resetToPending = false): bool
    {
        $payload = [
            'title'        => $data['title'],
            'description'  => $data['description'],
            'completed_at' => $data['completed_at'],
            'updated_at'   => date('Y-m-d H:i:s'),
        ];

        if (array_key_exists('attachment_path', $data)) {
            $payload['attachment_path'] = $data['attachment_path'];
            $payload['attachment_name'] = $data['attachment_name'];
            $payload['attachment_mime'] = $data['attachment_mime'];
        }

        if ($resetToPending) {
            $payload['status']      = 'pending';
            $payload['verified_by'] = null;
            $payload['verified_at'] = null;
        }

        $this->db->table($this->table)
            ->where('id', $taskId)
            ->where('user_id', $userId)
            ->whereIn('status', ['pending', 'revision'])
            ->update($payload);

        return $this->db->affectedRows() === 1;
    }

    public function verifyByAdmin(int $taskId, int $adminId, string $status, ?string $adminNote): bool
    {
        $now = date('Y-m-d H:i:s');

        return $this->db->table($this->table)
            ->where('id', $taskId)
            ->update([
                'status'      => $status,
                'admin_note'  => $adminNote,
                'verified_by' => $adminId,
                'verified_at' => $now,
                'updated_at'  => $now,
            ]);
    }

    public function deleteOwnedPending(int $taskId, int $userId): bool
    {
        $this->db->table($this->table)
            ->where('id', $taskId)
            ->where('user_id', $userId)
            ->where('status', 'pending')
            ->delete();

        return $this->db->affectedRows() > 0;
    }

    public function deleteByAdmin(int $taskId): bool
    {
        $this->db->table($this->table)
            ->where('id', $taskId)
            ->delete();

        return $this->db->affectedRows() > 0;
    }

    public function findOwnedTask(int $taskId, int $userId): ?array
    {
        $row = $this->select('tasks.*, verifier.name AS verifier_name')
            ->join('users AS verifier', 'verifier.id = tasks.verified_by', 'left')
            ->where('tasks.id', $taskId)
            ->where('tasks.user_id', $userId)
            ->first();

        return is_array($row) ? $row : null;
    }

    public function getForUser(int $userId, ?string $status = null, ?string $search = null): array
    {
        $builder = $this->select('tasks.*, verifier.name AS verifier_name')
            ->join('users AS verifier', 'verifier.id = tasks.verified_by', 'left')
            ->where('tasks.user_id', $userId);

        if ($status !== null && in_array($status, ['pending', 'approved', 'revision'], true)) {
            $builder->where('tasks.status', $status);
        }

        if ($search !== null && $search !== '') {
            $like = $this->db->escapeLikeString($search);
            $builder->groupStart()
                ->like('tasks.title', $like, 'both', true, true)
                ->orLike('tasks.description', $like, 'both', true, true)
                ->groupEnd();
        }

        return $builder->orderBy('tasks.completed_at', 'DESC')
            ->orderBy('tasks.id', 'DESC')
            ->findAll();
    }

    public function getStatusSummaryForUser(int $userId): array
    {
        $rows = \App\Libraries\PklAccess::scope($this->db->table($this->table), 'user_id')
            ->select('status, COUNT(*) AS total')
            ->where('user_id', $userId)
            ->groupBy('status')
            ->get()
            ->getResultArray();

        $summary = [
            'all'      => 0,
            'pending'  => 0,
            'approved' => 0,
            'revision' => 0,
        ];

        foreach ($rows as $row) {
            $status = $row['status'] ?? '';
            $count  = (int) ($row['total'] ?? 0);
            if (array_key_exists($status, $summary)) {
                $summary[$status] = $count;
                $summary['all'] += $count;
            }
        }

        return $summary;
    }

    public function getForAdminMonitor(array $filters): array
    {
        $builder = $this->db->table($this->table)
            ->select('tasks.*, member.name AS member_name, member.email AS member_email, verifier.name AS verifier_name')
            ->join('users AS member', 'member.id = tasks.user_id', 'inner')
            ->join('users AS verifier', 'verifier.id = tasks.verified_by', 'left');

        \App\Libraries\PklAccess::scope($builder, 'tasks.user_id');

        if (! empty($filters['status']) && in_array($filters['status'], ['pending', 'approved', 'revision'], true)) {
            $builder->where('tasks.status', $filters['status']);
        }

        if (! empty($filters['user_id'])) {
            $builder->where('tasks.user_id', (int) $filters['user_id']);
        }

        if (! empty($filters['date_from'])) {
            $builder->where('tasks.completed_at >=', $filters['date_from'] . ' 00:00:00');
        }

        if (! empty($filters['date_to'])) {
            $builder->where('tasks.completed_at <=', $filters['date_to'] . ' 23:59:59');
        }

        if (! empty($filters['search'])) {
            $like = $this->db->escapeLikeString((string) $filters['search']);
            $builder->groupStart()
                ->like('tasks.title', $like, 'both', true, true)
                ->orLike('tasks.description', $like, 'both', true, true)
                ->orLike('member.name', $like, 'both', true, true)
                ->groupEnd();
        }

        return $builder->orderBy('tasks.completed_at', 'DESC')
            ->orderBy('tasks.id', 'DESC')
            ->get()
            ->getResultArray();
    }

    public function getAdminKpi(): array
    {
        $todayStart = date('Y-m-d 00:00:00');
        $todayEnd   = date('Y-m-d 23:59:59');

        $todayCount = (int) \App\Libraries\PklAccess::scope($this->db->table($this->table), 'user_id')
            ->where('completed_at >=', $todayStart)
            ->where('completed_at <=', $todayEnd)
            ->countAllResults();

        $rows = \App\Libraries\PklAccess::scope($this->db->table($this->table), 'user_id')
            ->select('status, COUNT(*) AS total')
            ->groupBy('status')
            ->get()
            ->getResultArray();

        $kpi = [
            'today'    => $todayCount,
            'pending'  => 0,
            'approved' => 0,
            'revision' => 0,
        ];

        foreach ($rows as $row) {
            $status = $row['status'] ?? '';
            if (array_key_exists($status, $kpi)) {
                $kpi[$status] = (int) ($row['total'] ?? 0);
            }
        }

        return $kpi;
    }

    public function getAdminProfileStats(int $adminId): array
    {
        $verifiedByMe = (int) $this->db->table($this->table)
            ->where('verified_by', $adminId)
            ->countAllResults();

        $pendingQueue = (int) \App\Libraries\PklAccess::scope($this->db->table($this->table), 'user_id')
            ->where('status', 'pending')
            ->countAllResults();

        $totalTasks = (int) \App\Libraries\PklAccess::scope($this->db->table($this->table), 'user_id')->countAllResults();

        return [
            'verified_by_me' => $verifiedByMe,
            'pending_queue'  => $pendingQueue,
            'total_tasks'    => $totalTasks,
        ];
    }
}
