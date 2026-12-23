<?php

namespace App\Controllers\Api;

use App\Libraries\UserRules;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;

class PasswordApiController extends BaseApiController
{
    public function change(): ResponseInterface
    {
        $userId = (int) session()->get('user_id');
        $model = new UserModel();
        $user = $model->find($userId);
        if (! is_array($user)) {
            return $this->jsonError('Akun tidak ditemukan.', 404);
        }

        $result = UserRules::validatePasswordChange([
            'current_password' => $this->inputValue('current_password', ''),
            'new_password'     => $this->inputValue('new_password', ''),
            'confirm_password' => $this->inputValue('confirm_password', ''),
        ]);

        if ($result['errors'] !== []) {
            return $this->jsonError('Periksa kembali kata sandi yang dimasukkan.', 422, ['errors' => $result['errors']]);
        }

        if (! password_verify($result['data']['current_password'], (string) $user['password_hash'])) {
            return $this->jsonError('Kata sandi saat ini salah.', 422, ['errors' => ['current_password' => 'Kata sandi saat ini salah.']]);
        }

        $model->db->table('users')->where('id', $userId)->update([
            'password_hash' => UserRules::hashPassword($result['data']['new_password']),
            'updated_at'    => date('Y-m-d H:i:s'),
        ]);
        $model->bumpAuthVersion($userId);

        $session = session();
        $session->set('auth_version', $model->getAuthVersion($userId));

        return $this->jsonOk([
            'message' => 'Kata sandi berhasil diperbarui. Sesi di perangkat lain telah diakhiri.',
        ]);
    }
}
