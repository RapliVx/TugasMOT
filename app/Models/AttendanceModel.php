<?php

namespace App\Models;

use App\Libraries\AttendanceRules;
use CodeIgniter\Model;
use RuntimeException;
use Throwable;

class AttendanceModel extends Model
{
    protected $table = 'attendances';
    protected $returnType = 'array';

    public function getEntry(int $id): ?array
    {
        return $this->db->table($this->table)->select('attendances.*, users.name AS member_name')
            ->join('users', 'users.id = attendances.user_id')->where('attendances.id', $id)->get()->getRowArray();
    }

    public function history(int $id): array
    {
        $rows = $this->db->table('attendance_logs')->select('attendance_logs.*, users.name AS actor_name')
            ->join('users', 'users.id = attendance_logs.actor_id')->where('attendance_id', $id)->orderBy('attendance_logs.id', 'ASC')->get()->getResultArray();
        foreach ($rows as &$row) {
            $row['before_data'] = $row['before_data'] === null ? null : json_decode($row['before_data'], true, 512, JSON_THROW_ON_ERROR);
            $row['after_data'] = json_decode($row['after_data'], true, 512, JSON_THROW_ON_ERROR);
        }
        return $rows;
    }

    public function createEntry(int $userId, int $actorId, array $data, bool $admin): array
    {
        if (! $admin && $userId !== $actorId) {
            throw new RuntimeException('Tidak dapat mengisi absensi anggota lain.', 422);
        }
        return $this->write(fn (): array => $this->insertEntry($userId, $actorId, $data, $admin));
    }

    /** All rows and their audit snapshots commit together. Existing records are never overwritten. */
    public function importEntries(array $rows, int $actorId): array
    {
        return $this->write(function () use ($rows, $actorId): array {
            foreach ($rows as $row) {
                $this->insertEntry($row['user_id'], $actorId, $row['data'], true);
            }
            return ['imported' => count($rows)];
        });
    }

    private function insertEntry(int $userId, int $actorId, array $data, bool $admin): array
    {
        $member = $this->db->table('users')->where('id', $userId)->where('role', 'user')->where('is_active', 1)->get()->getRowArray();
        if ($member === null) {
            throw new RuntimeException('Pilih anggota aktif untuk absensi baru.', 422);
        }
        // Only normalized editable fields can enter storage; ownership/reviewer/version are server-owned.
        $payload = $this->editable($data);
        if (! $admin) {
            $payload['status'] = 'pending';
            $payload['admin_note'] = null;
        }
        $now = AttendanceRules::now()->format('Y-m-d H:i:s');
        $payload += ['user_id' => $userId, 'created_by' => $actorId, 'version' => 1, 'created_at' => $now, 'updated_at' => $now];
        $payload['reviewed_by'] = $payload['status'] === 'pending' ? null : $actorId;
        $payload['reviewed_at'] = $payload['status'] === 'pending' ? null : $now;
        if (! $this->db->table($this->table)->insert($payload)) {
            $this->databaseFailure();
        }
        $id = (int) $this->db->insertID();
        $after = $this->getEntry($id);
        $this->audit($id, $actorId, 'created', null, $after, $now);
        return $after;
    }

    public function updateEntry(int $id, int $actorId, int $version, array $data): array
    {
        return $this->write(function () use ($id, $actorId, $version, $data): array {
            $before = $this->getEntry($id);
            if ($before === null) {
                throw new RuntimeException('Absensi tidak ditemukan.', 404);
            }
            $now = AttendanceRules::now()->format('Y-m-d H:i:s');
            $payload = $this->editable($data);
            $payload += ['version' => $version + 1, 'updated_at' => $now];
            $payload['reviewed_by'] = $payload['status'] === 'pending' ? null : $actorId;
            $payload['reviewed_at'] = $payload['status'] === 'pending' ? null : $now;
            if (! $this->db->table($this->table)->where('id', $id)->where('version', $version)->update($payload)) {
                $this->databaseFailure();
            }
            if ($this->db->affectedRows() !== 1) {
                throw new RuntimeException('Absensi sudah diubah pengurus lain. Muat ulang halaman.', 409);
            }
            $after = $this->getEntry($id);
            $this->audit($id, $actorId, 'updated', $before, $after, $now);
            return $after;
        });
    }

    private function editable(array $data): array
    {
        return array_intersect_key($data, array_flip(['attendance_date', 'type', 'status', 'check_in_at', 'reason', 'admin_note']));
    }

    private function audit(int $id, int $actor, string $action, ?array $before, array $after, string $now): void
    {
        // Exclude joined display names and all unrelated account/session fields from snapshots.
        $fields = array_flip(['id', 'user_id', 'attendance_date', 'type', 'status', 'check_in_at', 'reason', 'admin_note', 'created_by', 'reviewed_by', 'reviewed_at', 'version', 'created_at', 'updated_at']);
        if (! $this->db->table('attendance_logs')->insert([
            'attendance_id' => $id, 'actor_id' => $actor, 'action' => $action,
            'before_data' => $before === null ? null : json_encode(array_intersect_key($before, $fields), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'after_data' => json_encode(array_intersect_key($after, $fields), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'created_at' => $now,
        ])) {
            $this->databaseFailure();
        }
    }

    private function databaseFailure(): never
    {
        $error = $this->db->error();
        $code = (int) $error['code'];
        if (in_array($code, [1020, 1205, 1213], true)) {
            throw new RuntimeException('Absensi berubah saat diproses. Muat ulang halaman sebelum mencoba lagi.', 409);
        }
        throw new RuntimeException('Gagal menyimpan absensi.', $code === 1062 ? 409 : 500);
    }

    private function write(callable $operation): array
    {
        $this->db->resetTransStatus();
        $this->db->transBegin();
        try {
            $result = $operation();
            if (! $this->db->transStatus()) {
                $this->databaseFailure();
            }
            if (! $this->db->transCommit()) {
                throw new RuntimeException('Gagal menyimpan absensi.', 500);
            }
            return $result;
        } catch (Throwable $exception) {
            $code = (int) ($this->db->error()['code'] ?? 0);
            $this->db->transRollback();
            $this->db->resetTransStatus();
            if (in_array($code, [1020, 1205, 1213], true) || in_array((int) $exception->getCode(), [1020, 1205, 1213], true)) {
                throw new RuntimeException('Absensi berubah saat diproses. Muat ulang halaman sebelum mencoba lagi.', 409, $exception);
            }
            if ($code === 1062 || (int) $exception->getCode() === 1062) {
                throw new RuntimeException('Anggota sudah memiliki absensi pada tanggal tersebut.', 409, $exception);
            }
            if ($exception instanceof RuntimeException && in_array($exception->getCode(), [404, 409, 422, 500], true)) {
                throw $exception;
            }
            log_message('error', 'Attendance transaction failed: {message}', ['message' => $exception->getMessage()]);
            throw new RuntimeException('Gagal menyimpan absensi. Silakan coba lagi.', 500, $exception);
        }
    }
}
