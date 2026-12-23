<?php

namespace App\Filters;

use App\Models\UserModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $session = session();
        $isApi   = $this->expectsJson($request);

        if ($session->get('is_logged_in') !== true || ! $session->get('user_id')) {
            if ($isApi) {
                return service('response')
                    ->setStatusCode(401)
                    ->setJSON([
                        'ok'      => false,
                        'code'    => 'UNAUTHENTICATED',
                        'message' => 'Sesi Anda telah berakhir. Silakan masuk kembali.',
                    ]);
            }

            return redirect()->to('/login');
        }

        // Re-check active status against DB so deactivated accounts lose access immediately.
        $user = (new UserModel())->findActiveById((int) $session->get('user_id'));
        if ($user === null) {
            $session->destroy();
            if ($isApi) {
                return service('response')
                    ->setStatusCode(401)
                    ->setJSON([
                        'ok'      => false,
                        'code'    => 'UNAUTHENTICATED',
                        'message' => 'Akun tidak aktif. Silakan masuk kembali.',
                    ]);
            }

            return redirect()->to('/login');
        }

        $currentVersion = (int) ($user['auth_version'] ?? 0);
        $sessionVersion = $session->get('auth_version');
        if (($sessionVersion === null || (int) $sessionVersion !== $currentVersion)) {
            $session->destroy();
            if ($isApi) {
                return service('response')
                    ->setStatusCode(401)
                    ->setJSON([
                        'ok'      => false,
                        'code'    => 'UNAUTHENTICATED',
                        'message' => 'Sesi Anda telah berakhir karena perubahan keamanan akun. Silakan masuk kembali.',
                    ]);
            }

            return redirect()->to('/login');
        }

        $session->set([
            'user_name'     => $user['name'],
            'user_username' => $user['username'] ?? '',
            'user_email'    => $user['email'],
            'role'          => \App\Libraries\PklAccess::role($user['role']),
            'is_coordinator' => (int) ($user['is_coordinator'] ?? 0),
            'auth_version'  => $currentVersion,
        ]);

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }

    private function expectsJson(RequestInterface $request): bool
    {
        $path = ltrim($request->getUri()->getPath(), '/');
        if (str_starts_with($path, 'api/')) {
            return true;
        }

        return $request instanceof IncomingRequest && $request->isAJAX();
    }
}
