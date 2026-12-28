<?php

namespace App\Models;

use App\Libraries\AttendanceRules;
use App\Libraries\VisitRules;
use CodeIgniter\Model;
use RuntimeException;
use Throwable;

class VisitModel extends Model
{
    protected $table = 'pkl_visits';
    protected $returnType = 'array';

    /** @return list<array<string, mixed>> */
    public function assignmentOptionsForTeacher(int $teacherId): array
    {
        $rows = $this->db->table('users s')
            ->select('s.id AS student_id, s.name AS student_name, s.username AS student_username, p.id AS supervisor_id, p.name AS supervisor_name, p.username AS supervisor_username')
            ->join('users p', 'p.id = s.supervisor_id')
            ->where('s.role', 'student')
            ->where('s.is_active', 1)
            ->where('s.teacher_id', $teacherId)
            ->where('p.role', 'supervisor')
            ->where('p.is_active', 1)
            ->orderBy('p.name', 'ASC')
            ->orderBy('s.name', 'ASC')
            ->get()->getResultArray();

        $grouped = [];
        foreach ($rows as $row) {
            $supId = (int) $row['supervisor_id'];
            if (! isset($grouped[$supId])) {
                $grouped[$supId] = [
                    'id' => $supId,
                    'name' => (string) $row['supervisor_name'],
                    'username' => (string) $row['supervisor_username'],
                    'students' => [],
                ];
            }
            $grouped[$supId]['students'][] = [
                'id' => (int) $row['student_id'],
                'name' => (string) $row['student_name'],
                'username' => (string) $row['student_username'],
            ];
        }

        return array_values($grouped);
    }

    public function findDetailed(int $id): ?array
    {
        $row = $this->db->table($this->table . ' v')
            ->select('v.*, t.name AS teacher_name, t.username AS teacher_username, s.name AS supervisor_name, s.username AS supervisor_username')
            ->join('users t', 't.id = v.teacher_id')
            ->join('users s', 's.id = v.supervisor_id')
            ->where('v.id', $id)
            ->get()->getRowArray();

        if ($row === null) {
            return null;
        }

        return $this->hydrateVisits([$row])[0];
    }

    /**
     * @param list<array<string, mixed>> $visits
     * @return list<array<string, mixed>>
     */
    public function hydrateVisits(array $visits): array
    {
        if ($visits === []) {
            return [];
        }

        $ids = array_values(array_unique(array_map(static fn (array $v): int => (int) $v['id'], $visits)));

        $studentRows = $this->db->table('pkl_visit_students vs')
            ->select('vs.visit_id, u.id, u.name, u.username, u.is_active')
            ->join('users u', 'u.id = vs.student_id')
            ->whereIn('vs.visit_id', $ids)
            ->orderBy('u.name', 'ASC')
            ->get()->getResultArray();
        $studentsByVisit = [];
        foreach ($studentRows as $row) {
            $studentsByVisit[(int) $row['visit_id']][] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'username' => (string) $row['username'],
                'is_active' => (int) $row['is_active'],
            ];
        }

        $sigRows = $this->db->table('pkl_visit_signatures sig')
            ->select('sig.id, sig.visit_id, sig.visit_version, sig.signer_role, sig.signer_id, sig.signer_name, sig.signed_at')
            ->join('pkl_visits v', 'v.id = sig.visit_id AND v.version = sig.visit_version')
            ->whereIn('sig.visit_id', $ids)
            ->get()->getResultArray();
        $sigsByVisit = [];
        foreach ($sigRows as $sig) {
            $sigsByVisit[(int) $sig['visit_id']][(string) $sig['signer_role']] = [
                'id' => (int) $sig['id'],
                'signer_id' => (int) $sig['signer_id'],
                'signer_name' => (string) $sig['signer_name'],
                'signed_at' => (string) $sig['signed_at'],
                'url' => '/files/visit-signature/' . (int) $sig['id'],
            ];
        }

