<?php

namespace App\Controllers\Api;

use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

class AuthApiController extends BaseApiController
{
    public function sessionInfo(): ResponseInterface
    {
        $session = session();
        if ($session->get('is_logged_in') !== true || ! $session->get('user_id')) {
            return $this->jsonOk([
                'authenticated' => false,
                'user'          => null,
            ]);
        }

        $user = (new UserModel())->findActiveById((int) $session->get('user_id'));
        if ($user === null) {
            $session->destroy();

            return $this->jsonOk([
                'authenticated' => false,
                'user'          => null,
            ]);
        }

        $session->set([
            'user_name'  => $user['name'],
            'user_email' => $user['email'],
            'role'       => $user['role'],
        ]);

        return $this->jsonOk([
            'authenticated' => true,
            'user'          => [
                'id'    => (int) $user['id'],
                'name'  => (string) $user['name'],
                'email' => (string) $user['email'],
                'role'  => (string) $user['role'],
            ],
        ]);
    }

    public function login(): ResponseInterface
    {
        $email    = mb_strtolower(trim((string) $this->inputValue('email', '')));
        $password = (string) $this->inputValue('password', '');

        if ($email === '' || $password === '') {
            return $this->jsonError('Email dan kata sandi wajib diisi.', 422);
        }

        $throttler   = Services::throttler();
        $throttleKey = 'login_' . md5($this->request->getIPAddress() . '|' . $email);

        if ($throttler->check($throttleKey, 5, MINUTE) === false) {
            return $this->jsonError(
                'Terlalu banyak percobaan login gagal. Tunggu satu menit lalu coba lagi.',
                429,
                ['code' => 'RATE_LIMITED']
            );
        }

        $userModel = new UserModel();
        $user      = $userModel->where('email', $email)->first();

        $isValidUser = is_array($user)
            && (int) ($user['is_active'] ?? 0) === 1
            && password_verify($password, (string) ($user['password_hash'] ?? ''));

        if (! $isValidUser) {
            return $this->jsonError('Email atau kata sandi salah.', 401, ['code' => 'INVALID_CREDENTIALS']);
        }

        $throttler->remove($throttleKey);

        $session = session();
        $session->regenerate(true);
        $session->set([
            'is_logged_in' => true,
            'user_id'      => (int) $user['id'],
            'user_name'    => (string) $user['name'],
            'user_email'   => (string) $user['email'],
            'role'         => (string) $user['role'],
        ]);

        $userModel->touchLastLogin((int) $user['id']);

        $redirect = $user['role'] === 'admin' ? '/admin/monitor' : '/tasks';

        return $this->jsonOk([
            'message'  => 'Berhasil masuk ke TugasMOT.',
            'redirect' => $redirect,
            'user'     => [
                'id'    => (int) $user['id'],
                'name'  => (string) $user['name'],
                'email' => (string) $user['email'],
                'role'  => (string) $user['role'],
            ],
        ]);
    }

    public function logout(): ResponseInterface
    {
        session()->destroy();

        return $this->jsonOk([
            'message'  => 'Anda telah keluar dari sesi.',
            'redirect' => '/login?keluar=1',
        ]);
    }
}
