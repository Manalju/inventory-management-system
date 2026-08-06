<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Order header. As of Phase 2, one order genuinely supports multiple
 * products - the authoritative list of what's actually in an order is
 * order_items (see OrderItemModel), not this table.
 *
 * LEGACY COMPATIBILITY FIELDS: 'product_id', 'quantity', and 'unit_price'
 * on THIS table are retained deliberately (not dropped - see this phase's
 * brief) and are always kept mirroring the order's FIRST order_items row
 * (see createOrder()/updateOrder()). They exist only so any remaining code
 * that still reads a single product straight off an orders row (none
 * should after this phase - grep the codebase for '$order[\'product_id\']'
 * before adding a new one) keeps seeing a sensible value instead of stale
 * or null data. Nothing in this class ever treats them as the source of
 * truth for stock deduction, pack-time validation, totals, or display -
 * order_items is authoritative for all of that. Do not add new features
 * that read these three columns directly; read via
 * OrderItemModel::getByOrderId()/getOrderItemsWithProductDetails() instead.
 */
class OrderModel extends Model
{
    protected $table          = 'orders';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useSoftDeletes = false;

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = '';

    protected $allowedFields = [
        'branch_id',
        'created_by',
        'status',
        'total',
        'order_number',
        // Legacy compatibility only - see class docblock. Always mirrors
        // the order's first order_items row.
        'product_id',
        'quantity',
        'unit_price',
        'submitted_at',
        'submitted_by',
        'approved_at',
        'approved_by',
        'rejected_at',
        'rejected_by',
        'rejection_reason',
        'packed_at',
        'packed_by',
        'shipped_at',
        'shipped_by',
        'delivered_at',
        'delivered_by',
        'cancelled_at',
        'cancelled_by',
        'cancellation_reason',
    ];

    protected $validationRules = [
        // Not a real column rule; required so the {id} placeholder can
        // resolve on updates (see ProductModel/CategoryModel for the
        // same pattern).
        'id'          => 'permit_empty|integer',
        'branch_id'   => 'required|integer|is_not_unique[branches.id]',
        'created_by'  => 'required|integer|is_not_unique[users.id]',
        'product_id'  => 'required|integer|is_not_unique[products.id]',
        'quantity'    => 'required|integer|greater_than[0]',
        'unit_price'  => 'permit_empty|decimal',
        'total'       => 'permit_empty|decimal',
        // Full order workflow: Pending -> Awaiting Approval -> Approved ->
        // Packed -> Shipped -> Delivered, plus Rejected (-> Pending to
        // reopen) and Cancelled (see order_workflow_helper.php for the
        // allowed-transition rules enforced by transitionStatus() below).
        'status'           => 'required|in_list[pending,awaiting_approval,approved,rejected,packed,shipped,delivered,cancelled]',
        'order_number'     => 'permit_empty|max_length[50]',
        'submitted_at'     => 'permit_empty|valid_date',
        'submitted_by'     => 'permit_empty|integer|is_not_unique[users.id]',
        'approved_at'      => 'permit_empty|valid_date',
        'approved_by'      => 'permit_empty|integer|is_not_unique[users.id]',
        'rejected_at'      => 'permit_empty|valid_date',
        'rejected_by'      => 'permit_empty|integer|is_not_unique[users.id]',
        'rejection_reason' => 'permit_empty|max_length[1000]',
        'packed_at'        => 'permit_empty|valid_date',
        'packed_by'        => 'permit_empty|integer|is_not_unique[users.id]',
        'shipped_at'       => 'permit_empty|valid_date',
        'shipped_by'       => 'permit_empty|integer|is_not_unique[users.id]',
        'delivered_at'     => 'permit_empty|valid_date',
        'delivered_by'     => 'permit_empty|integer|is_not_unique[users.id]',
        'cancelled_at'        => 'permit_empty|valid_date',
        'cancelled_by'        => 'permit_empty|integer|is_not_unique[users.id]',
        'cancellation_reason' => 'permit_empty|max_length[1000]',
    ];
    protected $validationMessages = [];
    protected $skipValidation     = false;

