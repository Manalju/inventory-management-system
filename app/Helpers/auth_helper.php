<?php

if (! function_exists('role_permissions')) {
    /**
     * Central map of which role IDs may access each named resource.
     * Role IDs (from the roles table, seeded by RoleSeeder):
     *   1 = Admin, 2 = Staff, 3 = Branch Manager, 4 = Inventory Manager.
     *
     * Per the project brief:
     *   - Admin is a system administrator and approval supervisor, NOT an
     *     inventory operator: manages users, roles, and branches, has
     *     global order visibility and approval authority, and views global
     *     reports. Deliberately excluded from Products/Categories/Stock
     *     Movements - those are day-to-day inventory operations that
     *     belong to Branch Manager/Inventory Manager, not to Admin.
     *   - Branch Manager manages inventory (products) and orders for
     *     their own branch only.
     *   - Staff is an order requester only: creates and tracks orders for
     *     their own branch; no access to user/role management, no direct
     *     Products CRUD page, and no Stock Movements access - inventory
     *     operations (including stock updates) belong entirely to Branch
     *     Manager/Inventory Manager, not Staff.
     *   - Inventory Manager handles operational inventory (Products,
     *     Categories, Stock Movements) for their own branch only, plus
     *     visibility into that branch's Orders and Reports. No
     *     Users/Branches access. Orders access is view-plus-one-transition
     *     (Approved -> Packed) for this role - module access alone doesn't
     *     distinguish that from create/edit/delete, so see
     *     order_role_can_write() and order_workflow_transitions() in
     *     order_workflow_helper.php for the actual write/transition rules.
     *
     * This is the single source of truth consulted by both the RoleAuth
     * filter (route protection) and the sidebar (link visibility), so the
     * two never drift out of sync.
     */
    function role_permissions(): array
    {
        return [
            'dashboard'       => [1, 2, 3, 4],
            // Admin deliberately excluded - inventory operations, not
            // administration/supervision. See the class-level comment above.
            'products'        => [3, 4],
            'categories'      => [4],
            'orders'          => [1, 2, 3, 4],
            // Staff (2) deliberately excluded - Staff is an order requester
            // only; all inventory operations (including stock movements)
            // belong to Branch Manager/Inventory Manager. See the
            // class-level comment above.
            'stock_movements' => [3, 4],
            'users'           => [1],
            'branches'        => [1],
            // Not part of the original brief; kept available to the roles
            // with real operational/managerial visibility (Admin, Branch
            // Manager, Inventory Manager), excluded for Staff's narrower
            // transactional scope.
            'reports'         => [1, 3, 4],
        ];
    }
}

if (! function_exists('role_can')) {
    /**
     * Whether the currently logged-in session's role may access the
     * given named resource (see role_permissions()).
     */
    function role_can(string $resource): bool
    {
        $roleId  = (int) session()->get('role_id');
        $allowed = role_permissions()[$resource] ?? [];

        return in_array($roleId, $allowed, true);
    }
}

if (! function_exists('branch_scope_id')) {
    /**
     * The branch_id the current session must be restricted to, or null if
     * the session's role has cross-branch visibility within whatever
     * modules/actions it's actually permitted to use.
     *
     * Two roles get a null (global) scope, for different reasons:
     *   - Admin (1): system-wide supervision/monitoring.
     *   - Inventory Manager (4): a deliberate business decision - one
     *     central Inventory Manager manages Products/Stock Movements, and
     *     packs approved orders, for every branch (not the existing
     *     Inventory Manager role replaced by a new one - see
     *     role_permissions()).
     *
     * IMPORTANT: a null scope is a DATA-SCOPING signal only ("don't filter
     * by branch") - it must never be treated as a module-access grant.
     * Which modules/actions a role may reach at all is decided entirely by
     * role_permissions() (via the RoleAuth filter) and
     * order_workflow_transitions() (order_workflow_helper.php), both of
     * which already exclude Admin from Products/Categories/Stock Movements
     * and from every order transition except cancellation, and exclude
     * Inventory Manager from Users/Branches and from every order
     * transition except Approved -> Packed. A controller must never infer
     * "this session may do X" purely from branch_scope_id() returning
     * null - each module's own permission/transition rules remain the
     * authority, this function only ever answers "which branch's data".
     *
     * Used by ProductController/OrderController/StockMovementController to
     * enforce branch isolation for Branch Manager/Staff: "must not be able
     * to see or edit another branch's data, even by guessing a URL/ID." A
     * single shared function so every controller applies the exact same
     * rule rather than several slightly different copies of it.
     */
    function branch_scope_id(): ?int
    {
        if (in_array((int) session()->get('role_id'), [1, 4], true)) {
            return null;
        }

        return (int) session()->get('branch_id');
    }
}

if (! function_exists('branch_scope_is_active')) {
    /**
     * Whether the current session is clear to perform new operational
     * activity (create/edit orders, products, stock movements) as far as
     * Branch Lifecycle Policy is concerned.
     *
     * A null branch_scope_id() (Admin, Inventory Manager - both globally-
     * scoped, see branch_scope_id()) is always true: those roles are
     * exempt from branch-status restrictions entirely (the "GLOBAL ROLES
     * EXCEPTION" - they manage/monitor across every branch, active or
     * not). For a branch-scoped session (Staff, Branch Manager), this
     * defers to BranchModel::isActive() - the single centralized
     * "isBranchActive()" check also used by AuthController (login),
     * ProductModel/OrderModel/StockMovementModel (server-side write
     * guards), and every "assign a branch" dropdown.
     *
     * This is a UI/UX convenience for controllers to redirect a
     * branch-scoped user away from a create/edit form early - it is NOT
     * itself the authoritative enforcement. The actual non-bypassable
     * guard against a crafted POST lives in each Model (ProductModel::
     * guardActiveBranch(), OrderModel::validateAndResolveItems()/
     * transitionStatus(), StockMovementModel::createMovement()), which
     * re-derives the target branch from trusted server-side data rather
     * than trusting the session.
     */
    function branch_scope_is_active(): bool
    {
        $scope = branch_scope_id();

        if ($scope === null) {
            return true;
        }

        return (new \App\Models\BranchModel())->isActive($scope);
    }
}
