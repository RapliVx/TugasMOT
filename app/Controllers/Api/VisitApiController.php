<?php

namespace App\Controllers\Api;

use App\Libraries\AttendanceRules;
use App\Libraries\AttendanceSignature;
use App\Libraries\PklAccess;
use App\Libraries\QueryFilters;
use App\Libraries\VisitRules;
use App\Models\VisitModel;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;
use RuntimeException;

class VisitApiController extends BaseApiController
{
    private const MAX_UPLOAD_BYTES = 5_242_880;
    private const ALLOWED_MIME_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    public function index(): ResponseInterface
    {
        return $this->respond(function (): array {
            $actor = PklAccess::actor();
            if ($actor === null) {
                throw new RuntimeException('Sesi pengguna tidak valid.', 401);
            }
            $role = PklAccess::role($actor['role']);
            if (! in_array($role, ['teacher', 'supervisor'], true)) {
                throw new RuntimeException('Fitur kunjungan hanya tersedia untuk guru dan pembimbing PKL.', 403);
            }
            $status = QueryFilters::enum(
                $this->request->getGet('status'),
                ['all', 'action_needed', 'scheduled', 'draft', 'pending_supervisor', 'revision', 'completed'],
                'all',
                true,
                'Filter status kunjungan tidak valid.'
            );
            $range = QueryFilters::dateRange($this->request->getGet('date_from'), $this->request->getGet('date_to'), [
                'strict' => true,
                'swapOnReverse' => true,
            ]);
            $search = QueryFilters::search($this->request->getGet('search'), 100) ?? '';
            $page = QueryFilters::page($this->request->getGet('page'), true);

            $model = new VisitModel();
            $result = $model->listForActor((int) $actor['id'], $role, [
                'status' => $status,
                'date_from' => $range['date_from'],
                'date_to' => $range['date_to'],
                'search' => $search,
            ], $page, 20);

            $visits = array_map(fn (array $visit): array => $this->serializeVisit($visit, (int) $actor['id'], $role), $result['visits']);
            $now = AttendanceRules::now();

            return [
                'visits' => $visits,
                'counts' => $result['counts'],
                'total' => $result['total'],
                'page' => $result['page'],
                'per_page' => $result['per_page'],
                'filters' => [
                    'status' => $status,
                    'date_from' => $range['date_from'] ?? '',
                    'date_to' => $range['date_to'] ?? '',
                    'search' => $search,
                ],
                'server_date' => $now->format('Y-m-d'),
                'can_create' => $role === 'teacher',
            ];
        });
    }

    public function options(): ResponseInterface
    {
        return $this->respond(function (): array {
            $actor = PklAccess::actor();
            if ($actor === null || PklAccess::role($actor['role']) !== 'teacher') {
                throw new RuntimeException('Hanya guru pembimbing yang dapat mengakses opsi kunjungan.', 403);
            }
            $supervisors = (new VisitModel())->assignmentOptionsForTeacher((int) $actor['id']);
            return [
                'supervisors' => $supervisors,
                'server_date' => AttendanceRules::now()->format('Y-m-d'),
            ];
        });
    }

    public function show(int $id): ResponseInterface
    {
        return $this->respond(function () use ($id): array {
            $actor = PklAccess::actor();
            if ($actor === null) {
                throw new RuntimeException('Sesi pengguna tidak valid.', 401);
            }
            $visit = (new VisitModel())->findDetailed($id);
            if ($visit === null) {
                throw new RuntimeException('Kunjungan tidak ditemukan.', 404);
            }
            if (! PklAccess::canAccessVisit($visit)) {
                throw new RuntimeException('Anda tidak berwenang mengakses kunjungan ini.', 403);
            }
            return [
                'visit' => $this->serializeVisit($visit, (int) $actor['id'], PklAccess::role($actor['role'])),
                'server_date' => AttendanceRules::now()->format('Y-m-d'),
            ];
        });
    }

