<?php

namespace App\Controllers;

use App\Models\UserModel;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

class AuthController extends BaseController
{
    public function loginForm(): string
    {
        return view('auth/login', [
            'pageTitle'      => 'Masuk',
            'loggedOutNotice' => $this->request->getGet('keluar') === '1',
        ]);
    }

    public function attemptLogin(): RedirectResponse|ResponseInterface
    {
        $email    = mb_strtolower(trim((string) $this->request->getPost('email')));
        $password = (string) $this->request->getPost('password');

        if ($email === '' || $password === '') {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Email dan kata sandi wajib diisi.');
        }

        $throttler   = Services::throttler();
        $throttleKey = 'login_' . md5($this->request->getIPAddress() . '|' . $email);

        if ($throttler->check($throttleKey, 5, MINUTE) === false) {
            $body = view('auth/login', [
                'pageTitle' => 'Masuk',
                'rateLimit' => 'Terlalu banyak percobaan login gagal. Tunggu satu menit lalu coba lagi.',
                'oldEmail'  => $email,
            ]);

            return $this->response->setStatusCode(429)->setBody($body);
        }

        $userModel = new UserModel();
        $user      = $userModel->where('email', $email)->first();

        $isValidUser = is_array($user)
            && (int) ($user['is_active'] ?? 0) === 1
            && password_verify($password, (string) ($user['password_hash'] ?? ''));

        if (! $isValidUser) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Email atau kata sandi salah.');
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

        return $user['role'] === 'admin'
            ? redirect()->to('/admin/monitor')
            : redirect()->to('/tasks');
    }

    public function logout(): RedirectResponse
    {
        session()->destroy();

        return redirect()->to('/login?keluar=1');
    }
}
