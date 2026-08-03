<?php

namespace App\Controllers;

use App\Models\BranchModel;
use App\Models\RoleModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class ProfileController extends BaseController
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
     * Displays the current session user's own profile. The user is always
     * identified from the session, never from a URL/request parameter, so
     * there is no way to view or edit anyone else's account from here.
     */
    public function index()
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        $user = $this->userModel->find(session()->get('user_id'));

        if ($user === null) {
            // The session refers to a user that no longer exists (e.g.
            // deleted by an admin in another session) - the session itself
            // is stale, so discard it rather than show broken data.
            session()->destroy();

            return redirect()->to('/login');
        }

        $role   = $this->roleModel->find($user['role_id']);
        $branch = $this->branchModel->find($user['branch_id']);

        $data = [
            'title'      => 'My Profile',
            'user'       => $user,
            'roleName'   => $role['name'] ?? 'Unknown',
            'branchName' => $branch['name'] ?? 'Unknown',
        ];

        return view('profile/index', $data);
    }

    /**
     * Updates the session user's own name/email only. Role, branch, and
     * status are never part of the submitted data, so UserModel::updateUser()
     * leaves them completely untouched (see cleanValidationRules()).
     */
    public function update(): RedirectResponse
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        $userId = session()->get('user_id');

        $data = [
            'name'  => $this->request->getPost('name'),
            'email' => $this->request->getPost('email'),
        ];

        if (! $this->userModel->updateUser($userId, $data)) {
            return redirect()->to('/profile')
                ->withInput()
                ->with('profileErrors', $this->userModel->errors());
        }

        // Keep the session's cached display name in sync, since the
        // navbar reads user_name directly from session rather than
        // re-querying the database on every page load.
        session()->set('user_name', $data['name']);

        return redirect()->to('/profile')->with('success', 'Profile updated successfully.');
    }

    /**
     * Changes the session user's own password via UserModel::updatePassword(),
     * which verifies the current password before allowing the change.
     */
    public function changePassword(): RedirectResponse
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        $userId = session()->get('user_id');

        $updated = $this->userModel->updatePassword(
            $userId,
            $this->request->getPost('current_password'),
            $this->request->getPost('new_password'),
            $this->request->getPost('confirm_password'),
        );

        if (! $updated) {
            return redirect()->to('/profile')->with('passwordErrors', $this->userModel->errors());
        }

        return redirect()->to('/profile')->with('success', 'Password changed successfully.');
    }
}
