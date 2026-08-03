<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Route filter enforcing authentication and (optionally) role-based
 * authorization. Usage in Routes.php:
 *
 *   ['filter' => 'roleauth']            - login required only
 *   ['filter' => 'roleauth:products']    - login required, and the
 *                                          session's role must be allowed
 *                                          to access 'products' per
 *                                          role_permissions() (auth_helper).
 */
class RoleAuth implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        helper('auth');

        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        $resource = $arguments[0] ?? null;

        if ($resource !== null && ! role_can($resource)) {
            return service('response')
                ->setStatusCode(403)
                ->setBody(view('errors/access_denied'));
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
