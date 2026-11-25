<?php

namespace App\Controllers;

use App\Models\TaskModel;
use App\Models\UserModel;

class ProfileController extends BaseController
{
    public function index(): string
    {
        $userId = (int) session()->get('user_id');
        $role   = (string) session()->get('role');

        $user      = (new UserModel())->findActiveById($userId);
        $taskModel = new TaskModel();

        $stats = $role === 'admin'
            ? $taskModel->getAdminProfileStats($userId)
            : $taskModel->getStatusSummaryForUser($userId);

        return view('profile/index', [
            'pageTitle' => 'Profil',
            'activeNav' => 'profile',
            'user'      => $user,
            'stats'     => $stats,
        ]);
    }
}
