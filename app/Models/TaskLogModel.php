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
        ?string $ipAddress
    ): void {
        $this->insert([
            'task_id'    => $taskId,
            'actor_id'   => $actorId,
            'action'     => $action,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'note'       => $note,
            'ip_address' => $ipAddress,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }
}