    protected ProductModel $productModel;
    protected StockMovementModel $stockMovementModel;
    protected OrderItemModel $orderItemModel;
    protected BranchModel $branchModel;

    public function __construct()
    {
        parent::__construct();

        $this->productModel       = new ProductModel();
        $this->stockMovementModel = new StockMovementModel();
        $this->orderItemModel     = new OrderItemModel();
        $this->branchModel        = new BranchModel();
    }

    /**
     * Creates a new order with one or more product lines (Phase 2 - true
     * multi-product orders). $items is a list of raw, untrusted rows like
     * [['product_id' => '3', 'quantity' => '2'], ...] straight from the
     * request; every item is validated and its price resolved from the
     * database here - see validateAndResolveItems(), which is the single
     * place browser-submitted product/quantity data is ever trusted from.
     *
     * $header carries only caller-known, non-item data: 'created_by'
     * (required) - branch_id is deliberately NOT accepted from the caller
     * here, it is derived from $scopeBranchId/the items themselves by
     * validateAndResolveItems() so an order can never be attributed to a
     * branch its own items don't actually belong to.
     *
     * Legacy compatibility: orders.product_id/quantity/unit_price (kept
     * per this phase's brief - see the class-level note below) are always
     * populated from the order's FIRST item, so any code path that still
     * reads those columns directly (none should remain after this phase,
     * but they stay as a safety net) keeps seeing a sensible single-item
     * view of a multi-item order rather than stale/zero data.
     *
     * Always starts life as 'pending'. The whole operation - header
     * insert, order_number assignment, and every order_items insert - is
     * one transaction; any failure at any step rolls back everything,
     * including a partially-created header row.
     *
     * @param array{created_by:int}                                   $header
     * @param list<array{product_id:mixed, quantity:mixed}>           $items
     * @return int|false Insert ID on success, false on validation failure
     *                    (see errors() - keyed 'items' for a whole-order
     *                    problem like "no items", or 'items_N' per bad row).
     */
    public function createOrder(array $header, array $items, ?int $scopeBranchId = null)
    {
        $resolved = $this->validateAndResolveItems($items, $scopeBranchId);

        if ($resolved === false) {
            return false;
        }

        $firstItem = $resolved['items'][0];

        $headerData = array_merge($header, [
            'branch_id'  => $resolved['branch_id'],
            'status'     => 'pending',
            'total'      => $resolved['total'],
            // --- Legacy compatibility fields (see class docblock) ---
            // Always mirror the order's first item.
            'product_id' => $firstItem['product_id'],
            'quantity'   => $firstItem['quantity'],
            'unit_price' => $firstItem['price'],
        ]);

        $this->db->transStart();

        $id = $this->insert($headerData);

        if ($id === false) {
            $this->db->transRollback();

            return false;
        }

        $this->update($id, ['order_number' => $this->generateOrderNumber((int) $id)]);

        $inserted = $this->orderItemModel->insertManyForOrder((int) $id, $resolved['items']);

        if (! $inserted) {
            $this->db->transRollback();

            return false;
        }

        $this->db->transComplete();

        if ($this->db->transStatus() === false) {
            return false;
        }

        return (int) $id;
    }

    /**
     * Updates an existing order's product lines (Phase 2). Recomputes
     * total server-side from the freshly-validated/priced items, then
     * replaces the order's entire order_items set to match via
     * OrderItemModel::replaceForOrder() (delete-then-insert - see its
     * docblock for why that's safe/sufficient here). Does not touch
     * status - the caller (OrderController) only allows this while the
     * order is still 'pending', and status changes must always go through
     * transitionStatus() instead.
     *
     * Legacy compatibility fields are re-synced to the (possibly changed)
     * first item, same as createOrder().
     *
     * @param array{created_by?:int}                        $header
     * @param list<array{product_id:mixed, quantity:mixed}> $items
     */
    public function updateOrder(int $id, array $header, array $items, ?int $scopeBranchId = null): bool
    {
        $resolved = $this->validateAndResolveItems($items, $scopeBranchId);

        if ($resolved === false) {
            return false;
        }

        $firstItem = $resolved['items'][0];

        $headerData = array_merge($header, [
            'id'         => $id,
            'branch_id'  => $resolved['branch_id'],
            'total'      => $resolved['total'],
            'product_id' => $firstItem['product_id'],
            'quantity'   => $firstItem['quantity'],
            'unit_price' => $firstItem['price'],
        ]);

        // status is intentionally never taken from $header here; keep
        // whatever the order's current status already is.
        unset($headerData['status']);

        $this->db->transStart();

        $updated = $this->update($id, $headerData);

        if (! $updated) {
            $this->db->transRollback();

            return false;
        }

        $synced = $this->orderItemModel->replaceForOrder($id, $resolved['items']);

        if (! $synced) {
            $this->db->transRollback();

            return false;
        }

        $this->db->transComplete();

        return (bool) $this->db->transStatus();
    }

