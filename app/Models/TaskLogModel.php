<?php

namespace App\Models;

use CodeIgniter\Model;

class TaskLogModel extends Model
{
    protected $table          = 'task_logs';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useSoftDeletes = false;
    protected $useTimestamps  = false;
    protected $allowedFields  = [
        'task_id',
        'task_owner_id',
        'task_title',
        'actor_id',
        'action',
        'old_status',
        'new_status',
        'note',
        'ip_address',
        'created_at',
    ];

    public function record(
        int $taskId,
        ?int $actorId,
        string $action,
        ?string $oldStatus,
        string $newStatus,
        ?string $note,
        ?string $ipAddress,
        ?int $taskOwnerId = null,
        ?string $taskTitle = null
    ): void {
        $payload = [
            'task_id'    => $taskId,
            'actor_id'   => $actorId,
            'action'     => $action,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'note'       => $note,
            'ip_address' => $ipAddress,
            'created_at' => date('Y-m-d H:i:s'),
        ];
        if ($taskOwnerId !== null) {
            $payload['task_owner_id'] = $taskOwnerId;
        }
        if ($taskTitle !== null) {
            $payload['task_title'] = mb_substr($taskTitle, 0, 150);
        }

        $this->insert($payload);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function historyForTask(int $taskId): array
    {
        return $this->db->table($this->table . ' l')
            ->select('l.id, l.action, l.old_status, l.new_status, l.note, l.created_at, u.name AS actor_name')
            ->join('users u', 'u.id = l.actor_id', 'left')
            ->where('l.task_id', $taskId)
            ->orderBy('l.created_at', 'ASC')
            ->orderBy('l.id', 'ASC')
            ->get()
            ->getResultArray();
    }
}