    public function store(): ResponseInterface
    {
        return $this->respond(function (): array {
            $actor = PklAccess::actor();
            if ($actor === null || PklAccess::role($actor['role']) !== 'teacher') {
                throw new RuntimeException('Hanya guru pembimbing yang dapat menerbitkan kunjungan.', 403);
            }
            $rawSignature = $this->inputValue('signature', '');
            $signaturePng = is_string($rawSignature) && trim($rawSignature) !== ''
                ? AttendanceSignature::png($rawSignature)
                : null;
            $data = VisitRules::normalize($this->payload(), $signaturePng !== null);

            [$uploadOk, $uploadError, $attachment] = $this->handleOptionalUpload();
            if (! $uploadOk) {
                throw new InvalidArgumentException($uploadError);
            }

            try {
                $visit = (new VisitModel())->createVisit((int) $actor['id'], $data, $attachment, $signaturePng);
            } catch (\Throwable $exception) {
                remove_visit_attachment($attachment['path'] ?? null);
                throw $exception;
            }

            return [
                'visit' => $this->serializeVisit($visit, (int) $actor['id'], 'teacher'),
                'message' => $signaturePng !== null
                    ? 'Kunjungan diterbitkan dan menunggu tanda tangan pembimbing PKL.'
                    : ($data['summary'] !== null
                        ? 'Hasil kunjungan disimpan. Lanjutkan dengan tanda tangan guru.'
                        : 'Jadwal kunjungan berhasil diterbitkan.'),
            ];
        }, 201);
    }

    public function update(int $id): ResponseInterface
    {
        return $this->respond(function () use ($id): array {
            $actor = PklAccess::actor();
            if ($actor === null || PklAccess::role($actor['role']) !== 'teacher') {
                throw new RuntimeException('Hanya guru pembimbing yang dapat mengubah kunjungan.', 403);
            }
            $version = $this->positive($this->inputValue('version', ''));
            $rawSignature = $this->inputValue('signature', '');
            $signaturePng = is_string($rawSignature) && trim($rawSignature) !== ''
                ? AttendanceSignature::png($rawSignature)
                : null;
            $mode = trim((string) $this->inputValue('mode', ''));
            $data = VisitRules::normalize($this->payload(), $signaturePng !== null || $mode === 'result');
            $removeAttachment = (string) $this->inputValue('remove_attachment', '0') === '1';

            [$uploadOk, $uploadError, $attachment] = $this->handleOptionalUpload();
            if (! $uploadOk) {
                throw new InvalidArgumentException($uploadError);
            }

            try {
                $result = (new VisitModel())->updateVisit($id, (int) $actor['id'], $version, $data, $attachment, $removeAttachment, $signaturePng);
            } catch (\Throwable $exception) {
                remove_visit_attachment($attachment['path'] ?? null);
                throw $exception;
            }
            remove_visit_attachment($result['removed_attachment'] ?? null);

            return [
                'visit' => $this->serializeVisit($result['visit'], (int) $actor['id'], 'teacher'),
                'message' => $signaturePng !== null
                    ? 'Hasil kunjungan disimpan, ditandatangani, dan menunggu pengesahan pembimbing PKL.'
                    : ($data['summary'] !== null
                        ? 'Hasil kunjungan berhasil disimpan. Lanjutkan dengan tanda tangan guru.'
                        : 'Jadwal kunjungan berhasil diperbarui.'),
            ];
        });
    }

    public function delete(int $id): ResponseInterface
    {
        return $this->respond(function () use ($id): array {
            $actor = PklAccess::actor();
            if ($actor === null || PklAccess::role($actor['role']) !== 'teacher') {
                throw new RuntimeException('Hanya guru pembimbing yang dapat menghapus draf kunjungan.', 403);
            }
            $removedAttachment = (new VisitModel())->deleteDraft($id, (int) $actor['id']);
            remove_visit_attachment($removedAttachment);

            return ['message' => 'Draf kunjungan berhasil dihapus.'];
        });
    }

