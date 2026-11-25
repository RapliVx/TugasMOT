<?php

namespace App\Controllers;

use App\Models\TaskLogModel;
use App\Models\TaskModel;
use CodeIgniter\HTTP\RedirectResponse;
use Config\Database;
use DateTimeImmutable;

class TaskController extends BaseController
{
    private const ALLOWED_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/pdf',
    ];

    private const MAX_FILE_BYTES = 5_242_880;

    public function index(): string
    {
        $userId = (int) session()->get('user_id');
        $status = (string) $this->request->getGet('status');
        $validStatus = in_array($status, ['pending', 'approved', 'revision'], true) ? $status : null;

        $taskModel = new TaskModel();
        $summary   = $taskModel->getStatusSummaryForUser($userId);
        $tasks     = $taskModel->getForUser($userId, $validStatus);

        return view('tasks/index', [
            'pageTitle'    => 'Tugas Saya',
            'activeNav'    => 'tasks',
            'activeStatus' => $validStatus ?? 'all',
            'hasFab'       => true,
            'summary'      => $summary,
            'tasks'        => $tasks,
        ]);
    }

    public function create(): string
    {
        return view('tasks/form', [
            'pageTitle' => 'Setor Tugas',
            'activeNav' => 'create',
            'mode'      => 'create',
            'task'      => null,
        ]);
    }

    public function store(): RedirectResponse
    {
        $userId = (int) session()->get('user_id');

        [$valid, $errors, $completedAt] = $this->validateTaskInput();
        if (! $valid) {
            return redirect()->back()
                ->withInput()
                ->with('validationErrors', $errors);
        }

        [$uploadOk, $uploadError, $attachmentMeta] = $this->handleOptionalUpload();
        if (! $uploadOk) {
            return redirect()->back()
                ->withInput()
                ->with('validationErrors', ['attachment' => $uploadError]);
        }

        $title       = trim((string) $this->request->getPost('title'));
        $description = trim((string) $this->request->getPost('description'));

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
            $this->removePhysicalFile($attachmentMeta['path'] ?? null);

            return redirect()->back()
                ->withInput()
                ->with('error', 'Gagal menyimpan laporan tugas. Silakan coba lagi.');
        }

        $logModel->record(
            $taskId,
            $userId,
            'created',
            null,
            'pending',
            'Tugas disetor oleh anggota.',
            $this->request->getIPAddress()
        );

        if ($db->transStatus() === false) {
            $db->transRollback();
            $this->removePhysicalFile($attachmentMeta['path'] ?? null);

            return redirect()->back()
                ->withInput()
                ->with('error', 'Gagal mencatat log tugas. Silakan coba lagi.');
        }

        $db->transCommit();

        return redirect()->to('/tasks')->with('success', 'Laporan tugas berhasil disetor dan menunggu verifikasi.');
    }

    public function edit(int $id): string|RedirectResponse
    {
        $userId = (int) session()->get('user_id');
        $task   = (new TaskModel())->findOwnedTask($id, $userId);

        if ($task === null) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        if ($task['status'] === 'approved') {
            return redirect()->to('/tasks')->with('error', 'Tugas yang sudah disetujui tidak dapat diubah.');
        }

        return view('tasks/form', [
            'pageTitle' => 'Perbarui Tugas',
            'activeNav' => 'tasks',
            'mode'      => 'edit',
            'task'      => $task,
        ]);
    }

    public function update(int $id): RedirectResponse
    {
        $userId    = (int) session()->get('user_id');
        $taskModel = new TaskModel();
        $task      = $taskModel->findOwnedTask($id, $userId);

        if ($task === null) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        if ($task['status'] === 'approved') {
            return redirect()->to('/tasks')->with('error', 'Tugas yang sudah disetujui tidak dapat diubah.');
        }

        [$valid, $errors, $completedAt] = $this->validateTaskInput();
        if (! $valid) {
            return redirect()->back()
                ->withInput()
                ->with('validationErrors', $errors);
        }

        [$uploadOk, $uploadError, $attachmentMeta] = $this->handleOptionalUpload();
        if (! $uploadOk) {
            return redirect()->back()
                ->withInput()
                ->with('validationErrors', ['attachment' => $uploadError]);
        }

        $oldStatus      = (string) $task['status'];
        $resetToPending = ($oldStatus === 'revision');
        $newStatus      = $resetToPending ? 'pending' : $oldStatus;

        $updatePayload = [
            'title'        => trim((string) $this->request->getPost('title')),
            'description'  => trim((string) $this->request->getPost('description')),
            'completed_at' => $completedAt,
        ];

        $hasNewFile = $attachmentMeta !== null;
        if ($hasNewFile) {
            $updatePayload['attachment_path'] = $attachmentMeta['path'];
            $updatePayload['attachment_name'] = $attachmentMeta['name'];
            $updatePayload['attachment_mime'] = $attachmentMeta['mime'];
        }

        $db       = Database::connect();
        $logModel = new TaskLogModel();

        $db->transBegin();

        $updated = $taskModel->updateForUser($id, $userId, $updatePayload, $resetToPending);
        if ($updated) {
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
                $this->request->getIPAddress()
            );
        }

        if (! $updated || $db->transStatus() === false) {
            $db->transRollback();
            if ($hasNewFile) {
                $this->removePhysicalFile($attachmentMeta['path']);
            }

            return redirect()->back()
                ->withInput()
                ->with('error', 'Gagal memperbarui tugas. Silakan coba lagi.');
        }

        $db->transCommit();

        if ($hasNewFile && ! empty($task['attachment_path'])) {
            $this->removePhysicalFile((string) $task['attachment_path']);
        }

        $flash = $resetToPending
            ? 'Tugas berhasil diperbarui dan diajukan ulang untuk verifikasi.'
            : 'Perubahan laporan tugas berhasil disimpan.';

        return redirect()->to('/tasks')->with('success', $flash);
    }

    public function delete(int $id): RedirectResponse
    {
        $userId    = (int) session()->get('user_id');
        $taskModel = new TaskModel();
        $task      = $taskModel->findOwnedTask($id, $userId);

        if ($task === null) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        if ($task['status'] !== 'pending') {
            return redirect()->to('/tasks')->with('error', 'Hanya tugas berstatus pending yang dapat dihapus.');
        }

        if (! $taskModel->deleteOwnedPending($id, $userId)) {
            return redirect()->to('/tasks')->with('error', 'Tugas tidak dapat dihapus atau status sudah berubah.');
        }

        if (! empty($task['attachment_path'])) {
            $this->removePhysicalFile((string) $task['attachment_path']);
        }

        return redirect()->to('/tasks')->with('success', 'Laporan tugas dan lampirannya berhasil dihapus.');
    }

    /**
     * @return array{0: bool, 1: array<string, string>, 2: string}
     */
    private function validateTaskInput(): array
    {
        $rules = [
            'title'        => 'required|min_length[3]|max_length[150]',
            'description'  => 'required|min_length[5]|max_length[5000]',
            'completed_at' => 'required',
        ];

        $messages = [
            'title' => [
                'required'   => 'Judul tugas wajib diisi.',
                'min_length' => 'Judul tugas minimal 3 karakter.',
                'max_length' => 'Judul tugas maksimal 150 karakter.',
            ],
            'description' => [
                'required'   => 'Deskripsi pekerjaan wajib diisi.',
                'min_length' => 'Deskripsi minimal 5 karakter.',
                'max_length' => 'Deskripsi maksimal 5000 karakter.',
            ],
            'completed_at' => [
                'required' => 'Waktu selesai tugas wajib diisi.',
            ],
        ];

        $errors = [];
        if (! $this->validate($rules, $messages)) {
            $errors = $this->validator->getErrors();
        }

        $rawDate = trim((string) $this->request->getPost('completed_at'));
        $parsedDate = $this->normalizeDatetime($rawDate);
        if ($parsedDate === null && ! isset($errors['completed_at'])) {
            $errors['completed_at'] = 'Format tanggal dan waktu selesai tidak valid.';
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
        $base = basename($clientName);
        $clean = preg_replace('/[^A-Za-z0-9._-]/', '_', $base) ?? '';
        $clean = trim($clean, '._');

        if ($clean === '') {
            $clean = 'lampiran.' . $fallbackExt;
        }

        return mb_substr($clean, 0, 200);
    }

    private function removePhysicalFile(?string $fileName): void
    {
        if ($fileName === null || $fileName === '') {
            return;
        }

        $safePath = WRITEPATH . 'uploads/tasks/' . basename($fileName);
        if (is_file($safePath)) {
            @unlink($safePath);
        }
    }
}