    /**
     * Validates a raw, untrusted $items array (as posted: items[N][product_id],
     * items[N][quantity]) and resolves it into a clean, priced list - the
     * single gate every order create/edit goes through. Enforces, in one
     * pass (collecting every problem found rather than stopping at the
     * first):
     *   - at least one item
     *   - every product_id/quantity present and well-formed (quantity a
     *     positive integer)
     *   - no duplicate product within the same order
     *   - every product exists, is 'active', and (when $scopeBranchId is
     *     given - always true in practice, since only Staff, who always
     *     has a branch scope, can create/edit orders) belongs to
     *     $scopeBranchId
     *   - every item's product belongs to the SAME branch as every other
     *     item (relevant only if $scopeBranchId is ever null)
     *
     * Price is always read from the product row here - never accepted
     * from the caller - so the browser can never influence what an order
     * actually bills.
     *
     * @return array{items: list<array{product_id:int, quantity:int, price:float}>, branch_id:int, total:float}|false
     */
    private function validateAndResolveItems(array $items, ?int $scopeBranchId)
    {
        $this->ensureValidation();

        if ($items === []) {
            $this->validation->setError('items', 'Add at least one product to the order.');

            return false;
        }

        $errors        = [];
        $resolvedItems = [];
        $seenProductIds = [];
        $branchId       = $scopeBranchId;

        foreach (array_values($items) as $index => $item) {
            $rowLabel  = 'Row ' . ($index + 1);
            $productId = $item['product_id'] ?? null;
            $quantity  = $item['quantity'] ?? null;

            if ($productId === null || $productId === '' || ! ctype_digit((string) $productId)) {
                $errors[] = "{$rowLabel}: select a product.";

                continue;
            }

            if ($quantity === null || $quantity === '' || ! ctype_digit((string) $quantity) || (int) $quantity <= 0) {
                $errors[] = "{$rowLabel}: quantity must be a positive whole number.";

                continue;
            }

            $productId = (int) $productId;
            $quantity  = (int) $quantity;

            if (in_array($productId, $seenProductIds, true)) {
                $errors[] = "{$rowLabel}: this product is already in the order - combine quantities into one row instead of adding it twice.";

                continue;
            }

            $product = $this->productModel->find($productId);

            if ($product === null) {
                $errors[] = "{$rowLabel}: product not found.";

                continue;
            }

            if ($product['status'] !== 'active') {
                $errors[] = "{$rowLabel}: \"{$product['name']}\" is not active and cannot be ordered.";

                continue;
            }

            if ($scopeBranchId !== null && (int) $product['branch_id'] !== $scopeBranchId) {
                $errors[] = "{$rowLabel}: \"{$product['name']}\" does not belong to your branch.";

                continue;
            }

            if ($branchId === null) {
                $branchId = (int) $product['branch_id'];
            } elseif ((int) $product['branch_id'] !== $branchId) {
                // Only reachable when $scopeBranchId was null (no session
                // branch to already pin everything to) - every item must
                // still belong to one single, same branch.
                $errors[] = "{$rowLabel}: \"{$product['name']}\" belongs to a different branch than the rest of this order.";

                continue;
            }

            $seenProductIds[] = $productId;
            $resolvedItems[]  = [
                'product_id' => $productId,
                'quantity'   => $quantity,
                'price'      => (float) $product['price'],
            ];
        }

        if ($errors !== []) {
            foreach ($errors as $i => $message) {
                $this->validation->setError('items_' . $i, $message);
            }

            return false;
        }

        if ($resolvedItems === [] || $branchId === null) {
            $this->validation->setError('items', 'Add at least one product to the order.');

            return false;
        }

        // Branch Lifecycle Policy (INACTIVE BRANCH POLICY - Orders: Cannot
        // Create/Cannot Edit/Cannot Submit): every item already resolved
        // to this one shared branch id (enforced above), so a single
        // check here covers the whole order - re-derived from the items
        // themselves, never trusted from the request, so a crafted POST
        // cannot bypass it by omitting/forging a branch id.
        if (! $this->branchModel->isActive($branchId)) {
            $this->validation->setError('items', 'This branch is inactive and cannot be ordered from.');

            return false;
        }

        $total = array_sum(array_map(
            static fn (array $item): float => $item['quantity'] * $item['price'],
            $resolvedItems,
        ));

        return ['items' => $resolvedItems, 'branch_id' => $branchId, 'total' => $total];
    }

