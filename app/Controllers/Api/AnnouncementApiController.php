<?php

namespace App\Controllers\Api;

use App\Libraries\AnnouncementRules;
use App\Models\AnnouncementModel;
use CodeIgniter\HTTP\ResponseInterface;
use RuntimeException;

class AnnouncementApiController extends BaseApiController
{
    public function index(): ResponseInterface
    {
        $role = (string) session()->get('role');
        $model = new AnnouncementModel();
        if ($role === 'admin') {
            $rows = $model->listForAdmin();
            return $this->jsonOk(['announcements' => array_map($this->serialize(...), $rows)]);
        }

        $rows = $model->listActive(5);
        return $this->jsonOk(['announcements' => array_map($this->serialize(...), $rows)]);
    }

    public function store(): ResponseInterface
    {
        $result = AnnouncementRules::validate([
            'title'     => $this->inputValue('title', ''),
            'body'      => $this->inputValue('body', ''),
            'is_active' => $this->inputValue('is_active', '1'),
        ]);
        if ($result['errors'] !== []) {
            return $this->jsonError('Periksa kembali isian pengumuman.', 422, ['errors' => $result['errors']]);
        }

        $announcement = (new AnnouncementModel())->createAnnouncement($result['data'], (int) session()->get('user_id'));

        return $this->jsonOk([
            'message'      => 'Pengumuman berhasil dipublikasikan.',
            'announcement' => $this->serialize($announcement),
        ], 201);
    }

    public function update(int $id): ResponseInterface
    {
        $result = AnnouncementRules::validate([
            'title'     => $this->inputValue('title', ''),
            'body'      => $this->inputValue('body', ''),
            'is_active' => $this->inputValue('is_active', '1'),
        ]);
        if ($result['errors'] !== []) {
            return $this->jsonError('Periksa kembali isian pengumuman.', 422, ['errors' => $result['errors']]);
        }

        try {
            $announcement = (new AnnouncementModel())->updateAnnouncement($id, $result['data']);
        } catch (RuntimeException $exception) {
            return $this->jsonError($exception->getMessage(), $exception->getCode() === 404 ? 404 : 500);
        }

        return $this->jsonOk([
            'message'      => 'Pengumuman berhasil diperbarui.',
            'announcement' => $this->serialize($announcement),
        ]);
    }

    public function delete(int $id): ResponseInterface
    {
        if (! (new AnnouncementModel())->deleteAnnouncement($id)) {
            return $this->jsonError('Pengumuman tidak ditemukan.', 404);
        }

        return $this->jsonOk(['message' => 'Pengumuman berhasil dihapus.']);
    }

    private function serialize(array $row): array
    {
        return [
            'id'           => (int) $row['id'],
            'title'        => (string) $row['title'],
            'body'         => (string) $row['body'],
            'is_active'    => (int) ($row['is_active'] ?? 1) === 1,
            'author_name'  => (string) ($row['author_name'] ?? ''),
            'created_at'   => $row['created_at'] ?? null,
            'created_at_label' => format_id_datetime($row['created_at'] ?? null),
            'updated_at'   => $row['updated_at'] ?? null,
        ];
    }
}
