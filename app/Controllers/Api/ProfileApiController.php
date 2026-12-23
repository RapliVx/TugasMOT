<?php

namespace App\Controllers\Api;

use App\Models\TaskModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;

class ProfileApiController extends BaseApiController
{
    public function index(): ResponseInterface
    {
        $userId = (int) session()->get('user_id');
        $role   = (string) session()->get('role');

        $user      = (new UserModel())->findActiveById($userId);
        $taskModel = new TaskModel();

        $stats = \App\Libraries\PklAccess::isStaff()
            ? $taskModel->getAdminProfileStats($userId)
            : $taskModel->getStatusSummaryForUser($userId);

        return $this->jsonOk([
            'user'  => [
                'id'                  => (int) ($user['id'] ?? $userId),
                'name'                => (string) ($user['name'] ?? session()->get('user_name') ?? ''),
                'username'            => (string) ($user['username'] ?? session()->get('user_username') ?? ''),
                'email'               => (string) ($user['email'] ?? session()->get('user_email') ?? ''),
                'role'                => $role,
                'initials'            => user_initials((string) ($user['name'] ?? '')),
                'last_login_at_label' => format_id_datetime($user['last_login_at'] ?? null),
                'created_at_label'    => format_id_datetime($user['created_at'] ?? null),
            ],
            'stats' => $stats,
        ]);
    }
}