    /**
     * Deletes an order together with its order_items row(s), atomically.
     * Added alongside phase-1 order_items support - the order_items FK is
     * already ON DELETE CASCADE at the schema level (see
     * CreateOrderItems migration), but items are still deleted explicitly
     * first so this doesn't depend silently on that. Does not change
     * OrderController::delete()'s existing permission/status/branch
     * checks, which all run before this is ever called.
     */
    public function deleteOrder(int $id): bool
    {
        $this->db->transStart();

        $this->orderItemModel->deleteForOrder($id);
        $this->delete($id);

        $this->db->transComplete();

        return (bool) $this->db->transStatus();
    }

    /**
     * The single entry point for every order status change. Enforces the
     * centralized order_can_transition() rule (role permission AND the
     * no-self-approval rule both live there - never trust a client-chosen
     * target status without it), requires a non-empty $rejectionReason for
     * the -> rejected transition and a non-empty $cancellationReason for
     * the -> cancelled transition, and applies each target status's side
     * effects atomically inside one transaction:
     *
     *   1. Conditionally flips status to $targetStatus, matching both the
     *      order's id AND its expected current status. If another request
     *      already changed it first, this affects 0 rows and the whole
     *      attempt is rejected - this is what makes a duplicate/concurrent
     *      "Deliver" click safe: the second attempt can never see the
     *      order as still 'shipped' once the first has committed. Same
     *      protection applies to every other transition, not just Deliver -
     *      including a duplicate Cancel, since 'cancelled' has no outgoing
     *      transitions in order_workflow_transitions() (terminal).
     *   2. For Packed: verifies available stock (read-only - the actual
     *      deduction stays exclusively at Delivered, unchanged). Insufficient
     *      stock rolls back the whole transaction, including the status flip.
     *   3. For Delivered specifically: re-checks available stock, deducts
     *      it, and inserts the resulting stock_movements(type=out) row.
     *      Insufficient stock rolls back the whole transaction, including
     *      the status flip from step 1 - the order stays 'shipped'.
     *   4. Stamps the audit *_at/*_by column pair for whichever stage was
     *      just entered (submitted/approved/rejected/packed/shipped/
     *      delivered/cancelled) - see auditFieldsFor().
     *
     * @return bool True on success; false with $this->errors() populated
     *              on an invalid transition, a self-approval attempt, a
     *              missing rejection/cancellation reason, a lost race, or
     *              insufficient stock.
     */
    public function transitionStatus(int $id, string $targetStatus, int $roleId, int $userId, ?string $rejectionReason = null, ?string $cancellationReason = null): bool
    {
        helper('order_workflow');

        $order = $this->find($id);

        if ($order === null) {
            return false;
        }

        // Branch Lifecycle Policy (INACTIVE BRANCH POLICY - Orders: Cannot
        // Approve/Reject/Pack/Ship/Deliver/Cancel): an inactive branch is
        // closed for ALL new operational activity, including every
        // workflow transition on its existing (already-pending/approved/
        // ...) orders - not just new order creation. This is the single
        // centralized gate every transition (regardless of role or target
        // status) passes through before order_can_transition() is even
        // consulted, so it can never be bypassed by a crafted POST to this
        // action.
        if (! $this->branchModel->isActive((int) $order['branch_id'])) {
            $this->ensureValidation();
            $this->validation->setError('status', 'This branch is inactive; workflow actions are disabled.');

            return false;
        }

        $createdBy = (int) $order['created_by'];

        if (! order_can_transition($order['status'], $targetStatus, $roleId, $createdBy, $userId)) {
            $this->ensureValidation();

            if (order_is_self_action_blocked($targetStatus, $createdBy, $userId)) {
                $this->validation->setError('status', 'You cannot approve or reject an order you created yourself.');
            } else {
                $this->validation->setError('status', 'This status change is not allowed.');
            }

            return false;
        }

        if ($targetStatus === 'rejected' && trim((string) $rejectionReason) === '') {
            $this->ensureValidation();
            $this->validation->setError('status', 'A rejection reason is required.');

            return false;
        }

        if ($targetStatus === 'cancelled' && trim((string) $cancellationReason) === '') {
            $this->ensureValidation();
            $this->validation->setError('status', 'A cancellation reason is required.');

            return false;
        }

        $this->db->transStart();

        $flipped = $this->applyConditionalStatusUpdate($id, $order['status'], $targetStatus);

        if (! $flipped) {
            $this->db->transRollback();
            $this->ensureValidation();
            $this->validation->setError('status', 'This order has already changed status; please refresh and try again.');

            return false;
        }

        // Phase 2: every item-level side effect (pack's stock check,
        // delivery's stock check + deduction) operates over the order's
        // full order_items set, never just the legacy single
        // product_id/quantity columns - see the class docblock.
        if ($targetStatus === 'packed') {
            $items = $this->orderItemModel->getByOrderId($id);

            if ($items === []) {
                $this->db->transRollback();
                $this->ensureValidation();
                $this->validation->setError('status', 'This order has no items to pack.');

                return false;
            }

            foreach ($items as $item) {
                // Defense-in-depth: every item's product_id is already only
                // ever set to a product of the order's own branch_id
                // (guarded at create/edit time - see
                // OrderModel::validateAndResolveItems()), so this should
                // never actually fail - but Inventory Manager packs across
                // every branch (branch_scope_id() is null for that role),
                // so re-verifying the invariant explicitly here, rather
                // than trusting it silently, costs nothing and fails
                // safely if it's ever wrong.
                $packedProduct = $this->productModel->find($item['product_id']);

                if ($packedProduct === null || (int) $packedProduct['branch_id'] !== (int) $order['branch_id']) {
                    $this->db->transRollback();
                    $this->ensureValidation();
                    $this->validation->setError('status', 'One or more of this order\'s products do not belong to the order\'s branch.');

                    return false;
                }
            }

            $insufficient = $this->findInsufficientStockItems($items);

            if ($insufficient !== []) {
                $this->db->transRollback();
                $this->rejectInsufficientStockItems($insufficient);

                return false;
            }
        }

        if ($targetStatus === 'delivered') {
            $items = $this->orderItemModel->getByOrderId($id);

            if ($items === []) {
                $this->db->transRollback();
                $this->ensureValidation();
                $this->validation->setError('status', 'This order has no items to deliver.');

                return false;
            }

            // One validation pass across every item BEFORE touching any
            // stock - if even one item is short, nothing is deducted and
            // no stock_movements rows are inserted for any item. "Never
            // partially deliver."
            $insufficient = $this->findInsufficientStockItems($items);

            if ($insufficient !== []) {
                $this->db->transRollback();
                $this->rejectInsufficientStockItems($insufficient);

                return false;
            }

            foreach ($items as $item) {
                $product = $this->productModel->find($item['product_id']);

                $this->productModel->update($product['id'], [
                    'quantity' => (int) $product['quantity'] - (int) $item['quantity'],
                ]);

                $this->stockMovementModel->insert([
                    'product_id' => $item['product_id'],
                    'type'       => 'out',
                    'quantity'   => $item['quantity'],
                    'note'       => 'Auto-deducted on delivery of order ' . ($order['order_number'] ?? ('#' . $id))
                        . ' (' . ($product['name'] ?? ('product #' . $item['product_id'])) . ')',
                    'created_by' => $userId,
                ]);
            }
        }

        $auditFields = $this->auditFieldsFor($targetStatus, $userId, $rejectionReason, $cancellationReason);

        // Reopening (-> pending) stamps nothing - see auditFieldsFor() - and
        // CI4's update() rejects an empty dataset outright, so only call it
        // when there's actually something to persist.
        if ($auditFields !== []) {
            $this->update($id, $auditFields);
        }

        $this->db->transComplete();

        return (bool) $this->db->transStatus();
    }

