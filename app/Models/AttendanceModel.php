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
        $entry = $this->db->table($this->table)->select('attendances.*, users.name AS member_name')
            ->join('users', 'users.id = attendances.user_id')->where('attendances.id', $id)->get()->getRowArray();
        return $entry === null ? null : $this->withSignature($entry);
    }

    /** Active signatures of several attendance rows in one query. */
    public function withSignatures(array $entries): array
    {
        $ids = array_values(array_unique(array_filter(array_map(static fn ($e) => (int) ($e['id'] ?? 0), $entries))));
        if ($ids === [] || ! $this->db->tableExists('attendance_signatures')) {
            return array_map(fn (array $e) => $this->withSignature($e), $entries);
        }
        $rows = $this->db->table('attendance_signatures s')
            ->select('s.id, s.attendance_id, s.attendance_version, s.signer_name, s.signed_at')
            ->join('attendances a', 'a.id = s.attendance_id AND a.version = s.attendance_version')
            ->whereIn('s.attendance_id', $ids)->get()->getResultArray();
        $byAttendance = [];
        foreach ($rows as $row) {
            $byAttendance[(int) $row['attendance_id']] = $row;
        }
        foreach ($entries as &$entry) {
            $signature = $entry['id'] ? ($byAttendance[(int) $entry['id']] ?? null) : null;
            $entry = array_merge($entry, [
                'signature_id' => $signature === null ? null : (int) $signature['id'],
                'signature_valid' => $signature !== null,
                'signature_url' => $signature === null ? null : '/files/attendance-signature/' . $signature['id'],
                'signed_by_name' => $signature['signer_name'] ?? null,
                'signed_at' => $signature['signed_at'] ?? null,
            ]);
        }
        return $entries;
    }

    /** Only a signature of the current immutable attendance revision is active. */
    public function withSignature(array $entry): array
    {
        $signature = null;
        if (! empty($entry['id']) && $this->db->tableExists('attendance_signatures')) {
            $signature = $this->db->table('attendance_signatures')
                ->select('id, signer_name, signed_at')
                ->where('attendance_id', (int) $entry['id'])
                ->where('attendance_version', (int) $entry['version'])
                ->get()->getRowArray();
        }
        return array_merge($entry, [
            'signature_id' => $signature === null ? null : (int) $signature['id'],
            'signature_valid' => $signature !== null,
            'signature_url' => $signature === null ? null : '/files/attendance-signature/' . $signature['id'],
            'signed_by_name' => $signature['signer_name'] ?? null,
            'signed_at' => $signature['signed_at'] ?? null,
        ]);
    }

    private function lockEntry(int $id): ?array
    {
        $row = $this->db->query('SELECT * FROM ' . $this->table . ' WHERE id = ? FOR UPDATE', [$id])->getRowArray();
        return $row === null ? null : $this->withSignature($row);
    }

    /** Explicit per-record approval/signing; record, image and audit commit atomically. */
    public function signEntry(int $id, int $actorId, int $version, string $png): array
    {
        return $this->write(function () use ($id, $actorId, $version, $png): array {
            $before = $this->lockEntry($id);
            if ($before === null) {
                throw new RuntimeException('Absensi tidak ditemukan.', 404);
            }
            // Lock the student assignment and signer so reassignment/deactivation cannot race approval.
            $student = $this->db->query('SELECT id, supervisor_id FROM users WHERE id = ? FOR UPDATE', [$before['user_id']])->getRowArray();
            $actor = $this->db->query('SELECT id, name, role, is_active FROM users WHERE id = ? FOR UPDATE', [$actorId])->getRowArray();
            if ($actor === null || ! (int) $actor['is_active'] || $actor['role'] !== 'supervisor' || (int) ($student['supervisor_id'] ?? 0) !== $actorId) {
                throw new RuntimeException('Hanya pembimbing PKL yang ditugaskan dapat menandatangani absensi.', 403);
            }
            if ((int) $before['version'] !== $version || $before['signature_valid']) {
                throw new RuntimeException('Absensi berubah atau sudah ditandatangani. Muat ulang catatan.', 409);
            }
            if (! AttendanceRules::canSign($before)) {
                throw new RuntimeException('Putuskan pengajuan izin sebelum membubuhkan tanda tangan.', 422);
            }
            $now = AttendanceRules::now()->format('Y-m-d H:i:s');
            // Paraf never approves: only an approved record or a pending present is signable.
            $payload = ['version' => $version + 1, 'updated_at' => $now];
            if ($before['status'] === 'pending' && $before['type'] === 'present') {
                $payload += ['status' => 'approved', 'reviewed_by' => $actorId, 'reviewed_at' => $now];
            }
            if (! $this->db->table($this->table)->where('id', $id)->where('version', $version)->update($payload)) {
                $this->databaseFailure();
            }
            if ($this->db->affectedRows() !== 1) {
                throw new RuntimeException('Absensi berubah. Muat ulang sebelum menandatangani.', 409);
            }
            $after = $this->getEntry($id);
            $snapshot = array_intersect_key($after, array_flip(['id', 'user_id', 'attendance_date', 'type', 'status', 'check_in_at', 'reason', 'admin_note', 'version']));
            if (! $this->db->table('attendance_signatures')->insert([
                'attendance_id' => $id, 'signer_id' => $actorId, 'signer_name' => $actor['name'],
                'signed_at' => $now, 'attendance_version' => $version + 1,
                'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'signature_png' => $png,
            ])) {
                $this->databaseFailure();
            }
            $after = $this->getEntry($id);
            $this->audit($id, $actorId, 'signed', $before, $after, $now);
            return $after;
        });
    }

    /**
     * Explicit multi-select paraf. Every record still runs signEntry() with its own
     * transaction, snapshot, and audit row. A changed, already-signed, or undecided item is
     * reported in failed[] instead of aborting the rest of the selection.
     *
     * @param array<int, array{id: int, version: int}> $items
     * @return array{signed: list<array<string, mixed>>, failed: list<array<string, mixed>>}
     */
    public function signEntries(array $items, int $actorId, string $png): array
    {
        $signed = [];
        $failed = [];
        foreach ($items as $item) {
            try {
                $signed[] = $this->signEntry((int) $item['id'], $actorId, (int) $item['version'], $png);
            } catch (RuntimeException $exception) {
                if (! in_array((int) $exception->getCode(), [403, 404, 409, 422], true)) {
                    throw $exception;
                }
                $failed[] = [
                    'id' => (int) $item['id'],
                    'code' => (int) $exception->getCode(),
                    'message' => $exception->getMessage(),
                ];
            }
        }
        return ['signed' => $signed, 'failed' => $failed];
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

    /** All rows and their audit snapshots commit together; matching member/date rows are updated. */
    public function importEntries(array $rows, int $actorId): array
    {
        return $this->write(function () use ($rows, $actorId): array {
            $imported = 0;
            $updated = 0;
            foreach ($rows as $row) {
                $existingId = isset($row['existing_id']) ? (int) $row['existing_id'] : 0;
                if ($existingId > 0) {
                    $this->updateImportedEntry($existingId, (int) $row['user_id'], $actorId, $row['data']);
                    $updated++;
                } else {
                    $this->insertEntry($row['user_id'], $actorId, $row['data'], true);
                    $imported++;
                }
            }
            return ['imported' => $imported, 'updated' => $updated];
        });
    }

    private function updateImportedEntry(int $id, int $userId, int $actorId, array $data): void
    {
        $before = $this->db->query('SELECT * FROM ' . $this->table . ' WHERE id = ? FOR UPDATE', [$id])->getRowArray();
        if ($before === null || (int) $before['user_id'] !== $userId || $before['attendance_date'] !== $data['attendance_date']) {
            throw new RuntimeException('Absensi yang akan diperbarui berubah. Validasi ulang CSV.', 409);
        }
        $now = AttendanceRules::now()->format('Y-m-d H:i:s');
        $payload = $this->editable($data);
        if (($payload['admin_note'] ?? null) === null || $payload['admin_note'] === '') {
            $payload['admin_note'] = 'Diperbarui melalui impor CSV.';
        }
        $payload += ['version' => (int) $before['version'] + 1, 'updated_at' => $now];
        $payload['reviewed_by'] = $payload['status'] === 'pending' ? null : $actorId;
        $payload['reviewed_at'] = $payload['status'] === 'pending' ? null : $now;
        if (! $this->db->table($this->table)->where('id', $id)->where('version', (int) $before['version'])->update($payload)) {
            $this->databaseFailure();
        }
        if ($this->db->affectedRows() !== 1) {
            throw new RuntimeException('Absensi berubah saat diproses. Muat ulang halaman sebelum mencoba lagi.', 409);
        }
        $after = $this->getEntry($id);
        $this->audit($id, $actorId, 'updated', $this->withSignature($before), $after, $now);
    }

    private function insertEntry(int $userId, int $actorId, array $data, bool $admin): array
    {
        $member = $this->db->table('users')->where('id', $userId)->where('role', 'student')->where('is_active', 1)->get()->getRowArray();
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
            $before = $this->lockEntry($id);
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
        $fields = array_flip(['id', 'user_id', 'attendance_date', 'type', 'status', 'check_in_at', 'reason', 'admin_note', 'created_by', 'reviewed_by', 'reviewed_at', 'version', 'created_at', 'updated_at', 'signature_id', 'signed_by_name', 'signed_at']);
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
            if ($exception instanceof RuntimeException && in_array($exception->getCode(), [403, 404, 409, 422, 500], true)) {
                throw $exception;
            }
            log_message('error', 'Attendance transaction failed: {message}', ['message' => $exception->getMessage()]);
            throw new RuntimeException('Gagal menyimpan absensi. Silakan coba lagi.', 500, $exception);
        }
    }
}
