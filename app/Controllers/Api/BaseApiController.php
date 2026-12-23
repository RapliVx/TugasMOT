<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;

abstract class BaseApiController extends BaseController
{
    /**
     * @param array<string, mixed> $payload
     */
    protected function jsonOk(array $payload = [], int $status = 200): ResponseInterface
    {
        return $this->response
            ->setStatusCode($status)
            ->setHeader('Cache-Control', 'no-store, max-age=0')
            ->setJSON(array_merge(
                ['ok' => true],
                $payload,
                ['csrf' => $this->csrfPayload()]
            ));
    }

    /**
     * @param array<string, mixed> $extra
     */
    protected function jsonError(string $message, int $status = 400, array $extra = []): ResponseInterface
    {
        return $this->response
            ->setStatusCode($status)
            ->setHeader('Cache-Control', 'no-store, max-age=0')
            ->setJSON(array_merge(
                [
                    'ok'      => false,
                    'message' => $message,
                ],
                $extra,
                ['csrf' => $this->csrfPayload()]
            ));
    }

    /**
     * @return array{name: string, hash: string, header: string}
     */
    protected function csrfPayload(): array
    {
        return [
            'name'   => csrf_token(),
            'hash'   => csrf_hash(),
            'header' => csrf_header(),
        ];
    }

    protected function inputValue(string $key, mixed $default = null): mixed
    {
        $postVal = $this->request->getPost($key);
        if ($postVal !== null) {
            return $postVal;
        }

        $contentType = strtolower((string) $this->request->getHeaderLine('Content-Type'));
        if (str_contains($contentType, 'application/json')) {
            $json = $this->request->getJSON(true);
            if (is_array($json) && array_key_exists($key, $json)) {
                return $json[$key];
            }
        }

        return $default;
    }

    /**
     * @param array<string, mixed> $task
     * @return array<string, mixed>
     */
    protected function serializeTask(array $task, string $mode = 'user'): array
    {
        $status         = (string) ($task['status'] ?? 'pending');
        $statusMeta     = task_status_meta($status);
        $hasAttachment  = ! empty($task['attachment_path']);
        $attachmentMime = (string) ($task['attachment_mime'] ?? '');
        $completedAt    = (string) ($task['completed_at'] ?? '');

        return [
            'id'                 => (int) $task['id'],
            'user_id'            => (int) $task['user_id'],
            'title'              => (string) ($task['title'] ?? ''),
            'description'        => (string) ($task['description'] ?? ''),
            'status'             => $status,
            'status_label'       => $statusMeta['label'],
            'status_icon'        => $statusMeta['icon'],
            'status_modifier'    => $statusMeta['modifier'],
            'completed_at'       => $completedAt,
            'completed_at_label' => format_id_datetime($completedAt),
            'completed_at_input' => $completedAt !== '' ? date('Y-m-d\TH:i', strtotime($completedAt)) : '',
            'has_attachment'     => $hasAttachment,
            'attachment_name'    => (string) ($task['attachment_name'] ?? ''),
            'attachment_mime'    => $attachmentMime,
            'attachment_is_image'=> $hasAttachment && str_starts_with($attachmentMime, 'image/'),
            'attachment_url'     => $hasAttachment ? base_url('files/task/' . $task['id']) : '',
            'admin_note'         => (string) ($task['admin_note'] ?? ''),
            'verifier_name'      => (string) ($task['verifier_name'] ?? ''),
            'verified_at'        => $task['verified_at'] ?? null,
            'verified_at_label'  => format_id_datetime($task['verified_at'] ?? null),
            'member_name'        => (string) ($task['member_name'] ?? ''),
            'member_email'       => (string) ($task['member_email'] ?? ''),
            'member_initials'    => isset($task['member_name']) ? user_initials((string) $task['member_name']) : '',
            'can_edit'           => $mode === 'user' && in_array($status, ['pending', 'revision'], true),
            'can_verify'         => $mode === 'admin' && \App\Libraries\PklAccess::isSupervisor(),
            'can_delete'         => ($mode === 'admin' && \App\Libraries\PklAccess::isSupervisor()) || ($mode === 'user' && $status === 'pending'),
        ];
    }
}