    /**
     * Flips an order's status only if it is still at $expectedCurrentStatus
     * - a conditional (id AND status) update whose affected-row count tells
     * the caller whether it won the race against any concurrent change.
     */
    private function applyConditionalStatusUpdate(int $id, string $expectedCurrentStatus, string $targetStatus): bool
    {
        $this->builder()
            ->where('id', $id)
            ->where('status', $expectedCurrentStatus)
            ->update(['status' => $targetStatus]);

        return $this->db->affectedRows() === 1;
    }

    /**
     * Every item (of an order's order_items) whose product currently does
     * NOT have enough quantity on hand to cover that item's quantity -
     * used to gate both Packing (read-only check) and Delivery
     * (check-then-deduct) without duplicating the lookup logic. Empty
     * return means every item has sufficient stock.
     *
     * @param list<array{product_id:int, quantity:int}> $items
     * @return list<array{name:string, requested:int, available:int}>
     */
    private function findInsufficientStockItems(array $items): array
    {
        $insufficient = [];

        foreach ($items as $item) {
            $product   = $this->productModel->find($item['product_id']);
            $available = $product['quantity'] ?? 0;

            if ($product === null || (int) $available < (int) $item['quantity']) {
                $insufficient[] = [
                    'name'      => $product['name'] ?? ('product #' . $item['product_id']),
                    'requested' => (int) $item['quantity'],
                    'available' => (int) $available,
                ];
            }
        }

        return $insufficient;
    }

