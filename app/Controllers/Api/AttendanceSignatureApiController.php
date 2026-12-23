<?php

namespace App\Controllers\Api;

use App\Libraries\AttendanceSignature;
use App\Libraries\PklAccess;
use App\Models\AttendanceModel;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;
use RuntimeException;

class AttendanceSignatureApiController extends BaseApiController
{
    public function sign(int $id): ResponseInterface
    {
        try {
            $model = new AttendanceModel();
            $entry = $model->getEntry($id);
            if ($entry === null) {
                return $this->jsonError('Absensi tidak ditemukan.', 404);
            }
            PklAccess::assertStudent((int) $entry['user_id'], true);
            $version = filter_var($this->inputValue('version'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($version === false) {
                return $this->jsonError('Versi absensi wajib diisi. Muat ulang catatan.', 422);
            }
            $png = AttendanceSignature::png($this->inputValue('signature'));
            $actor = PklAccess::actor();
            if ($actor === null) {
                return $this->jsonError('Sesi pengguna tidak valid.', 401);
            }
            $saved = $model->signEntry($id, (int) $actor['id'], $version, $png);
            return $this->jsonOk(['entry' => $saved, 'message' => 'Absensi disahkan dan ditandatangani.']);
        } catch (InvalidArgumentException $exception) {
            return $this->jsonError($exception->getMessage(), 422);
        } catch (RuntimeException $exception) {
            $status = in_array($exception->getCode(), [403, 404, 409, 422], true) ? $exception->getCode() : 500;
            return $this->jsonError($exception->getMessage(), $status);
        }
    }

    /** Paraf many explicit records with one drawing; each record keeps its own snapshot and audit. */
    public function signMany(): ResponseInterface
    {
        try {
            // The global invalidchars filter rejects nested arrays, so the batch list
            // travels as a JSON string in one field (or a JSON request body).
            $raw = $this->inputValue('entries');
            if (! is_string($raw)) {
                $raw = json_encode($raw);
            }
            $entries = is_string($raw) ? json_decode($raw, true) : null;
            if (! is_array($entries) || $entries === [] || count($entries) > 50) {
                return $this->jsonError('Pilih satu hingga 50 absensi untuk diparaf.', 422);
            }
            $items = [];
            $seen = [];
            foreach ($entries as $entry) {
                if (! is_array($entry)) {
                    return $this->jsonError('Daftar absensi tidak valid. Muat ulang daftar lalu pilih ulang.', 422);
                }
                $id = filter_var($entry['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                $version = filter_var($entry['version'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($id === false || $version === false || isset($seen[$id])) {
                    return $this->jsonError('Daftar absensi tidak valid. Muat ulang daftar lalu pilih ulang.', 422);
                }
                $seen[$id] = true;
                $items[] = ['id' => $id, 'version' => $version];
            }
            $png = AttendanceSignature::png($this->inputValue('signature'));
            $model = new AttendanceModel();
            foreach ($items as $item) {
                $row = $model->getEntry($item['id']);
                if ($row === null) {
                    return $this->jsonError('Absensi tidak ditemukan.', 404);
                }
                PklAccess::assertStudent((int) $row['user_id'], true);
            }
            $actor = PklAccess::actor();
            if ($actor === null) {
                return $this->jsonError('Sesi pengguna tidak valid.', 401);
            }
            $result = $model->signEntries($items, (int) $actor['id'], $png);
            $count = count($result['signed']);
            $failed = count($result['failed']);
            $message = $failed === 0
                ? "{$count} absensi ditandatangani."
                : "{$count} absensi ditandatangani, {$failed} dilewati karena berubah, sudah ditandatangani, atau izin belum diputuskan.";
            return $this->jsonOk(['signed' => $result['signed'], 'failed' => $result['failed'], 'message' => $message]);
        } catch (InvalidArgumentException $exception) {
            return $this->jsonError($exception->getMessage(), 422);
        } catch (RuntimeException $exception) {
            $status = in_array($exception->getCode(), [403, 404, 409, 422], true) ? $exception->getCode() : 500;
            return $this->jsonError($exception->getMessage(), $status);
        }
    }

    public function image(int $id): ResponseInterface
    {
        // Serve only the signature of the current attendance revision. Historical
        // signatures stay private in audit storage, never silently reused.
        $row = db_connect()->table('attendance_signatures s')
            ->select('s.signature_png, a.user_id')
            ->join('attendances a', 'a.id = s.attendance_id AND a.version = s.attendance_version')
            ->where('s.id', $id)->get()->getRowArray();
        if ($row === null || ! PklAccess::canViewStudent((int) $row['user_id'])) {
            return $this->response->setStatusCode(404)
                ->setHeader('Cache-Control', 'private, no-store, max-age=0')
                ->setBody('Berkas tidak ditemukan.');
        }
        return $this->response->setStatusCode(200)
            ->setContentType('image/png')
            ->setHeader('Cache-Control', 'private, no-store, max-age=0')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody($row['signature_png']);
    }
}
