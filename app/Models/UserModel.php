<?php

namespace App\Models;

use CodeIgniter\Model;

class UserModel extends Model
{
    protected $table          = 'users';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useSoftDeletes = false;

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = '';

    protected $allowedFields = [
        'name',
        'email',
        'password_hash',
        'role_id',
        'branch_id',
        'status',
    ];

    protected $validationRules = [
        // Not a real column rule; required so the {id} placeholder in the
        // email rule below can resolve when UserController::update()
        // passes 'id' in the data array to exclude the current row.
        'id'   => 'permit_empty|integer',
        'name' => 'required|max_length[150]',
        'email' => 'required|valid_email|max_length[150]|is_unique[users.email,id,{id}]',
        // 'password' and 'confirm_password' are request-only fields, not
        // real columns (not in $allowedFields, so doProtectFields() strips
        // them before any INSERT/UPDATE runs). Kept permit_empty here so
        // the SAME rule set works for both create (password required,
        // enforced manually in createUser()) and edit (password optional).
        'password'         => 'permit_empty|min_length[6]|matches[confirm_password]',
        'confirm_password' => 'permit_empty|min_length[6]',
        'password_hash'    => 'permit_empty|max_length[255]',
        'role_id'          => 'required|integer|is_not_unique[roles.id]',
        // Not required at this rule level - branch is optional for Admin
        // and Inventory Manager (both globally-scoped, see
        // branch_scope_id()) and required for Branch Manager/Staff. That's
        // a value-dependent-on-role rule, not expressible as a static rule
        // here, so it's enforced manually in createUser()/updateUser()
        // below (see ROLES_REQUIRING_BRANCH).
        'branch_id'        => 'permit_empty|integer|is_not_unique[branches.id]',
        'status'           => 'required|in_list[active,inactive]',
    ];
    protected $validationMessages = [];
    protected $skipValidation     = false;

    /**
     * Role IDs whose users must be assigned a branch (Branch Manager,
     * Staff). Admin and Inventory Manager are deliberately excluded - both
     * are globally-scoped roles (see branch_scope_id()) and may optionally
     * have no branch.
     */
    private const ROLES_REQUIRING_BRANCH = [2, 3];

    protected BranchModel $branchModel;

    public function __construct()
    {
        parent::__construct();

        $this->branchModel = new BranchModel();
    }

    /**
     * Whether $roleId's users must be assigned a branch (Branch Manager,
     * Staff - see ROLES_REQUIRING_BRANCH). The one central place this is
     * expressed - reused here, and by AuthController's login policy, so
     * "which roles are branch-scoped" is never defined twice.
     */
    public function roleRequiresBranch(int $roleId): bool
    {
        return in_array($roleId, self::ROLES_REQUIRING_BRANCH, true);
    }

    /**
     * Creates a new user. Password is required here (unlike the base
     * validation rule, which must stay permit_empty to support optional
     * password changes on update) - checked manually before hashing.
     *
     * @return int|false Insert ID on success, false on validation failure.
     */
    public function createUser(array $data)
    {
        $passwordMissing = empty($data['password']);

        // An empty "-- Select Branch --" submission arrives as '' - store
        // that as a real NULL, not an empty string, for the (now nullable)
        // branch_id column.
        if (($data['branch_id'] ?? '') === '') {
            $data['branch_id'] = null;
        }

        // Run the standard field validation first (name, email, role_id,
        // branch_id, status, password confirmation match) so all applicable
        // errors are collected together, not hidden behind an early return.
        $isValid = $this->validate($data);

        if ($passwordMissing) {
            $this->ensureValidation();
            $this->validation->setError('password', 'The password field is required.');
            $isValid = false;
        }

        $roleId = (int) ($data['role_id'] ?? 0);

        if ($this->roleRequiresBranch($roleId) && $data['branch_id'] === null) {
            $this->ensureValidation();
            $this->validation->setError('branch_id', 'The branch field is required for this role.');
            $isValid = false;
        }

        // Branch Lifecycle Policy: a brand-new assignment (there is no
        // "existing" branch on create - every branch_id here is new) must
        // never target an inactive branch.
        if ($data['branch_id'] !== null && ! $this->branchModel->isActive((int) $data['branch_id'])) {
            $this->ensureValidation();
            $this->validation->setError('branch_id', 'Cannot assign users to an inactive branch.');
            $isValid = false;
        }

        if (! $isValid) {
            return false;
        }

        $data['password_hash'] = password_hash($data['password'], PASSWORD_DEFAULT);

        return $this->insert($data);
    }

