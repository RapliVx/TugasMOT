<?php

namespace App\Controllers\Api;

use App\Models\TaskLogModel;
use App\Models\TaskModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use DateTimeImmutable;

class TaskApiController extends BaseApiController
{
    private const ALLOWED_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/pdf',
    ];

    private const MAX_FILE_BYTES = 5_242_880;

    public function index(): ResponseInterface
    {
        $userId      = (int) session()->get('user_id');
        $status      = (string) $this->request->getGet('status');
        $validStatus = in_array($status, ['pending', 'approved', 'revision'], true) ? $status : null;

        $search = trim((string) $this->request->getGet('search'));
        $taskModel = new TaskModel();
        $summary   = $taskModel->getStatusSummaryForUser($userId);
        $rows      = $taskModel->getForUser($userId, $validStatus, $search !== '' ? $search : null);

        $tasks = array_map(fn (array $row): array => $this->serializeTask($row, 'user'), $rows);

        return $this->jsonOk([
            'activeStatus' => $validStatus ?? 'all',
            'summary'      => $summary,
            'tasks'        => $tasks,
            'search'       => $search,
        ]);
    }

    public function history(int $id): ResponseInterface
    {
        $userId = (int) session()->get('user_id');
        $task   = (new TaskModel())->findOwnedTask($id, $userId);
        if ($task === null) {
            return $this->jsonError('Tugas tidak ditemukan.', 404, ['code' => 'NOT_FOUND']);
        }

        return $this->jsonOk(['history' => $this->serializeHistory((new TaskLogModel())->historyForTask($id))]);
    }

    protected function serializeHistory(array $rows): array
    {
        return array_map(static function (array $row): array {
            $label = match ($row['action']) {
                'created'  => 'Disetor',
                'updated'  => 'Diperbarui anggota',
                'approved' => 'Disetujui',
                'revision' => 'Diminta revisi',
                default    => (string) $row['action'],
            };
            return [
                'id'               => (int) $row['id'],
                'action'           => (string) $row['action'],
                'action_label'     => $label,
                'actor_name'       => (string) ($row['actor_name'] ?? 'Sistem'),
                'old_status'       => $row['old_status'],
                'new_status'       => $row['new_status'],
                'note'             => $row['note'],
                'created_at'       => (string) $row['created_at'],
                'created_at_label' => format_id_datetime((string) $row['created_at']),
            ];
        }, $rows);
    }

    public function show(int $id): ResponseInterface
    {
        $userId = (int) session()->get('user_id');
        $task   = (new TaskModel())->findOwnedTask($id, $userId);

        if ($task === null) {
            return $this->jsonError('Tugas tidak ditemukan.', 404, ['code' => 'NOT_FOUND']);
        }

        if ($task['status'] === 'approved') {
            return $this->jsonError('Tugas yang sudah disetujui tidak dapat diubah.', 409, ['code' => 'LOCKED']);
        }

        return $this->jsonOk([
            'task' => $this->serializeTask($task, 'user'),
        ]);
    }

    public function store(): ResponseInterface
    {
        $userId = (int) session()->get('user_id');

        [$valid, $errors, $completedAt] = $this->validateTaskInput();
        if (! $valid) {
            return $this->jsonError('Periksa kembali isian formulir.', 422, ['errors' => $errors]);
        }

        [$uploadOk, $uploadError, $attachmentMeta] = $this->handleOptionalUpload();
        if (! $uploadOk) {
            return $this->jsonError($uploadError, 422, ['errors' => ['attachment' => $uploadError]]);
        }

        $title       = trim((string) $this->inputValue('title', ''));
        $description = trim((string) $this->inputValue('description', ''));

        $db        = Database::connect();
        $taskModel = new TaskModel();
        $logModel  = new TaskLogModel();

        $db->transBegin();

        $taskId = $taskModel->createForUser($userId, [
            'title'           => $title,
            'description'     => $description,
            'completed_at'    => $completedAt,
            'attachment_path' => $attachmentMeta['path'] ?? null,
            'attachment_name' => $attachmentMeta['name'] ?? null,
            'attachment_mime' => $attachmentMeta['mime'] ?? null,
        ]);

        if ($taskId <= 0 || $db->transStatus() === false) {
            $db->transRollback();
            remove_task_attachment($attachmentMeta['path'] ?? null);

            return $this->jsonError('Gagal menyimpan laporan tugas. Silakan coba lagi.', 500);
        }

        $logModel->record(
            $taskId,
            $userId,
            'created',
            null,
            'pending',
            'Tugas disetor oleh anggota.',
            $this->request->getIPAddress(),
            $userId,
            $title
        );

        if ($db->transStatus() === false) {
            $db->transRollback();
            remove_task_attachment($attachmentMeta['path'] ?? null);

            return $this->jsonError('Gagal mencatat log tugas. Silakan coba lagi.', 500);
        }

        $db->transCommit();

        return $this->jsonOk([
            'message' => 'Laporan tugas berhasil disetor dan menunggu verifikasi.',
            'task_id' => $taskId,
        ], 201);
    }

    public function update(int $id): ResponseInterface
    {
        $userId    = (int) session()->get('user_id');
        $taskModel = new TaskModel();
        $task      = $taskModel->findOwnedTask($id, $userId);

        if ($task === null) {
            return $this->jsonError('Tugas tidak ditemukan.', 404, ['code' => 'NOT_FOUND']);
        }

        if ($task['status'] === 'approved') {
            return $this->jsonError('Tugas yang sudah disetujui tidak dapat diubah.', 409, ['code' => 'LOCKED']);
        }

        [$valid, $errors, $completedAt] = $this->validateTaskInput();
        if (! $valid) {
            return $this->jsonError('Periksa kembali isian formulir.', 422, ['errors' => $errors]);
        }

        [$uploadOk, $uploadError, $attachmentMeta] = $this->handleOptionalUpload();
        if (! $uploadOk) {
            return $this->jsonError($uploadError, 422, ['errors' => ['attachment' => $uploadError]]);
        }

        $oldStatus      = (string) $task['status'];
        $resetToPending = ($oldStatus === 'revision');
        $newStatus      = $resetToPending ? 'pending' : $oldStatus;

        $updatePayload = [
            'title'        => trim((string) $this->inputValue('title', '')),
            'description'  => trim((string) $this->inputValue('description', '')),
            'completed_at' => $completedAt,
        ];

        $hasNewFile       = $attachmentMeta !== null;
        $removeAttachment = in_array(strtolower((string) $this->inputValue('remove_attachment', '')), ['1', 'true', 'yes'], true);

        if ($hasNewFile) {
            $updatePayload['attachment_path'] = $attachmentMeta['path'];
            $updatePayload['attachment_name'] = $attachmentMeta['name'];
            $updatePayload['attachment_mime'] = $attachmentMeta['mime'];
        } elseif ($removeAttachment) {
            $updatePayload['attachment_path'] = null;
            $updatePayload['attachment_name'] = null;
            $updatePayload['attachment_mime'] = null;
        }

        $db       = Database::connect();
        $logModel = new TaskLogModel();

        $db->transBegin();

        $updated = $taskModel->updateForUser($id, $userId, $updatePayload, $resetToPending);
        if (! $updated) {
            $db->transRollback();
            if ($hasNewFile) {
                remove_task_attachment($attachmentMeta['path']);
            }

            return $this->jsonError('Status tugas sudah berubah dan tidak dapat diperbarui.', 409, ['code' => 'LOCKED']);
        }

        $logNote = $resetToPending
            ? 'Tugas diperbaiki dan disetor ulang oleh anggota.'
            : 'Rincian tugas diperbarui oleh anggota.';

        $logModel->record(
            $id,
            $userId,
            'updated',
            $oldStatus,
            $newStatus,
            $logNote,
            $this->request->getIPAddress(),
            $userId,
            $updatePayload['title']
        );

        if ($db->transStatus() === false) {
            $db->transRollback();
            if ($hasNewFile) {
                remove_task_attachment($attachmentMeta['path']);
            }

            return $this->jsonError('Gagal memperbarui tugas. Silakan coba lagi.', 500);
        }

        $db->transCommit();

        if (($hasNewFile || $removeAttachment) && ! empty($task['attachment_path'])) {
            remove_task_attachment((string) $task['attachment_path']);
        }

        $message = $resetToPending
            ? 'Tugas berhasil diperbarui dan diajukan ulang untuk verifikasi.'
            : 'Perubahan laporan tugas berhasil disimpan.';

        return $this->jsonOk([
            'message' => $message,
        ]);
    }

    public function delete(int $id): ResponseInterface
    {
        $userId    = (int) session()->get('user_id');
        $taskModel = new TaskModel();
        $task      = $taskModel->findOwnedTask($id, $userId);

        if ($task === null) {
            return $this->jsonError('Tugas tidak ditemukan.', 404, ['code' => 'NOT_FOUND']);
        }

        if ($task['status'] !== 'pending') {
            return $this->jsonError('Hanya tugas berstatus pending yang dapat dihapus.', 409, ['code' => 'LOCKED']);
        }

        $db       = Database::connect();
        $logModel = new TaskLogModel();
        $db->transBegin();

        $logModel->record(
            $id,
            $userId,
            'deleted',
            (string) $task['status'],
            'deleted',
            'Tugas dihapus oleh siswa.',
            $this->request->getIPAddress(),
            $userId,
            (string) $task['title']
        );

        $deleted = $taskModel->deleteOwnedPending($id, $userId);
        if (! $deleted || $db->transStatus() === false) {
            $db->transRollback();

            return $this->jsonError('Tugas tidak dapat dihapus atau status sudah berubah.', 409);
        }

        $db->transCommit();

        if (! empty($task['attachment_path'])) {
            remove_task_attachment((string) $task['attachment_path']);
        }

        return $this->jsonOk([
            'message' => 'Laporan tugas dan lampirannya berhasil dihapus.',
        ]);
    }

    /**
     * @return array{0: bool, 1: array<string, string>, 2: string}
     */
    private function validateTaskInput(): array
    {
        $title       = trim((string) $this->inputValue('title', ''));
        $description = trim((string) $this->inputValue('description', ''));
        $rawDate     = trim((string) $this->inputValue('completed_at', ''));

        $errors = [];
        if ($title === '') {
            $errors['title'] = 'Judul tugas wajib diisi.';
        } elseif (mb_strlen($title) < 3) {
            $errors['title'] = 'Judul tugas minimal 3 karakter.';
        } elseif (mb_strlen($title) > 150) {
            $errors['title'] = 'Judul tugas maksimal 150 karakter.';
        }

        if ($description === '') {
            $errors['description'] = 'Deskripsi pekerjaan wajib diisi.';
        } elseif (mb_strlen($description) < 5) {
            $errors['description'] = 'Deskripsi minimal 5 karakter.';
        } elseif (mb_strlen($description) > 5000) {
            $errors['description'] = 'Deskripsi maksimal 5000 karakter.';
        }

        $parsedDate = null;
        if ($rawDate === '') {
            $errors['completed_at'] = 'Waktu selesai tugas wajib diisi.';
        } else {
            $parsedDate = $this->normalizeDatetime($rawDate);
            if ($parsedDate === null) {
                $errors['completed_at'] = 'Format tanggal dan waktu selesai tidak valid.';
            } else {
                $maxAllowed = \App\Libraries\AttendanceRules::now()->modify('+5 minutes')->format('Y-m-d H:i:s');
                if ($parsedDate > $maxAllowed) {
                    $errors['completed_at'] = 'Waktu selesai tugas tidak boleh di masa depan.';
                }
            }
        }

        return [$errors === [], $errors, $parsedDate ?? ''];
    }

    private function normalizeDatetime(string $raw): ?string
    {
        foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i:s', 'Y-m-d H:i'] as $format) {
            $dt = DateTimeImmutable::createFromFormat($format, $raw);
            if ($dt instanceof DateTimeImmutable && $dt->format($format) === $raw) {
                return $dt->format('Y-m-d H:i:s');
            }
        }

        return null;
    }

    /**
     * @return array{0: bool, 1: string, 2: ?array{path: string, name: string, mime: string}}
     */
    private function handleOptionalUpload(): array
    {
        $file = $this->request->getFile('attachment');

        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return [true, '', null];
        }

        if (! $file->isValid()) {
            return [false, 'Berkas lampiran gagal diunggah. Pastikan ukurannya tidak melebihi batas.', null];
        }

        if ($file->getSize() > self::MAX_FILE_BYTES) {
            return [false, 'Ukuran berkas lampiran maksimal 5 MB.', null];
        }

        $uploadValid = $this->validate([
            'attachment' => 'uploaded[attachment]|max_size[attachment,5120]|mime_in[attachment,image/jpeg,image/png,image/webp,application/pdf]|ext_in[attachment,jpg,jpeg,png,webp,pdf]',
        ], [
            'attachment' => [
                'max_size' => 'Ukuran berkas lampiran maksimal 5 MB.',
                'mime_in'  => 'Tipe berkas harus berupa gambar JPG, PNG, WebP, atau dokumen PDF.',
                'ext_in'   => 'Ekstensi berkas harus .jpg, .jpeg, .png, .webp, atau .pdf.',
            ],
        ]);

        if (! $uploadValid) {
            $errors = $this->validator->getErrors();

            return [false, $errors['attachment'] ?? 'Berkas lampiran tidak valid.', null];
        }

        $realMime = (string) $file->getMimeType();
        if (! in_array($realMime, self::ALLOWED_MIMES, true)) {
            return [false, 'Format isi berkas tidak diizinkan. Gunakan JPG, PNG, WebP, atau PDF.', null];
        }

        $uploadDir = WRITEPATH . 'uploads/tasks';
        if (! is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }

        $guessedExt = $file->guessExtension() ?? 'bin';
        $randomName = $file->getRandomName();
        if (! $file->move($uploadDir, $randomName)) {
            return [false, 'Berkas lampiran tidak dapat disimpan di server.', null];
        }

        $sanitizedOriginal = $this->sanitizeAttachmentName($file->getClientName(), $guessedExt);

        return [
            true,
            '',
            [
                'path' => $randomName,
                'name' => $sanitizedOriginal,
                'mime' => $realMime,
            ],
        ];
    }

    private function sanitizeAttachmentName(string $clientName, string $fallbackExt): string
    {
        $base  = basename($clientName);
        $clean = preg_replace('/[^A-Za-z0-9._-]/', '_', $base) ?? '';
        $clean = trim($clean, '._');

        if ($clean === '') {
            $clean = 'lampiran.' . $fallbackExt;
        }

        return mb_substr($clean, 0, 200);
    }
}
