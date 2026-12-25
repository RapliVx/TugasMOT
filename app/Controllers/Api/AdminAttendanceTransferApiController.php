<?php

namespace App\Controllers\Api;

use App\Libraries\AttendanceExport;
use App\Libraries\AttendanceImport;
use App\Models\AttendanceModel;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;
use RuntimeException;

class AdminAttendanceTransferApiController extends BaseApiController
{
    public function preview(): ResponseInterface
    {
        try {
            $filters = AttendanceExport::filters($this->request->getGet(), true, true);
            $preview = [];
            $total = 0;
            foreach (AttendanceExport::rows($filters) as $row) {
                if ($total < 10) {
                    $preview[] = $row;
                }
                $total++;
            }
            return $this->jsonOk(['headers' => AttendanceExport::HEADERS, 'filters' => $filters, 'preview' => $preview, 'total' => $total,
                'members' => AttendanceExport::members(), 'server_date' => \App\Libraries\AttendanceRules::now()->format('Y-m-d')]);
        } catch (InvalidArgumentException $exception) {
            return $this->jsonError($exception->getMessage(), 422);
        }
    }

    public function importPreview(): ResponseInterface
    {
        // Only one outstanding preview per session, bound to file bytes and actor.
        session()->remove('attendance_import_preview');
        try {
            $content = $this->uploadedContent();
            $result = AttendanceImport::inspect($content);
            unset($result['entries']);
            $token = null;
            if ($result['valid']) {
                $token = bin2hex(random_bytes(24));
                session()->set('attendance_import_preview', ['token' => $token, 'digest' => hash('sha256', $content), 'actor' => (int) session()->get('user_id'), 'expires' => time() + 900]);
            }
            return $this->jsonOk($result + ['preview_token' => $token]);
        } catch (InvalidArgumentException $exception) {
            return $this->jsonError($exception->getMessage(), 422);
        }
    }

    public function import(): ResponseInterface
    {
        try {
            $content = $this->uploadedContent();
            $token = $this->inputValue('preview_token', '');
            $preview = session()->get('attendance_import_preview');
            $actor = (int) session()->get('user_id');
            if ($this->inputValue('confirmed') !== '1' || ! is_string($token) || ! is_array($preview)
                || $preview['actor'] !== $actor || $preview['expires'] < time()
                || ! hash_equals($preview['token'], $token) || ! hash_equals($preview['digest'], hash('sha256', $content))) {
                return $this->jsonError('Pratinjau berubah atau kedaluwarsa. Validasi ulang berkas sebelum mengonfirmasi impor.', 409);
            }
            $result = AttendanceImport::inspect($content);
            if (! $result['valid']) {
                unset($result['entries']);
                session()->remove('attendance_import_preview');
                return $this->jsonError('Data berubah atau tidak valid. Tidak ada baris disimpan.', 422, $result);
            }
            $saved = (new AttendanceModel())->importEntries($result['entries'], $actor);
            session()->remove('attendance_import_preview');
            $parts = [];
            if ($saved['imported'] > 0) {
                $parts[] = $saved['imported'] . ' absensi baru';
            }
            if ($saved['updated'] > 0) {
                $parts[] = $saved['updated'] . ' absensi diperbarui';
            }
            $message = implode(' dan ', $parts) . ' beserta riwayat audit.';
            return $this->jsonOk($saved + ['message' => $message], 201);
        } catch (InvalidArgumentException $exception) {
            return $this->jsonError($exception->getMessage(), 422);
        } catch (RuntimeException $exception) {
            if (! in_array($exception->getCode(), [409, 422, 500], true)) {
                throw $exception;
            }
            session()->remove('attendance_import_preview');
            return $this->jsonError($exception->getMessage(), $exception->getCode());
        }
    }

    private function uploadedContent(): string
    {
        $file = $this->request->getFile('csv_file');
        if ($file === null || ! $file->isValid() || $file->getSize() > AttendanceImport::MAX_BYTES
            || strtolower($file->getClientExtension()) !== 'csv') {
            throw new InvalidArgumentException('Pilih berkas .csv UTF-8 yang valid, maksimal 1 MiB.');
        }
        $content = file_get_contents($file->getTempName());
        if ($content === false) {
            throw new InvalidArgumentException('Berkas CSV tidak dapat dibaca.');
        }
        return $content;
    }
}
