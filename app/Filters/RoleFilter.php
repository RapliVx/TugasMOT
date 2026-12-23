<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class RoleFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $role = \App\Libraries\PklAccess::role();
        $allowedRoles = is_array($arguments) ? $arguments : [];
        $allowed = in_array('coordinator', $allowedRoles, true)
            ? \App\Libraries\PklAccess::isCoordinator()
            : in_array($role, array_map(\App\Libraries\PklAccess::role(...), $allowedRoles), true);

        if (! $allowed) {
            $path  = ltrim($request->getUri()->getPath(), '/');
            $isApi = str_starts_with($path, 'api/') || ($request instanceof IncomingRequest && $request->isAJAX());

            if ($isApi) {
                return service('response')
                    ->setStatusCode(403)
                    ->setJSON([
                        'ok'      => false,
                        'code'    => 'FORBIDDEN',
                        'message' => 'Anda tidak memiliki izin untuk mengakses fitur ini.',
                    ]);
            }

            return service('response')
                ->setStatusCode(403)
                ->setBody(view('errors/html/error_403'));
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
