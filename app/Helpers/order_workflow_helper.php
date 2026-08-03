<?php

if (! function_exists('order_workflow_transitions')) {
    /**
     * The single source of truth for the Order status workflow:
     *
     *   Pending -> Awaiting Approval -> Approved -> Packed -> Shipped -> Delivered
     *   Awaiting Approval -> Rejected -> Pending (reopen for correction/resubmission)
     *   (Pending|Awaiting Approval|Approved|Packed) -> Cancelled
     *
     * Keyed by current status, each entry maps a target status to the list
     * of role IDs (1 = Admin, 2 = Staff, 3 = Branch Manager, 4 = Inventory
     * Manager) allowed to make that specific transition. Delivered and
     * Cancelled are terminal - no further transition is ever allowed out of
     * them, which is also what makes a second "Deliver" click safe (see
     * OrderModel::transitionStatus()). Rejected has exactly one outgoing
     * transition (back to Pending) - it is deliberately not a cancellable
     * or otherwise terminal-branching state.
     *
     * Current role assignment:
     *   - Staff: create orders (always start 'pending'), edit only while
     *     pending, submit Pending -> Awaiting Approval, and may reopen a
     *     Rejected order back to Pending for correction/resubmission - the
     *     Staff request lifecycle. No approval, rejection, packing,
     *     shipping, delivery, or cancellation.
     *   - Branch Manager: the ONLY approval/cancellation role - approves or
     *     rejects requests submitted to their own branch (Awaiting Approval
     *     -> Approved/Rejected), cancels from any pre-shipment state
     *     (Pending/Awaiting Approval/Approved/Packed) for their branch, and
     *     ships/delivers their own branch's packed orders (Packed ->
     *     Shipped, Shipped -> Delivered). Never creates, edits, or deletes
     *     an order itself - see order_role_can_write().
     *   - Inventory Manager: one central user preparing approved orders for
     *     EVERY branch - Approved -> Packed only (stock-availability
     *     checked in OrderModel::transitionStatus() before packing, and the
     *     product's own branch is validated to match the order's branch).
     *     No approval, rejection, shipping, delivery, cancellation, or
     *     order creation - see order_role_can_write().
     *   - Admin: a system administrator, not an approver, canceller, or
     *     inventory operator - global order visibility for monitoring only.
     *     Deliberately granted NO transition at all, including
     *     cancellation (that supervisory override has been retired -
     *     Branch Manager is now the sole cancellation authority): not
     *     Pending -> Awaiting Approval or Rejected -> Pending (the Staff
     *     request lifecycle), not Awaiting Approval -> Approved/Rejected or
     *     any -> Cancelled (Branch Manager's approval/cancellation
     *     authority), and not Approved -> Packed / Packed -> Shipped /
     *     Shipped -> Delivered (inventory-fulfillment actions - same
     *     reasoning that excludes Admin from
     *     role_permissions()['products']/['stock_movements'] in
     *     auth_helper.php).
     * Approving/rejecting your own order is blocked for every role
     * regardless of this map - see order_can_transition().
     */
    function order_workflow_transitions(): array
    {
        return [
            'pending'           => [
                'awaiting_approval' => [2],
                'cancelled'         => [3],
            ],
            'awaiting_approval' => [
                'approved'  => [3],
                'rejected'  => [3],
                'cancelled' => [3],
            ],
            'approved'          => [
                'packed'    => [4],
                'cancelled' => [3],
            ],
            'rejected'          => [
                'pending' => [2],
            ],
            'packed'            => [
                'shipped'   => [3],
                'cancelled' => [3],
            ],
            'shipped'           => [
                'delivered' => [3],
            ],
            'delivered'         => [],
            'cancelled'         => [],
        ];
    }
}

if (! function_exists('order_actions_requiring_no_self_approval')) {
    /**
     * Target statuses whose transition may never be performed by the order's
     * own creator, no matter their role - approving or rejecting your own
     * order is never allowed. See order_is_self_action_blocked().
     */
    function order_actions_requiring_no_self_approval(): array
    {
        return ['approved', 'rejected'];
    }
}

if (! function_exists('order_is_self_action_blocked')) {
    /**
     * Whether $actingUserId is blocked from moving an order to $targetStatus
     * because they are also the order's creator ($createdBy). Only applies
     * to the approve/reject actions (order_actions_requiring_no_self_approval()) -
     * every other transition is unaffected. $createdBy/$actingUserId are
     * nullable so callers that don't have both values on hand (e.g. a bare
     * role/resource check with no specific order in play) simply get "not
     * blocked" rather than having to fake an id.
     */
    function order_is_self_action_blocked(string $targetStatus, ?int $createdBy, ?int $actingUserId): bool
    {
        if (! in_array($targetStatus, order_actions_requiring_no_self_approval(), true)) {
            return false;
        }

        return $createdBy !== null && $actingUserId !== null && $createdBy === $actingUserId;
    }
}