    /**
     * Sets one combined, per-product validation error identifying exactly
     * which item(s) are short and by how much - e.g. "Insufficient stock
     * for Chair. Requested: 4, Available: 2." - rather than a single
     * generic message, so the acting user knows exactly what to fix.
     *
     * @param list<array{name:string, requested:int, available:int}> $insufficientItems
     */
    private function rejectInsufficientStockItems(array $insufficientItems): void
    {
        $this->ensureValidation();

        $messages = array_map(
            static fn (array $i): string => "Insufficient stock for {$i['name']}. Requested: {$i['requested']}, Available: {$i['available']}.",
            $insufficientItems,
        );

        $this->validation->setError('status', implode(' ', $messages));
    }

    /**
     * The audit column pair to stamp with the current time/acting user for
     * whichever stage $targetStatus just entered. Deliberately a single
     * latest-occurrence pair per stage (not a full history log): reopening
     * a rejected order (-> pending) intentionally stamps nothing here, so
     * the prior rejected_at/rejected_by/rejection_reason stay visible as
     * the last rejection's record until a new rejection or an approval
     * overwrites them.
     */
    private function auditFieldsFor(string $targetStatus, int $userId, ?string $rejectionReason, ?string $cancellationReason = null): array
    {
        $now = date('Y-m-d H:i:s');

        return match ($targetStatus) {
            'awaiting_approval' => ['submitted_at' => $now, 'submitted_by' => $userId],
            'approved'          => ['approved_at' => $now, 'approved_by' => $userId],
            'rejected'          => ['rejected_at' => $now, 'rejected_by' => $userId, 'rejection_reason' => $rejectionReason],
            'packed'            => ['packed_at' => $now, 'packed_by' => $userId],
            'shipped'           => ['shipped_at' => $now, 'shipped_by' => $userId],
            'delivered'         => ['delivered_at' => $now, 'delivered_by' => $userId],
            'cancelled'         => ['cancelled_at' => $now, 'cancelled_by' => $userId, 'cancellation_reason' => $cancellationReason],
            default             => [],
        };
    }

