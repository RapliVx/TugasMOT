<?php

namespace App\Controllers;

use App\Models\TaskModel;
use CodeIgniter\HTTP\ResponseInterface;

class FileController extends BaseController
{
    private const ALLOWED_MIME_MAP = [
        'image/jpeg'      => 'image/jpeg',
        'image/png'       => 'image/png',
        'image/webp'      => 'image/webp',
        'application/pdf' => 'application/pdf',
    ];

    public function task(int $id): ResponseInterface
    {
        $task = (new TaskModel())->find($id);

        if (! is_array($task) || empty($task['attachment_path'])) {
            return $this->response->setStatusCode(404)->setBody('Lampiran tidak ditemukan.');
        }

        $sessionRole   = (string) session()->get('role');
        $sessionUserId = (int) session()->get('user_id');

        if ($sessionRole !== 'admin' && (int) $task['user_id'] !== $sessionUserId) {
            return $this->response
                ->setStatusCode(403)
                ->setBody(view('errors/html/error_403'));
        }

        $filePath = WRITEPATH . 'uploads/tasks/' . basename((string) $task['attachment_path']);
        if (! is_file($filePath) || ! is_readable($filePath)) {
            return $this->response->setStatusCode(404)->setBody('Berkas lampiran tidak tersedia di penyimpanan.');
        }

        $storedMime = (string) ($task['attachment_mime'] ?? '');
        $mimeType   = self::ALLOWED_MIME_MAP[$storedMime] ?? 'application/octet-stream';

        $downloadName = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) ($task['attachment_name'] ?? 'lampiran')) ?? 'lampiran';
        if ($downloadName === '') {
            $downloadName = 'lampiran';
        }

        $disposition = $this->request->getGet('download') === '1' ? 'attachment' : 'inline';
        $bytes       = file_get_contents($filePath);

        if ($bytes === false) {
            return $this->response->setStatusCode(500)->setBody('Gagal membaca berkas lampiran.');
        }

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Content-Type', $mimeType)
            ->setHeader('Content-Length', (string) strlen($bytes))
            ->setHeader('Content-Disposition', $disposition . '; filename="' . $downloadName . '"')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Cache-Control', 'private, no-store, max-age=0')
            ->setBody($bytes);
    }
}