    /**
     * Updates an existing user. If a new password was submitted, it's
     * validated (min length + confirmation match) and hashed. If left
     * blank, the password fields are dropped entirely before validation/
     * update, so the existing password_hash column is never touched.
     */
    public function updateUser(int $id, array $data): bool
    {
        $data['id'] = $id;

        if (! empty($data['password'])) {
            $data['password_hash'] = password_hash($data['password'], PASSWORD_DEFAULT);
        } else {
            unset($data['password'], $data['confirm_password'], $data['password_hash']);
        }

        // Same normalization/requirement as createUser() - see there.
        if (($data['branch_id'] ?? '') === '') {
            $data['branch_id'] = null;
        }

        if ($this->roleRequiresBranch((int) ($data['role_id'] ?? 0)) && $data['branch_id'] === null) {
            $this->ensureValidation();
            $this->validation->setError('branch_id', 'The branch field is required for this role.');

            return false;
        }

        // Branch Lifecycle Policy: only guard an actual reassignment (the
        // branch_id is being CHANGED to a different value) - editing an
        // otherwise-unrelated field (name, status, password, ...) on a
        // user whose existing branch has since gone inactive must keep
        // working, so their pre-existing assignment is never disturbed.
        $existing         = $this->find($id);
        $existingBranchId = $existing['branch_id'] ?? null;
        $branchIsChanging = (int) ($data['branch_id'] ?? 0) !== (int) ($existingBranchId ?? 0)
            || ($data['branch_id'] === null) !== ($existingBranchId === null);

        if ($branchIsChanging && $data['branch_id'] !== null && ! $this->branchModel->isActive((int) $data['branch_id'])) {
            $this->ensureValidation();
            $this->validation->setError('branch_id', 'Cannot assign users to an inactive branch.');

            return false;
        }

        return $this->update($id, $data);
    }

    /**
     * Changes a user's own password: verifies the current password,
     * requires a new one that meets length/confirmation rules, and
     * refuses to "change" it to the same password it already is.
     * Distinct from the optional-password logic in updateUser() (used by
     * an admin editing someone else, who doesn't know their password) -
     * this always requires proof of the current password first.
     */
    public function updatePassword(int $id, ?string $currentPassword, ?string $newPassword, ?string $confirmPassword): bool
    {
        $this->ensureValidation();

        $user = $this->find($id);

        if ($user === null) {
            $this->validation->setError('current_password', 'User not found.');

            return false;
        }

        if (empty($currentPassword) || ! password_verify($currentPassword, $user['password_hash'])) {
            $this->validation->setError('current_password', 'Current password is incorrect.');

            return false;
        }

        if (empty($newPassword)) {
            $this->validation->setError('new_password', 'The new password field is required.');

            return false;
        }

        if (strlen($newPassword) < 6) {
            $this->validation->setError('new_password', 'The new password field must be at least 6 characters in length.');

            return false;
        }

        if ($newPassword !== $confirmPassword) {
            $this->validation->setError('confirm_password', 'The new password field does not match the confirm password field.');

            return false;
        }

        if (password_verify($newPassword, $user['password_hash'])) {
            $this->validation->setError('new_password', 'The new password must be different from the current password.');

            return false;
        }

        return (bool) $this->update($id, ['password_hash' => password_hash($newPassword, PASSWORD_DEFAULT)]);
    }

    /**
     * Users with role and branch names resolved via join, for display
     * (the listing page). Never selects password_hash.
     */
    public function getAllWithDetails(): array
    {
        return $this->select('users.id, users.name, users.email, users.status, users.created_at, roles.name AS role_name, branches.name AS branch_name')
            ->join('roles', 'roles.id = users.role_id', 'left')
            ->join('branches', 'branches.id = users.branch_id', 'left')
            ->orderBy('users.id', 'DESC')
            ->findAll();
    }
}
