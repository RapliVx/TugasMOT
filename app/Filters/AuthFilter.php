<?php

namespace App\Filters;

use App\Models\UserModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $session = session();

        if ($session->get('is_logged_in') !== true || ! $session->get('user_id')) {
            return redirect()->to('/login');
        }

        // Re-check active status against DB so deactivated accounts lose access immediately.
        $user = (new UserModel())->findActiveById((int) $session->get('user_id'));
        if ($user === null) {
            $session->destroy();
            return redirect()->to('/login');
        }

        $session->set([
            'user_name'  => $user['name'],
            'user_email' => $user['email'],
            'role'       => $user['role'],
        ]);

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
