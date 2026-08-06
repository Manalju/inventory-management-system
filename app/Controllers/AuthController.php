<?php

namespace App\Controllers;


use App\Models\BranchModel;
use App\Models\RoleModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class AuthController extends BaseController
{
    protected UserModel $userModel;
    protected RoleModel $roleModel;
    protected BranchModel $branchModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);

        $this->userModel   = new UserModel();
        $this->roleModel   = new RoleModel();
        $this->branchModel = new BranchModel();
    }

    /**
     * Shows the login form on GET, processes credentials on POST.
     */
    public function login()
    {
        if ($this->isLoggedIn()) {
            return redirect()->to('/dashboard');
        }

        if ($this->request->getMethod() === 'POST') {
            return $this->attemptLogin();
        }

        return view('auth/login');
    }

    /**
     * Validates credentials and starts an authenticated session.
     */
    protected function attemptLogin(): RedirectResponse
    {
        $rules = [
            'email'    => 'required|valid_email',
            'password' => 'required|min_length[6]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()
                ->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $email    = $this->request->getPost('email');
        $password = $this->request->getPost('password');

        $user = $this->userModel->where('email', $email)->first();

        if ($user === null || ! password_verify($password, $user['password_hash'])) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Invalid email or password.');
        }

        if ($user['status'] !== 'active') {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Invalid email or password.');
        }

        // Branch Lifecycle Policy (LOGIN POLICY): a branch-scoped user
        // (Staff, Branch Manager - see UserModel::roleRequiresBranch())
        // whose assigned branch is Inactive is blocked here, server-side,
        // before any session is ever created. Admin and Inventory Manager
        // are globally-scoped roles and are deliberately exempt (the
        // "GLOBAL ROLES EXCEPTION") - they manage/monitor across every
        // branch regardless of any single branch's status, so this check
        // never applies to them.
        if ($this->userModel->roleRequiresBranch((int) $user['role_id'])) {
            $branchId = $user['branch_id'] !== null ? (int) $user['branch_id'] : null;

            if (! $this->branchModel->isActive($branchId)) {
                return redirect()->back()
                    ->withInput()
                    ->with('error', "Your branch is inactive.\nPlease contact the administrator.");
            }
        }

        $role = $this->roleModel->find($user['role_id']);

        session()->regenerate();
        session()->set([
            'user_id'    => $user['id'],
            'user_name'  => $user['name'],
            'role_id'    => $user['role_id'],
            'role_name'  => $role['name'] ?? null,
            'branch_id'  => $user['branch_id'],
            'isLoggedIn' => true,
        ]);

        return redirect()->to('/dashboard');
    }

    /**
     * Destroys the authenticated session and returns to the login page.
     */
    public function logout(): RedirectResponse
    {
        session()->destroy();

        return redirect()->to('/login');
    }

    /**
     * Whether the current session belongs to an authenticated user.
     */
    protected function isLoggedIn(): bool
    {
        return (bool) session()->get('isLoggedIn');
    }
}