    public function sign(int $id): ResponseInterface
    {
        return $this->respond(function () use ($id): array {
            $actor = PklAccess::actor();
            if ($actor === null) {
                throw new RuntimeException('Sesi pengguna tidak valid.', 401);
            }
            $role = PklAccess::role($actor['role']);
            if (! in_array($role, ['teacher', 'supervisor'], true)) {
                throw new RuntimeException('Anda tidak berwenang menandatangani kunjungan.', 403);
            }
            $version = $this->positive($this->inputValue('version', ''));
            $png = AttendanceSignature::png($this->inputValue('signature', ''));
            $feedback = $role === 'supervisor'
                ? VisitRules::normalizeFeedback($this->inputValue('supervisor_feedback', ''), false)
                : null;

            $visit = (new VisitModel())->signVisit($id, (int) $actor['id'], $role, $version, $png, $feedback);

            return [
                'visit' => $this->serializeVisit($visit, (int) $actor['id'], $role),
                'message' => $role === 'supervisor'
                    ? 'Kunjungan telah disahkan oleh kedua pihak.'
                    : 'Kunjungan berhasil ditandatangani dan dikirim ke pembimbing PKL.',
            ];
        });
    }

    public function revision(int $id): ResponseInterface
    {
        return $this->respond(function () use ($id): array {
            $actor = PklAccess::actor();
            if ($actor === null || PklAccess::role($actor['role']) !== 'supervisor') {
                throw new RuntimeException('Hanya pembimbing PKL yang dapat meminta revisi kunjungan.', 403);
            }
            $version = $this->positive($this->inputValue('version', ''));
            $feedback = VisitRules::normalizeFeedback($this->inputValue('supervisor_feedback', ''), true);

            $visit = (new VisitModel())->requestRevision($id, (int) $actor['id'], $version, (string) $feedback);

            return [
                'visit' => $this->serializeVisit($visit, (int) $actor['id'], 'supervisor'),
                'message' => 'Permintaan revisi kunjungan berhasil dikirim ke guru pembimbing.',
            ];
        });
    }

    public function history(int $id): ResponseInterface
    {
        return $this->respond(function () use ($id): array {
            $model = new VisitModel();
            $visit = $model->findDetailed($id);
            if ($visit === null) {
                throw new RuntimeException('Kunjungan tidak ditemukan.', 404);
            }
            if (! PklAccess::canAccessVisit($visit)) {
                throw new RuntimeException('Anda tidak berwenang melihat riwayat kunjungan ini.', 403);
            }
            return ['history' => $model->history($id)];
        });
    }

