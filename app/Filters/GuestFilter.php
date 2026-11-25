<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class GuestFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $session = session();

        if ($session->get('is_logged_in') === true) {
            $redirect = $session->get('role') === 'admin' ? '/admin/monitor' : '/tasks';
            $path     = ltrim($request->getUri()->getPath(), '/');
            $isApi    = str_starts_with($path, 'api/') || ($request instanceof IncomingRequest && $request->isAJAX());

            if ($isApi) {
                return service('response')
                    ->setStatusCode(409)
                    ->setJSON([
                        'ok'       => false,
                        'code'     => 'ALREADY_AUTHENTICATED',
                        'message'  => 'Anda sudah masuk.',
                        'redirect' => $redirect,
                    ]);
            }

            return redirect()->to($redirect);
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
