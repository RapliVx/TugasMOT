<?php

namespace App\Controllers;

use CodeIgniter\HTTP\RedirectResponse;

class Home extends BaseController
{
    public function index(): RedirectResponse
    {
        $session = session();

        if ($session->get('is_logged_in') === true) {
            return $session->get('role') === 'admin'
                ? redirect()->to('/admin/monitor')
                : redirect()->to('/tasks');
        }

        return redirect()->to('/login');
    }
}