    public function signatureImage(int $id): ResponseInterface
    {
        // Serve only signatures matching the active visit version; superseded drawings stay private.
        $row = db_connect()->table('pkl_visit_signatures sig')
            ->select('sig.signature_png, v.teacher_id, v.supervisor_id, v.status')
            ->join('pkl_visits v', 'v.id = sig.visit_id AND v.version = sig.visit_version')
            ->where('sig.id', $id)
            ->get()->getRowArray();
        if ($row === null || ! PklAccess::canAccessVisit($row)) {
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

    private function payload(): array
    {
        return [
            'visit_date' => $this->inputValue('visit_date', ''),
            'supervisor_id' => $this->inputValue('supervisor_id', ''),
            'student_ids' => $this->inputValue('student_ids', ''),
            'location' => $this->inputValue('location', ''),
            'agenda' => $this->inputValue('agenda', ''),
            'summary' => $this->inputValue('summary', ''),
            'follow_up' => $this->inputValue('follow_up', ''),
        ];
    }

    private function serializeVisit(array $visit, int $actorId, string $role): array
    {
        $visit['visit_date_label'] = format_id_datetime($visit['visit_date'] . ' 00:00:00');
        $visit['created_at_label'] = format_id_datetime($visit['created_at'] ?? null);
        $visit['updated_at_label'] = format_id_datetime($visit['updated_at'] ?? null);
        if ($visit['teacher_signature'] !== null) {
            $visit['teacher_signature']['signed_at_label'] = format_id_datetime($visit['teacher_signature']['signed_at']);
        }
        if ($visit['supervisor_signature'] !== null) {
            $visit['supervisor_signature']['signed_at_label'] = format_id_datetime($visit['supervisor_signature']['signed_at']);
        }
        $visit['can_edit'] = $role === 'teacher' && VisitRules::canTeacherEdit($visit, $actorId);
        $visit['can_write_result'] = $role === 'teacher' && VisitRules::canTeacherWriteResult($visit, $actorId);
        $visit['can_delete'] = $role === 'teacher' && VisitRules::canTeacherDelete($visit, $actorId);
        $visit['can_sign'] = $role === 'teacher'
            ? VisitRules::canTeacherSign($visit, $actorId)
            : VisitRules::canSupervisorSign($visit, $actorId);
        $visit['can_request_revision'] = $role === 'supervisor' && VisitRules::canSupervisorRequestRevision($visit, $actorId);
        $visit['print_url'] = '/visits/' . (int) $visit['id'] . '/print';
        unset($visit['attachment_path']);
        return $visit;
    }

    private function positive(mixed $value): int
    {
        if ((! is_string($value) && ! is_int($value)) || ! preg_match('/^[1-9]\d{0,8}$/D', trim((string) $value))) {
            throw new InvalidArgumentException('Versi dokumen kunjungan tidak valid. Muat ulang halaman.');
        }
        return (int) trim((string) $value);
    }

    /** @return array{0: bool, 1: string, 2: ?array{path: string, name: string, mime: string}} */
    private function handleOptionalUpload(): array
    {
        $file = $this->request->getFile('attachment');
        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return [true, '', null];
        }
        if (! $file->isValid()) {
            return [false, 'Berkas lampiran gagal diunggah. Coba pilih ulang berkas.', null];
        }
        if ($file->getSize() > self::MAX_UPLOAD_BYTES) {
            return [false, 'Ukuran berkas lampiran maksimal 5 MB.', null];
        }
        $mimeType = (string) $file->getMimeType();
        if (! array_key_exists($mimeType, self::ALLOWED_MIME_TYPES)) {
            return [false, 'Format lampiran harus berupa gambar JPG, PNG, WebP, atau dokumen PDF.', null];
        }
        $uploadDir = WRITEPATH . 'uploads/visits';
        if (! is_dir($uploadDir) && ! mkdir($uploadDir, 0775, true) && ! is_dir($uploadDir)) {
            return [false, 'Direktori penyimpanan lampiran tidak tersedia.', null];
        }
        $ext = self::ALLOWED_MIME_TYPES[$mimeType];
        $randomName = bin2hex(random_bytes(16)) . '.' . $ext;
        $clientName = mb_substr(trim((string) $file->getClientName()), 0, 200);
        if ($clientName === '') {
            $clientName = 'lampiran.' . $ext;
        }
        if (! $file->move($uploadDir, $randomName)) {
            return [false, 'Gagal menyimpan berkas lampiran.', null];
        }

        return [true, '', [
            'path' => $randomName,
            'name' => $clientName,
            'mime' => $mimeType,
        ]];
    }

    private function respond(callable $action, int $success = 200): ResponseInterface
    {
        try {
            return $this->jsonOk($action(), $success);
        } catch (InvalidArgumentException $exception) {
            return $this->jsonError($exception->getMessage(), 422);
        } catch (RuntimeException $exception) {
            $code = (int) $exception->getCode();
            if (! in_array($code, [401, 403, 404, 409, 422, 500], true)) {
                throw $exception;
            }
            return $this->jsonError($exception->getMessage(), $code);
        }
    }
}