    /**
     * Orders with product, branch, and creator names resolved via join, for
     * display, optionally filtered by order number/product search, status,
     * branch, and/or a created_at date range. All filters are optional and
     * combine with AND; an empty $filters array returns every order.
     *
     * There is no separate customer entity in this schema (orders belong
     * to a branch and a creating user, not a customer), so "search by
     * order/customer information" is implemented as a search across the
     * order number, product name, and product SKU.
     *
     * @param array{search?: string|null, status?: string|null, branch_id?: string|null, date_from?: string|null, date_to?: string|null} $filters
     */
    public function getAllWithDetails(array $filters = [], ?int $limit = null): array
    {
        helper('filter');

        $builder = $this->select('orders.id, orders.order_number, orders.branch_id, orders.created_by, orders.quantity, orders.unit_price, orders.total, orders.status, orders.created_at, orders.submitted_at, orders.approved_at, orders.rejected_at, orders.rejection_reason, orders.packed_at, orders.shipped_at, orders.delivered_at, orders.cancelled_at, orders.cancellation_reason, products.name AS product_name, products.sku AS product_sku, products.quantity AS available_stock, branches.name AS branch_name, creator.name AS created_by_name, submitter.name AS submitted_by_name, approver.name AS approved_by_name, canceller.name AS cancelled_by_name')
            ->join('products', 'products.id = orders.product_id', 'left')
            ->join('branches', 'branches.id = orders.branch_id', 'left')
            ->join('users AS creator', 'creator.id = orders.created_by', 'left')
            ->join('users AS submitter', 'submitter.id = orders.submitted_by', 'left')
            ->join('users AS approver', 'approver.id = orders.approved_by', 'left')
            ->join('users AS canceller', 'canceller.id = orders.cancelled_by', 'left');

        if (! empty($filters['search'])) {
            // Phase 2: matches an order whose order_number matches, OR ANY
            // of its order_items' product name/SKU matches - not just the
            // legacy single product_id join above (which only ever
            // reflects the order's first item and would silently miss a
            // matching 2nd/3rd product in a multi-item order).
            $matchingOrderIds = array_column(
                $this->db->table('order_items')
                    ->select('order_items.order_id')
                    ->join('products', 'products.id = order_items.product_id', 'left')
                    ->groupStart()
                        ->like('products.name', $filters['search'])
                        ->orLike('products.sku', $filters['search'])
                    ->groupEnd()
                    ->get()
                    ->getResultArray(),
                'order_id',
            );

            $builder->groupStart()->like('orders.order_number', $filters['search']);

            if ($matchingOrderIds !== []) {
                $builder->orWhereIn('orders.id', $matchingOrderIds);
            }

            $builder->groupEnd();
        }

        if (! empty($filters['status'])) {
            $builder->where('orders.status', $filters['status']);
        }

        if (! empty($filters['branch_id'])) {
            $builder->where('orders.branch_id', $filters['branch_id']);
        }

        if (! empty($filters['date_from']) && is_valid_filter_date($filters['date_from'])) {
            $builder->where('orders.created_at >=', $filters['date_from'] . ' 00:00:00');
        }

        if (! empty($filters['date_to']) && is_valid_filter_date($filters['date_to'])) {
            $builder->where('orders.created_at <=', $filters['date_to'] . ' 23:59:59');
        }

        $builder->orderBy('orders.id', 'DESC');

        if ($limit !== null) {
            $builder->limit($limit);
        }

        return $builder->findAll();
    }

