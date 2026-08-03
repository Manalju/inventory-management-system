<?php

namespace App\Controllers;

use App\Models\BranchModel;
use App\Models\RoleModel;
use App\Models\UserModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class UserController extends BaseController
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

    public function index()
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        $data = [
            'activePage' => 'users',
            'title'      => 'Users',
            'users'      => $this->userModel->getAllWithDetails(),
        ];

        return view('users/index', $data);
    }

    /**
     * Shows the create form on GET, processes submission on POST.
     */
    public function create()
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        if ($this->request->getMethod() === 'POST') {
            return $this->store();
        }

        $data = [
            'activePage' => 'users',
            'title'      => 'Create User',
            'roles'      => $this->roleModel->findAll(),
            'branches'   => $this->branchModel->findAll(),
        ];

        return view('users/create', $data);
    }

    /**
     * Validates and creates a new user via UserModel (which hashes the
     * password before storing it).
     */
    protected function store(): RedirectResponse
    {
        $data = [
            'name'             => $this->request->getPost('name'),
            'email'            => $this->request->getPost('email'),
            'password'         => $this->request->getPost('password'),
            'confirm_password' => $this->request->getPost('confirm_password'),
            'role_id'          => $this->request->getPost('role_id'),
            'branch_id'        => $this->request->getPost('branch_id'),
            'status'           => $this->request->getPost('status'),
        ];

        if ($this->userModel->createUser($data) === false) {
            return redirect()->back()
                ->withInput()
                ->with('errors', $this->userModel->errors());
        }

        return redirect()->to('/users')->with('success', 'User created successfully.');
    }

    /**
     * Shows the edit form on GET, processes submission on POST.
     */
    public function edit($id = null)
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        $user = $this->userModel->find($id);

        if ($user === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        if ($this->request->getMethod() === 'POST') {
            return $this->update($id);
        }

        $data = [
            'activePage' => 'users',
            'title'      => 'Edit User',
            'user'       => $user,
            'roles'      => $this->roleModel->findAll(),
            'branches'   => $this->branchModel->findAll(),
        ];

        return view('users/edit', $data);
    }

    /**
     * Validates and updates an existing user via UserModel. Password is
     * only re-hashed if a new one was actually submitted.
     */
    protected function update(int $id): RedirectResponse
    {
        $data = [
            'name'             => $this->request->getPost('name'),
            'email'            => $this->request->getPost('email'),
            'password'         => $this->request->getPost('password'),
            'confirm_password' => $this->request->getPost('confirm_password'),
            'role_id'          => $this->request->getPost('role_id'),
            'branch_id'        => $this->request->getPost('branch_id'),
            'status'           => $this->request->getPost('status'),
        ];

        if (! $this->userModel->updateUser($id, $data)) {
            return redirect()->back()
                ->withInput()
                ->with('errors', $this->userModel->errors());
        }

        return redirect()->to('/users')->with('success', 'User updated successfully.');
    }

    /**
     * Deletes an existing user via UserModel, refusing to let the
     * currently logged-in user delete their own account.
     */
    public function delete($id = null): RedirectResponse
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        $user = $this->userModel->find($id);

        if ($user === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        if ((int) $id === (int) session()->get('user_id')) {
            return redirect()->to('/users')->with('error', 'You cannot delete your own account while logged in.');
        }

        $this->userModel->delete($id);

        return redirect()->to('/users')->with('success', 'User deleted successfully.');
    }
}