if (! function_exists('order_can_transition')) {
    /**
     * Whether $roleId may move an order created by $createdBy from
     * $currentStatus to $targetStatus, acting as $actingUserId. The single
     * validator every layer (Model enforcement, Controller permission gate,
     * View button visibility) must consult - never duplicate this rule
     * elsewhere. Folds in both the role-permission map and the no-self-
     * approval rule, so a single true/false answer is always authoritative.
     *
     * $createdBy/$actingUserId are optional: omit them (or pass null) when
     * checking a transition in the abstract, with no specific order/actor in
     * play - the self-approval rule then simply doesn't apply.
     */
    function order_can_transition(string $currentStatus, string $targetStatus, int $roleId, ?int $createdBy = null, ?int $actingUserId = null): bool
    {
        $allowedRoles = order_workflow_transitions()[$currentStatus][$targetStatus] ?? [];

        if (! in_array($roleId, $allowedRoles, true)) {
            return false;
        }

        return ! order_is_self_action_blocked($targetStatus, $createdBy, $actingUserId);
    }
}

if (! function_exists('order_allowed_transitions')) {
    /**
     * Every target status $roleId may move an order at $currentStatus into
     * right now, acting as $actingUserId on an order created by $createdBy.
     * Used by the Orders list view to render only the action buttons that
     * are actually allowed - a disallowed transition (including one blocked
     * only by the no-self-approval rule) must never even appear as a button.
     * Delegates entirely to order_can_transition() so this can never drift
     * out of sync with the authoritative check.
     *
     * @return list<string>
     */
    function order_allowed_transitions(string $currentStatus, int $roleId, ?int $createdBy = null, ?int $actingUserId = null): array
    {
        $targets = order_workflow_transitions()[$currentStatus] ?? [];

        return array_values(array_filter(
            array_keys($targets),
            static fn (string $target): bool => order_can_transition($currentStatus, $target, $roleId, $createdBy, $actingUserId),
        ));
    }
}

if (! function_exists('order_role_can_approve')) {
    /**
     * Whether $roleId is one of the roles that can ever approve/reject an
     * order (used to gate dashboard "awaiting approval" visibility - kept in
     * sync with order_workflow_transitions()['awaiting_approval']'s
     * 'approved'/'rejected' role lists above; not re-derived from the map
     * itself since a named, documented function is clearer at the dashboard
     * call site than an inline array_merge over map internals).
     *
     * Branch Manager only - Admin no longer approves/rejects orders (see
     * order_workflow_transitions()'s class comment).
     */
    function order_role_can_approve(int $roleId): bool
    {
        return $roleId === 3;
    }
}

if (! function_exists('order_role_can_write')) {
    /**
     * Whether $roleId may create, edit, or delete an order (the
     * still-'pending'-only write actions - see OrderController::store()/
     * update()/delete()), as distinct from merely viewing the Orders list
     * (module access, see role_permissions()['orders']) or performing a
     * workflow transition (see order_can_transition() /
     * order_workflow_transitions()).
     *
     * Staff (2) is the only order-creating/-editing/-deleting role. Branch
     * Manager (3) is order-approval/fulfillment only (approve, reject,
     * cancel, ship, deliver - see order_workflow_transitions()), never a
     * request originator, so is deliberately excluded here even though it
     * still has its own full set of transitions below. Inventory Manager
     * (4) may never create, edit, or delete an order - only view the list
     * and make its one allowed transition (Approved -> Packed). Admin (1)
     * is order-monitoring only - global read-only visibility, no write
     * actions and no transitions at all (see order_workflow_transitions()
     * - Admin appears in none of its entries).
     */
    function order_role_can_write(int $roleId): bool
    {
        return $roleId === 2;
    }
}

if (! function_exists('order_status_label')) {
    /**
     * The display label for a stored (lowercase) status value.
     */
    function order_status_label(string $status): string
    {
        return [
            'pending'           => 'Pending',
            'awaiting_approval' => 'Awaiting Approval',
            'approved'          => 'Approved',
            'rejected'          => 'Rejected',
            'packed'            => 'Packed',
            'shipped'           => 'Shipped',
            'delivered'         => 'Delivered',
            'cancelled'         => 'Cancelled',
        ][$status] ?? ucfirst($status);
    }
}

if (! function_exists('order_status_badge_class')) {
    /**
     * The Bootstrap badge class for a stored (lowercase) status value, used
     * consistently everywhere an order's status is displayed.
     */
    function order_status_badge_class(string $status): string
    {
        return [
            'pending'           => 'bg-warning text-dark',
            'awaiting_approval' => 'bg-info text-dark',
            'approved'          => 'bg-primary',
            'rejected'          => 'bg-danger',
            'packed'            => 'bg-primary',
            'shipped'           => 'bg-dark',
            'delivered'         => 'bg-success',
            'cancelled'         => 'bg-secondary',
        ][$status] ?? 'bg-secondary';
    }
}