        foreach ($visits as &$visit) {
            $visitId = (int) $visit['id'];
            $meta = VisitRules::statusMeta((string) $visit['status']);
            $teacherSig = $sigsByVisit[$visitId]['teacher'] ?? null;
            $supervisorSig = $sigsByVisit[$visitId]['supervisor'] ?? null;

            $visit['id'] = $visitId;
            $visit['teacher_id'] = (int) $visit['teacher_id'];
            $visit['supervisor_id'] = (int) $visit['supervisor_id'];
            $visit['version'] = (int) $visit['version'];
            $visit['students'] = $studentsByVisit[$visitId] ?? [];
            $visit['student_ids'] = array_column($visit['students'], 'id');
            $visit['teacher_signature'] = $teacherSig;
            $visit['supervisor_signature'] = $supervisorSig;
            $visit['teacher_signature_valid'] = $teacherSig !== null;
            $visit['supervisor_signature_valid'] = $supervisorSig !== null;
            $visit['status_label'] = $meta['label'];
            $visit['status_icon'] = $meta['icon'];
            $visit['status_modifier'] = $meta['modifier'];
            $visit['attachment_url'] = ! empty($visit['attachment_path']) ? '/files/visit/' . $visitId : null;
        }
        unset($visit);

        return $visits;
    }

    public function listForActor(int $actorId, string $role, array $filters, int $page, int $perPage = 20): array
    {
        $ownerColumn = $role === 'teacher' ? 'v.teacher_id' : 'v.supervisor_id';
        $actionStatuses = $role === 'teacher' ? ['scheduled', 'draft', 'revision'] : ['pending_supervisor'];
        $pendingOtherStatuses = $role === 'teacher' ? ['pending_supervisor'] : ['scheduled', 'revision'];

        $countsQuery = $this->db->table($this->table . ' v')
            ->select(sprintf(
                "COUNT(*) AS total,
                SUM(CASE WHEN v.status IN (%s) THEN 1 ELSE 0 END) AS action_needed,
                SUM(CASE WHEN v.status IN (%s) THEN 1 ELSE 0 END) AS pending_other,
                SUM(CASE WHEN v.status = 'completed' THEN 1 ELSE 0 END) AS completed",
                "'" . implode("','", $actionStatuses) . "'",
                "'" . implode("','", $pendingOtherStatuses) . "'"
            ), false)
            ->where($ownerColumn, $actorId);
        if ($role === 'supervisor') {
            $countsQuery->where('v.status !=', 'draft');
        }
        $countsRow = $countsQuery->get()->getRowArray();

        $counts = [
            'total' => (int) ($countsRow['total'] ?? 0),
            'action_needed' => (int) ($countsRow['action_needed'] ?? 0),
            'pending_other' => (int) ($countsRow['pending_other'] ?? 0),
            'completed' => (int) ($countsRow['completed'] ?? 0),
        ];

        $builder = $this->db->table($this->table . ' v')
            ->select('v.*, t.name AS teacher_name, t.username AS teacher_username, s.name AS supervisor_name, s.username AS supervisor_username')
            ->join('users t', 't.id = v.teacher_id')
            ->join('users s', 's.id = v.supervisor_id')
            ->where($ownerColumn, $actorId);
        if ($role === 'supervisor') {
            $builder->where('v.status !=', 'draft');
        }

        $status = (string) ($filters['status'] ?? 'all');
        if ($status === 'action_needed') {
            $builder->whereIn('v.status', $actionStatuses);
        } elseif (in_array($status, VisitRules::STATUSES, true)) {
            $builder->where('v.status', $status);
        }

        if (! empty($filters['date_from'])) {
            $builder->where('v.visit_date >=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $builder->where('v.visit_date <=', $filters['date_to']);
        }
        if (! empty($filters['search'])) {
            $search = (string) $filters['search'];
            $builder->groupStart()
                ->like('v.location', $search)
                ->orLike('v.agenda', $search)
                ->orLike('v.summary', $search)
                ->orLike('t.name', $search)
                ->orLike('s.name', $search)
                ->orWhere(
                    'EXISTS (SELECT 1 FROM pkl_visit_students vs INNER JOIN users su ON su.id = vs.student_id WHERE vs.visit_id = v.id AND (su.name LIKE ' . $this->db->escape('%' . $search . '%') . ' OR su.username LIKE ' . $this->db->escape('%' . $search . '%') . '))',
                    null,
                    false
                )
                ->groupEnd();
        }

        $total = (int) (clone $builder)->countAllResults();
        $rows = $total > 0
            ? $builder->orderBy('v.visit_date', 'DESC')->orderBy('v.id', 'DESC')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray()
            : [];

        return [
            'visits' => $this->hydrateVisits($rows),
            'counts' => $counts,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
        ];
    }

    public function createVisit(int $teacherId, array $data, ?array $attachment, ?string $signaturePng): array
    {
        return $this->write(function () use ($teacherId, $data, $attachment, $signaturePng): array {
            $teacher = $this->db->query("SELECT id, name, role, is_active FROM users WHERE id = ? FOR UPDATE", [$teacherId])->getRowArray();
            if ($teacher === null || ! (int) $teacher['is_active'] || $teacher['role'] !== 'teacher') {
                throw new RuntimeException('Hanya guru pembimbing aktif yang dapat menerbitkan kunjungan.', 403);
            }
            $this->assertAssignment($teacherId, (int) $data['supervisor_id'], $data['student_ids']);

            $now = AttendanceRules::now()->format('Y-m-d H:i:s');
            if ($signaturePng !== null && $data['summary'] === null) {
                throw new \InvalidArgumentException('Hasil kunjungan wajib diisi sebelum menandatangani.');
            }
            $status = $signaturePng !== null
                ? 'pending_supervisor'
                : ($data['summary'] !== null ? 'draft' : 'scheduled');
            $payload = [
                'visit_date' => $data['visit_date'],
                'teacher_id' => $teacherId,
                'supervisor_id' => (int) $data['supervisor_id'],
                'location' => $data['location'],
                'agenda' => $data['agenda'],
                'summary' => $data['summary'],
                'follow_up' => $data['follow_up'],
                'supervisor_feedback' => null,
                'attachment_path' => $attachment['path'] ?? null,
                'attachment_name' => $attachment['name'] ?? null,
                'attachment_mime' => $attachment['mime'] ?? null,
                'status' => $status,
                'version' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if (! $this->db->table($this->table)->insert($payload)) {
                $this->databaseFailure();
            }
            $visitId = (int) $this->db->insertID();
            $this->syncStudents($visitId, $data['student_ids']);

            $after = $this->findDetailed($visitId);
            $createNote = $status === 'scheduled'
                ? 'Jadwal kunjungan diterbitkan oleh guru pembimbing.'
                : 'Kunjungan dibuat oleh guru pembimbing.';
            $this->audit($visitId, $teacherId, 'created', null, $after, $createNote, $now);

            if ($signaturePng !== null) {
                $this->insertSignature($visitId, 1, 'teacher', $teacherId, (string) $teacher['name'], $after, $signaturePng, $now);
                $after = $this->findDetailed($visitId);
                $this->audit($visitId, $teacherId, 'signed_teacher', null, $after, 'Ditandatangani saat penerbitan kunjungan.', $now);
            }

            return $after;
        });
    }

    /** @return array{visit: array<string, mixed>, removed_attachment: ?string} */
    public function updateVisit(
        int $id,
        int $teacherId,
        int $version,
        array $data,
        ?array $newAttachment,
        bool $removeAttachment,
        ?string $signaturePng
    ): array {
        return $this->write(function () use ($id, $teacherId, $version, $data, $newAttachment, $removeAttachment, $signaturePng): array {
            $locked = $this->lockVisit($id);
            if ($locked === null) {
                throw new RuntimeException('Kunjungan tidak ditemukan.', 404);
            }
            if ((int) $locked['teacher_id'] !== $teacherId) {
                throw new RuntimeException('Anda tidak berwenang mengubah kunjungan ini.', 403);
            }
            if ((string) $locked['status'] === 'completed') {
                throw new RuntimeException('Kunjungan yang sudah disahkan kedua pihak tidak dapat diubah.', 409);
            }
            if ((int) $locked['version'] !== $version) {
                throw new RuntimeException('Data kunjungan sudah berubah. Muat ulang halaman sebelum menyimpan.', 409);
            }

            $teacher = $this->db->query("SELECT id, name, role, is_active FROM users WHERE id = ? FOR UPDATE", [$teacherId])->getRowArray();
            if ($teacher === null || ! (int) $teacher['is_active'] || $teacher['role'] !== 'teacher') {
                throw new RuntimeException('Hanya guru pembimbing aktif yang dapat mengubah kunjungan.', 403);
            }
            $this->assertAssignment($teacherId, (int) $data['supervisor_id'], $data['student_ids']);

            $before = $this->findDetailed($id);
            $removedAttachment = null;
            $attachmentPath = $locked['attachment_path'];
            $attachmentName = $locked['attachment_name'];
            $attachmentMime = $locked['attachment_mime'];
            if ($newAttachment !== null) {
                $removedAttachment = $attachmentPath;
                $attachmentPath = $newAttachment['path'];
                $attachmentName = $newAttachment['name'];
                $attachmentMime = $newAttachment['mime'];
            } elseif ($removeAttachment && $attachmentPath !== null) {
                $removedAttachment = $attachmentPath;
                $attachmentPath = null;
                $attachmentName = null;
                $attachmentMime = null;
            }

            $now = AttendanceRules::now()->format('Y-m-d H:i:s');
            $nextVersion = $version + 1;
            $prevStatus = (string) $locked['status'];
            if ($signaturePng !== null) {
                if ($data['summary'] === null) {
                    throw new \InvalidArgumentException('Hasil kunjungan wajib diisi sebelum menandatangani.');
                }
                $nextStatus = 'pending_supervisor';
            } elseif ($data['summary'] !== null) {
                $nextStatus = 'draft';
            } elseif ($prevStatus === 'scheduled') {
                $nextStatus = 'scheduled';
            } else {
                throw new \InvalidArgumentException('Hasil kunjungan wajib diisi antara 10 hingga 3000 karakter.');
            }
            $payload = [
                'visit_date' => $data['visit_date'],
                'supervisor_id' => (int) $data['supervisor_id'],
                'location' => $data['location'],
                'agenda' => $data['agenda'],
                'summary' => $data['summary'],
                'follow_up' => $data['follow_up'],
                'supervisor_feedback' => null,
                'attachment_path' => $attachmentPath,
                'attachment_name' => $attachmentName,
                'attachment_mime' => $attachmentMime,
                'status' => $nextStatus,
                'version' => $nextVersion,
                'updated_at' => $now,
            ];

            if (! $this->db->table($this->table)->where('id', $id)->where('version', $version)->update($payload)) {
                $this->databaseFailure();
            }
            if ($this->db->affectedRows() !== 1) {
                throw new RuntimeException('Data kunjungan sudah berubah. Muat ulang halaman sebelum menyimpan.', 409);
            }
            $this->syncStudents($id, $data['student_ids']);

            $after = $this->findDetailed($id);
            $updateAction = ($prevStatus === 'scheduled' && $nextStatus !== 'scheduled') ? 'result_written' : 'updated';
            $updateNote = $updateAction === 'result_written'
                ? 'Hasil kunjungan ditulis oleh guru pembimbing.'
                : ($nextStatus === 'scheduled' ? 'Jadwal kunjungan diperbarui oleh guru pembimbing.' : 'Kunjungan diperbarui oleh guru pembimbing.');
            $this->audit($id, $teacherId, $updateAction, $before, $after, $updateNote, $now);

            if ($signaturePng !== null) {
                $this->insertSignature($id, $nextVersion, 'teacher', $teacherId, (string) $teacher['name'], $after, $signaturePng, $now);
                $after = $this->findDetailed($id);
                $this->audit($id, $teacherId, 'signed_teacher', $before, $after, 'Ditandatangani ulang setelah pembaruan.', $now);
            }

            return ['visit' => $after, 'removed_attachment' => $removedAttachment];
        });
    }

    public function deleteDraft(int $id, int $teacherId): ?string
    {
        $result = $this->write(function () use ($id, $teacherId): array {
            $locked = $this->lockVisit($id);
            if ($locked === null) {
                throw new RuntimeException('Kunjungan tidak ditemukan.', 404);
            }
            if ((int) $locked['teacher_id'] !== $teacherId) {
                throw new RuntimeException('Anda tidak berwenang menghapus kunjungan ini.', 403);
            }
            if (! in_array((string) $locked['status'], ['scheduled', 'draft'], true)) {
                throw new RuntimeException('Hanya kunjungan berstatus dijadwalkan atau belum ditandatangani yang dapat dihapus.', 409);
            }
            $attachmentPath = $locked['attachment_path'] ?: null;
            if (! $this->db->table($this->table)->where('id', $id)->whereIn('status', ['scheduled', 'draft'])->delete()) {
                $this->databaseFailure();
            }
            return ['attachment_path' => $attachmentPath];
        });

        return $result['attachment_path'];
    }

    public function signVisit(int $id, int $actorId, string $role, int $version, string $png, ?string $feedback = null): array
    {
        return $this->write(function () use ($id, $actorId, $role, $version, $png, $feedback): array {
            $locked = $this->lockVisit($id);
            if ($locked === null) {
                throw new RuntimeException('Kunjungan tidak ditemukan.', 404);
            }
            $actor = $this->db->query('SELECT id, name, role, is_active FROM users WHERE id = ? FOR UPDATE', [$actorId])->getRowArray();
            if ($actor === null || ! (int) $actor['is_active'] || (string) $actor['role'] !== $role) {
                throw new RuntimeException('Akun penanda tangan tidak valid.', 403);
            }
            if ((int) $locked['version'] !== $version) {
                throw new RuntimeException('Data kunjungan sudah berubah. Muat ulang sebelum menandatangani.', 409);
            }

            $before = $this->findDetailed($id);
            $now = AttendanceRules::now()->format('Y-m-d H:i:s');

            if ($role === 'teacher') {
                if ((int) $locked['teacher_id'] !== $actorId) {
                    throw new RuntimeException('Hanya guru penerbit yang dapat menandatangani kunjungan ini.', 403);
                }
                if (! in_array((string) $locked['status'], ['draft', 'revision'], true) || ! empty($before['teacher_signature_valid'])) {
                    throw new RuntimeException('Kunjungan tidak berada pada status yang menunggu tanda tangan guru.', 409);
                }
                if (! VisitRules::hasSummary($locked)) {
                    throw new RuntimeException('Tulis hasil kunjungan terlebih dahulu sebelum menandatangani.', 409);
                }
                if (! $this->db->table($this->table)->where('id', $id)->where('version', $version)->update([
                    'status' => 'pending_supervisor',
                    'supervisor_feedback' => null,
                    'updated_at' => $now,
                ])) {
                    $this->databaseFailure();
                }
                $after = $this->findDetailed($id);
                $this->insertSignature($id, $version, 'teacher', $actorId, (string) $actor['name'], $after, $png, $now);
                $after = $this->findDetailed($id);
                $this->audit($id, $actorId, 'signed_teacher', $before, $after, 'Ditandatangani oleh guru pembimbing.', $now);
                return $after;
            }

            if ($role === 'supervisor') {
                if ((int) $locked['supervisor_id'] !== $actorId) {
                    throw new RuntimeException('Hanya pembimbing PKL tujuan yang dapat mengesahkan kunjungan ini.', 403);
                }
                if ((string) $locked['status'] !== 'pending_supervisor' || empty($before['teacher_signature_valid']) || ! empty($before['supervisor_signature_valid'])) {
                    throw new RuntimeException('Kunjungan belum siap ditandatangani pembimbing PKL.', 409);
                }
                if (! $this->db->table($this->table)->where('id', $id)->where('version', $version)->update([
                    'status' => 'completed',
                    'supervisor_feedback' => $feedback,
                    'updated_at' => $now,
                ])) {
                    $this->databaseFailure();
                }
                $after = $this->findDetailed($id);
                $this->insertSignature($id, $version, 'supervisor', $actorId, (string) $actor['name'], $after, $png, $now);
                $after = $this->findDetailed($id);
                $this->audit($id, $actorId, 'signed_supervisor', $before, $after, $feedback ?? 'Disahkan oleh pembimbing PKL.', $now);
                return $after;
            }

            throw new RuntimeException('Peran tidak berwenang menandatangani kunjungan.', 403);
        });
    }

    public function requestRevision(int $id, int $supervisorId, int $version, string $feedback): array
    {
        return $this->write(function () use ($id, $supervisorId, $version, $feedback): array {
            $locked = $this->lockVisit($id);
            if ($locked === null) {
                throw new RuntimeException('Kunjungan tidak ditemukan.', 404);
            }
            if ((int) $locked['supervisor_id'] !== $supervisorId) {
                throw new RuntimeException('Hanya pembimbing PKL tujuan yang dapat meminta revisi kunjungan ini.', 403);
            }
            if ((int) $locked['version'] !== $version) {
                throw new RuntimeException('Data kunjungan sudah berubah. Muat ulang sebelum meminta revisi.', 409);
            }
            if ((string) $locked['status'] !== 'pending_supervisor') {
                throw new RuntimeException('Hanya kunjungan yang menunggu tanda tangan pembimbing yang dapat diminta revisi.', 409);
            }

            $before = $this->findDetailed($id);
            $now = AttendanceRules::now()->format('Y-m-d H:i:s');
            if (! $this->db->table($this->table)->where('id', $id)->where('version', $version)->update([
                'status' => 'revision',
                'supervisor_feedback' => $feedback,
                'version' => $version + 1,
                'updated_at' => $now,
            ])) {
                $this->databaseFailure();
            }
            if ($this->db->affectedRows() !== 1) {
                throw new RuntimeException('Data kunjungan sudah berubah. Muat ulang sebelum meminta revisi.', 409);
            }
            $after = $this->findDetailed($id);
            $this->audit($id, $supervisorId, 'revision_requested', $before, $after, $feedback, $now);
            return $after;
        });
    }

    /** @return list<array<string, mixed>> */
    public function history(int $id): array
    {
        $rows = $this->db->table('pkl_visit_logs l')
            ->select('l.*, u.name AS actor_name')
            ->join('users u', 'u.id = l.actor_id')
            ->where('l.visit_id', $id)
            ->orderBy('l.id', 'ASC')
            ->get()->getResultArray();

        return array_map(static function (array $row): array {
            return [
                'id' => (int) $row['id'],
                'action' => (string) $row['action'],
                'action_label' => VisitRules::actionLabel((string) $row['action']),
                'actor_name' => (string) $row['actor_name'],
                'note' => $row['note'] !== null ? (string) $row['note'] : null,
                'before_data' => $row['before_data'] !== null ? json_decode((string) $row['before_data'], true) : null,
                'after_data' => $row['after_data'] !== null ? json_decode((string) $row['after_data'], true) : null,
                'created_at' => (string) $row['created_at'],
                'created_at_label' => format_id_datetime((string) $row['created_at']),
            ];
        }, $rows);
    }

    private function lockVisit(int $id): ?array
    {
        return $this->db->query('SELECT * FROM ' . $this->table . ' WHERE id = ? FOR UPDATE', [$id])->getRowArray();
    }

    /** @param list<int> $studentIds */
    private function assertAssignment(int $teacherId, int $supervisorId, array $studentIds): void
    {
        $supervisor = $this->db->table('users')
            ->select('id')
            ->where('id', $supervisorId)
            ->where('role', 'supervisor')
            ->where('is_active', 1)
            ->get()->getRowArray();
        if ($supervisor === null) {
            throw new RuntimeException('Pembimbing PKL tujuan tidak ditemukan atau tidak aktif.', 422);
        }

        $matched = $this->db->table('users')
            ->select('id')
            ->whereIn('id', $studentIds)
            ->where('role', 'student')
            ->where('is_active', 1)
            ->where('teacher_id', $teacherId)
            ->where('supervisor_id', $supervisorId)
            ->get()->getResultArray();
        if (count($matched) !== count($studentIds)) {
            throw new RuntimeException('Seluruh siswa yang dipilih harus aktif dan berada di bawah penugasan guru serta pembimbing PKL tersebut.', 422);
        }
    }

    /** @param list<int> $studentIds */
    private function syncStudents(int $visitId, array $studentIds): void
    {
        $this->db->table('pkl_visit_students')->where('visit_id', $visitId)->delete();
        $rows = array_map(static fn (int $studentId): array => [
            'visit_id' => $visitId,
            'student_id' => $studentId,
        ], $studentIds);
        if (! $this->db->table('pkl_visit_students')->insertBatch($rows)) {
            $this->databaseFailure();
        }
    }

    private function insertSignature(
        int $visitId,
        int $version,
        string $role,
        int $signerId,
        string $signerName,
        array $snapshotSource,
        string $png,
        string $now
    ): void {
        $snapshot = array_intersect_key($snapshotSource, array_flip([
            'id', 'visit_date', 'teacher_id', 'supervisor_id', 'location', 'agenda', 'summary',
            'follow_up', 'supervisor_feedback', 'status', 'version', 'student_ids',
        ]));
        if (! $this->db->table('pkl_visit_signatures')->insert([
            'visit_id' => $visitId,
            'visit_version' => $version,
            'signer_role' => $role,
            'signer_id' => $signerId,
            'signer_name' => $signerName,
            'signed_at' => $now,
            'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'signature_png' => $png,
        ])) {
            $this->databaseFailure();
        }
    }

    private function audit(int $visitId, int $actorId, string $action, ?array $before, array $after, ?string $note, string $now): void
    {
        $fields = array_flip([
            'id', 'visit_date', 'teacher_id', 'supervisor_id', 'location', 'agenda', 'summary',
            'follow_up', 'supervisor_feedback', 'status', 'version', 'student_ids',
        ]);
        if (! $this->db->table('pkl_visit_logs')->insert([
            'visit_id' => $visitId,
            'actor_id' => $actorId,
            'action' => $action,
            'before_data' => $before === null ? null : json_encode(array_intersect_key($before, $fields), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'after_data' => json_encode(array_intersect_key($after, $fields), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'note' => $note,
            'created_at' => $now,
        ])) {
            $this->databaseFailure();
        }
    }

    private function databaseFailure(): never
    {
        $error = $this->db->error();
        $code = (int) ($error['code'] ?? 0);
        if (in_array($code, [1020, 1205, 1213], true)) {
            throw new RuntimeException('Data kunjungan berubah saat diproses. Muat ulang halaman sebelum mencoba lagi.', 409);
        }
        throw new RuntimeException('Gagal menyimpan data kunjungan.', $code === 1062 ? 409 : 500);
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
                throw new RuntimeException('Gagal menyimpan data kunjungan.', 500);
            }
            return $result;
        } catch (Throwable $exception) {
            $code = (int) ($this->db->error()['code'] ?? 0);
            $this->db->transRollback();
            $this->db->resetTransStatus();
            if (in_array($code, [1020, 1205, 1213], true) || in_array((int) $exception->getCode(), [1020, 1205, 1213], true)) {
                throw new RuntimeException('Data kunjungan berubah saat diproses. Muat ulang halaman sebelum mencoba lagi.', 409, $exception);
            }
            if ($code === 1062 || (int) $exception->getCode() === 1062) {
                throw new RuntimeException('Tanda tangan untuk versi kunjungan ini sudah ada.', 409, $exception);
            }
            if ($exception instanceof RuntimeException && in_array($exception->getCode(), [403, 404, 409, 422, 500], true)) {
                throw $exception;
            }
            log_message('error', 'Visit transaction failed: {message}', ['message' => $exception->getMessage()]);
            throw new RuntimeException('Gagal menyimpan data kunjungan. Silakan coba lagi.', 500, $exception);
        }
    }
}