    /**
     * Counts of orders per status, always returning all 8 known status keys
     * (zero-filled for statuses with no matching orders) - unlike
     * ReportsModel::getOrdersByStatus(), which is deliberately data-driven
     * for a dynamic report table, this is for a fixed set of dashboard KPI
     * tiles that must always render the same statuses.
     *
     * @return array<string, int>
     */
    public function getStatusCounts(?int $branchId = null): array
    {
        $counts = array_fill_keys(
            ['pending', 'awaiting_approval', 'approved', 'rejected', 'packed', 'shipped', 'delivered', 'cancelled'],
            0
        );

        $builder = $this->select('status')->selectCount('id', 'row_count')->groupBy('status');

        if ($branchId !== null) {
            $builder->where('branch_id', $branchId);
        }

        foreach ($builder->findAll() as $row) {
            if (array_key_exists($row['status'], $counts)) {
                $counts[$row['status']] = (int) $row['row_count'];
            }
        }

        return $counts;
    }

    /**
     * Orders currently awaiting approval, oldest submission first, with
     * product/branch/submitter names resolved via join - powers the
     * Admin/Branch Manager dashboard's "Orders Awaiting Approval" card.
     */
    public function getAwaitingApproval(?int $branchId = null, int $limit = 10): array
    {
        $builder = $this->select('orders.id, orders.order_number, orders.branch_id, orders.quantity, orders.submitted_at, products.name AS product_name, branches.name AS branch_name, submitter.name AS submitted_by_name')
            ->join('products', 'products.id = orders.product_id', 'left')
            ->join('branches', 'branches.id = orders.branch_id', 'left')
            ->join('users AS submitter', 'submitter.id = orders.submitted_by', 'left')
            ->where('orders.status', 'awaiting_approval')
            ->orderBy('orders.submitted_at', 'ASC');

        if ($branchId !== null) {
            $builder->where('orders.branch_id', $branchId);
        }

        return $builder->findAll($limit);
    }

    /**
     * Orders that have been submitted at least once (submitted_at is not
     * null), most recently submitted first, regardless of their current
     * status - powers the Admin dashboard's "Recent Approval Requests"
     * card. Includes created_by so the view can apply the same no-self-
     * approval button filtering as the Orders page (see
     * order_allowed_transitions()).
     */
    public function getRecentApprovalRequests(?int $branchId = null, int $limit = 10): array
    {
        $builder = $this->select('orders.id, orders.order_number, orders.branch_id, orders.created_by, orders.quantity, orders.status, orders.submitted_at, products.name AS product_name, branches.name AS branch_name, submitter.name AS submitted_by_name')
            ->join('products', 'products.id = orders.product_id', 'left')
            ->join('branches', 'branches.id = orders.branch_id', 'left')
            ->join('users AS submitter', 'submitter.id = orders.submitted_by', 'left')
            ->where('orders.submitted_at IS NOT NULL')
            ->orderBy('orders.submitted_at', 'DESC');

        if ($branchId !== null) {
            $builder->where('orders.branch_id', $branchId);
        }

        return $builder->findAll($limit);
    }

    /**
     * Orders currently 'approved' - ready to be packed - most recently
     * approved first, with product/branch/submitter/approver names
     * resolved via join and the product's current stock included. Powers
     * the Inventory Manager dashboard's "Recent Approved Orders" card
     * (Pack is only offered there when status is approved AND stock is
     * sufficient - both already re-checked authoritatively by
     * OrderModel::transitionStatus() regardless of what the view shows).
     */
    public function getRecentApproved(?int $branchId = null, int $limit = 10): array
    {
        $builder = $this->select('orders.id, orders.order_number, orders.branch_id, orders.created_by, orders.quantity, orders.approved_at, products.name AS product_name, products.quantity AS available_stock, branches.name AS branch_name, submitter.name AS submitted_by_name, approver.name AS approved_by_name')
            ->join('products', 'products.id = orders.product_id', 'left')
            ->join('branches', 'branches.id = orders.branch_id', 'left')
            ->join('users AS submitter', 'submitter.id = orders.submitted_by', 'left')
            ->join('users AS approver', 'approver.id = orders.approved_by', 'left')
            ->where('orders.status', 'approved')
            ->orderBy('orders.approved_at', 'DESC');

        if ($branchId !== null) {
            $builder->where('orders.branch_id', $branchId);
        }

        return $builder->findAll($limit);
    }

    private function generateOrderNumber(int $id): string
    {
        return 'ORD-' . str_pad((string) $id, 5, '0', STR_PAD_LEFT);
    }
}
