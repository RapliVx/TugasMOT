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
        if ($user === null || (int) ($session->get('auth_version') ?? -1) !== (int) ($user['auth_version'] ?? 0)) {
            $session->destroy();

            return $this->jsonOk([
                'authenticated' => false,
                'user'          => null,
            ]);
        }

        $session->set([
            'user_name'     => $user['name'],
            'user_username' => $user['username'] ?? '',
            'user_email'    => $user['email'],
            'role'          => \App\Libraries\PklAccess::role($user['role']),
            'is_coordinator' => (int) ($user['is_coordinator'] ?? 0),
            'auth_version'  => (int) ($user['auth_version'] ?? 0),
        ]);

        return $this->jsonOk([
            'authenticated' => true,
            'user'          => [
                'id'       => (int) $user['id'],
                'name'     => (string) $user['name'],
                'username' => (string) ($user['username'] ?? ''),
                'email'    => (string) $user['email'],
                'role'     => \App\Libraries\PklAccess::role($user['role']),
                'is_coordinator' => \App\Libraries\PklAccess::isCoordinator(),
                'capabilities' => \App\Libraries\PklAccess::capabilities(),
            ],
        ]);
    }

    public function login(): ResponseInterface
    {
        $rawIdentifier = $this->inputValue('identifier', null);
        if ($rawIdentifier === null || trim((string) $rawIdentifier) === '') {
            $rawIdentifier = $this->inputValue('email', '');
        }
        $identifier = mb_strtolower(trim((string) $rawIdentifier));
        $password   = (string) $this->inputValue('password', '');

        if ($identifier === '' || $password === '') {
            return $this->jsonError('Email/username dan kata sandi wajib diisi.', 422);
        }

        $throttler     = Services::throttler();
        $ipAddress     = $this->request->getIPAddress();
        $throttleIpKey = 'login_ip_' . md5($ipAddress);
        $throttleKey   = 'login_' . md5($ipAddress . '|' . $identifier);

        if ($throttler->check($throttleIpKey, 20, MINUTE) === false) {
            return $this->jsonError(
                'Terlalu banyak percobaan login dari alamat IP ini. Tunggu satu menit lalu coba lagi.',
                429,
                ['code' => 'RATE_LIMITED']
            );
        }

        if ($throttler->check($throttleKey, 5, MINUTE) === false) {
            return $this->jsonError(
                'Terlalu banyak percobaan login gagal. Tunggu satu menit lalu coba lagi.',
                429,
                ['code' => 'RATE_LIMITED']
            );
        }

        $userModel = new UserModel();
        $user      = $userModel->findForLogin($identifier);

        $isValidUser = is_array($user)
            && (int) ($user['is_active'] ?? 0) === 1
            && password_verify($password, (string) ($user['password_hash'] ?? ''));

        if (! $isValidUser) {
            return $this->jsonError('Identitas akun atau kata sandi salah.', 401, ['code' => 'INVALID_CREDENTIALS']);
        }

        $throttler->remove($throttleKey);

        $session = session();
        $session->regenerate(true);
        $session->set([
            'is_logged_in'  => true,
            'user_id'       => (int) $user['id'],
            'user_name'     => (string) $user['name'],
            'user_username' => (string) ($user['username'] ?? ''),
            'user_email'    => (string) $user['email'],
            'role'          => \App\Libraries\PklAccess::role($user['role']),
            'is_coordinator' => (int) ($user['is_coordinator'] ?? 0),
            'auth_version'  => (int) ($user['auth_version'] ?? 0),
        ]);

        $previousLoginAt = ! empty($user['last_login_at']) ? (string) $user['last_login_at'] : '1970-01-01 00:00:00';
        $session->set('notification_last_seen_' . (int) $user['id'], $previousLoginAt);

        $userModel->touchLastLogin((int) $user['id']);

        $redirect = \App\Libraries\PklAccess::role($user['role']) !== 'student' ? '/admin/dashboard' : '/journal';

        return $this->jsonOk([
            'message'  => 'Berhasil masuk ke TugasMOT.',
            'redirect' => $redirect,
            'user'     => [
                'id'       => (int) $user['id'],
                'name'     => (string) $user['name'],
                'username' => (string) ($user['username'] ?? ''),
                'email'    => (string) $user['email'],
                'role'     => \App\Libraries\PklAccess::role($user['role']),
                'is_coordinator' => \App\Libraries\PklAccess::isCoordinator(),
                'capabilities' => \App\Libraries\PklAccess::capabilities(),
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
