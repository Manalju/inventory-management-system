<?php

namespace App\Controllers;

use App\Models\BranchModel;
use App\Models\OrderItemModel;
use App\Models\OrderModel;
use App\Models\ProductModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class OrderController extends BaseController
{
    protected OrderModel $orderModel;
    protected OrderItemModel $orderItemModel;
    protected ProductModel $productModel;
    protected BranchModel $branchModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);

        $this->orderModel     = new OrderModel();
        $this->orderItemModel = new OrderItemModel();
        $this->productModel   = new ProductModel();
        $this->branchModel    = new BranchModel();
    }

    public function index()
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        $scope = branch_scope_id();

        $filters = [
            'search'    => $this->request->getGet('search'),
            'status'    => $this->request->getGet('status'),
            // Non-admins are locked to their own branch regardless of the
            // query string; only Admin's own filter choice is honored.
            'branch_id' => $scope ?? $this->request->getGet('branch_id'),
            'date_from' => $this->request->getGet('date_from'),
            'date_to'   => $this->request->getGet('date_to'),
        ];

        $orders = $this->orderModel->getAllWithDetails($filters);

        $data = [
            'activePage'  => 'orders',
            'title'       => 'Orders',
            // Non-null only for a branch-scoped (non-admin) session; the
            // view uses this to decide whether to show the Branch column
            // (Admin only - a scoped session's orders are all its own
            // branch anyway).
            'branchScope' => $scope,
            'orders'      => $orders,
            // Phase 2: every order's full product line list, fetched in
            // one query for the whole page (not one query per row) - the
            // list/View-modal views use this for the "N items / first
            // product +N more" summary and the full items breakdown,
            // instead of showing just the legacy single product_id/
            // quantity columns as if that were the whole order.
            'itemsByOrder' => $this->orderItemModel->getItemsForOrders(array_column($orders, 'id')),
            'branches'    => $scope === null ? $this->branchModel->findAll() : $this->branchModel->where('id', $scope)->findAll(),
            'filters'     => $filters,
        ];

        return view('orders/index', $data);
    }

    /**
     * Shows the create form on GET, processes submission on POST.
     */
    public function create()
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        if ($deny = $this->denyIfCannotWriteOrders()) {
            return $deny;
        }

        // Branch Lifecycle Policy (INACTIVE BRANCH POLICY - Orders: Cannot
        // Create/Cannot Submit): only Staff (always branch-scoped) reaches
        // this action - see denyIfCannotWriteOrders() - so redirect before
        // the form even renders if their own branch has gone inactive. The
        // actual, non-bypassable enforcement is
        // OrderModel::validateAndResolveItems(), which store() always goes
        // through regardless of this check.
        if (! branch_scope_is_active()) {
            return redirect()->to('/orders')->with('error', 'Your branch is inactive. New orders cannot be created.');
        }

        if ($this->request->getMethod() === 'POST') {
            return $this->store();
        }

        $data = [
            'activePage' => 'orders',
            'title'      => 'Create Order',
            'products'   => $this->productsForScope(branch_scope_id()),
        ];

        return view('orders/create', $data);
    }

    /**
     * Validates and creates a new order via OrderModel::createOrder()
     * (Phase 2 multi-item signature). $scopeBranchId is always the
     * submitter's own branch here - only Staff, who always has a branch
     * scope, may reach this action (see denyIfCannotWriteOrders()) - which
     * is what lets OrderModel derive/verify branch_id from the items
     * themselves instead of trusting a posted branch_id.
     */
    protected function store(): RedirectResponse
    {
        $items = $this->collectItemsFromRequest();

        $header = [
            'created_by' => session()->get('user_id'),
            // status is deliberately absent here - every order starts life
            // as 'pending'; OrderModel::createOrder() forces this too, so
            // this is belt-and-suspenders, not the only guard.
        ];

        if ($this->orderModel->createOrder($header, $items, branch_scope_id()) === false) {
            return redirect()->back()
                ->withInput()
                ->with('errors', $this->orderModel->errors());
        }

        return redirect()->to('/orders')->with('success', 'Order created successfully.');
    }

    /**
     * Shows the edit form on GET, processes submission on POST. Only a
     * still-'pending' order may have its items edited - once the workflow
     * has moved past Pending, changing the items would no longer match
     * what a delivery would deduct, so only the workflow transition actions
     * apply from that point on. Also only the order's own creator may edit
     * it - a same-branch coworker can see it on the list but not modify it.
     */
    public function edit($id = null)
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        if ($deny = $this->denyIfCannotWriteOrders()) {
            return $deny;
        }

        $order = $this->orderModel->find($id);

        if ($order === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $this->guardBranchOwnership($order['branch_id']);

        if ($deny = $this->denyIfNotOwner($order)) {
            return $deny;
        }

        if ($order['status'] !== 'pending') {
            return redirect()->to('/orders')->with('error', 'Only pending orders can be edited. Use the workflow actions instead.');
        }

        // Same upfront redirect as create() (see there) - Cannot Edit
        // either, once the session's own branch is inactive.
        if (! branch_scope_is_active()) {
            return redirect()->to('/orders')->with('error', 'Your branch is inactive. Orders cannot be edited.');
        }

        if ($this->request->getMethod() === 'POST') {
            return $this->update($id);
        }

        // Phase 2: the order's actual current product lines, to
        // pre-populate the multi-row item form - not just the legacy
        // single product_id/quantity columns on $order.
        $items = $this->orderItemModel->getByOrderId((int) $id);

        $data = [
            'activePage' => 'orders',
            'title'      => 'Edit Order',
            'order'      => $order,
            'items'      => $items,
            // The normal active/in-branch selector list, plus (see
            // includeCurrentlySelectedProducts()) any of this order's own
            // already-selected products even if one has since been marked
            // inactive - so an existing line's product never silently
            // vanishes from its own row just because the product's status
            // changed after this order was created. The selector still
            // only ever OFFERS active products for a NEW choice; an
            // inactive product only ever appears here because a line
            // already has it selected.
            'products'   => $this->includeCurrentlySelectedProducts(
                $this->productsForScope(branch_scope_id()),
                $items,
            ),
        ];

        return view('orders/edit', $data);
    }

    /**
     * Ensures every product_id already present in $items has a matching
     * entry in $products, fetching and appending any that are missing
     * (e.g. a product marked inactive after this still-pending order was
     * created) - so Edit Order's selector never silently drops an
     * existing line's product just because it's no longer offered for a
     * brand-new selection. Never adds a product outside the edit's own
     * branch scope: a missing id is looked up with ProductModel::find(),
     * which returns the row regardless of status, but only ids that were
     * already on this order (already branch-guarded at create/edit time)
     * are ever considered.
     *
     * @param list<array<string, mixed>>                     $products
     * @param list<array{product_id: int|string}>             $items
     * @return list<array<string, mixed>>
     */
    private function includeCurrentlySelectedProducts(array $products, array $items): array
    {
        $knownIds = array_map('intval', array_column($products, 'id'));

        foreach ($items as $item) {
            $productId = (int) $item['product_id'];

            if (in_array($productId, $knownIds, true)) {
                continue;
            }

            $product = $this->productModel->find($productId);

            if ($product !== null) {
                $products[] = $product;
                $knownIds[] = $productId;
            }
        }

        return $products;
    }

    /**
     * Validates and updates an existing (still-pending, per edit() above)
     * order's product lines via OrderModel::updateOrder() (Phase 2
     * multi-item signature). Status is never accepted here - see
     * transition() for the only path that changes status.
     */
    protected function update(int $id): RedirectResponse
    {
        $items = $this->collectItemsFromRequest();

        $header = [
            'created_by' => session()->get('user_id'),
        ];

        if (! $this->orderModel->updateOrder($id, $header, $items, branch_scope_id())) {
            return redirect()->back()
                ->withInput()
                ->with('errors', $this->orderModel->errors());
        }

        return redirect()->to('/orders')->with('success', 'Order updated successfully.');
    }

    /**
     * Parses the posted items[N][product_id]/items[N][quantity] rows into
     * the plain list OrderModel::createOrder()/updateOrder() expect.
     * Each non-blank row's product_id is scope-guarded here (404 on a
     * forged cross-branch product id, same as the old single-product
     * store()/update() did) - a row left entirely blank (e.g. an unused
     * "Add Another Product" row) is passed through as-is instead, so it
     * gets OrderModel::validateAndResolveItems()'s normal per-row "select a
     * product" validation message rather than a 404.
     *
     * @return list<array{product_id: mixed, quantity: mixed}>
     */
    private function collectItemsFromRequest(): array
    {
        $rawItems = $this->request->getPost('items') ?? [];
        $items    = [];

        foreach (array_values($rawItems) as $rawItem) {
            $productId = $rawItem['product_id'] ?? null;

            if ($productId !== null && $productId !== '') {
                $this->guardProductWithinScope($productId);
            }

            $items[] = [
                'product_id' => $productId,
                'quantity'   => $rawItem['quantity'] ?? null,
            ];
        }

        return $items;
    }

    /**
     * A redirect back to the Orders list with a permission-denied flash
     * message if $order wasn't created by the current session's user, or
     * null if the caller may proceed. Distinct from guardBranchOwnership()
     * (which hides a cross-branch order behind a 404): a same-branch order
     * created by a coworker is visible on the list, so denying edit access
     * to it is a permission message, not a "doesn't exist" 404.
     */
    private function denyIfNotOwner(array $order): ?RedirectResponse
    {
        if ((int) $order['created_by'] === (int) session()->get('user_id')) {
            return null;
        }

        return redirect()->to('/orders')->with('error', 'You can only edit orders you created yourself.');
    }

    /**
     * Moves an order to the requested target status via the centralized
     * transition validator (OrderModel::transitionStatus() ->
     * order_can_transition()). POST only, same branch-ownership guard as
     * edit()/delete() - a 404 if the order isn't this non-admin's own
     * branch.
     */
    public function transition($id = null): RedirectResponse
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        $order = $this->orderModel->find($id);

        if ($order === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $this->guardBranchOwnership($order['branch_id']);

        helper('order_workflow');

        $targetStatus        = (string) $this->request->getPost('target_status');
        $roleId              = (int) session()->get('role_id');
        $userId              = (int) session()->get('user_id');
        $rejectionReason     = $this->request->getPost('rejection_reason');
        $cancellationReason  = $this->request->getPost('cancellation_reason');

        if (! $this->orderModel->transitionStatus((int) $id, $targetStatus, $roleId, $userId, $rejectionReason, $cancellationReason)) {
            $errors = $this->orderModel->errors();

            return redirect()->to('/orders')
                ->with('error', $errors['status'] ?? "Unable to update this order's status.");
        }

        return redirect()->to('/orders')->with('success', 'Order marked as ' . order_status_label($targetStatus) . '.');
    }

    /**
     * Deletes an existing order via OrderModel. Only a still-'pending'
     * order may be deleted - once the workflow has progressed (and
     * especially once Delivered has created a real stock_movements record),
     * deleting the order would silently orphan that history instead.
     */
    public function delete($id = null): RedirectResponse
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        if ($deny = $this->denyIfCannotWriteOrders()) {
            return $deny;
        }

        $order = $this->orderModel->find($id);

        if ($order === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $this->guardBranchOwnership($order['branch_id']);

        if ($order['status'] !== 'pending') {
            return redirect()->to('/orders')->with('error', 'Only pending orders can be deleted.');
        }

        $this->orderModel->deleteOrder($id);

        return redirect()->to('/orders')->with('success', 'Order deleted successfully.');
    }

    /**
     * A redirect back to the Orders list with a permission-denied flash
     * message if the current session's role isn't allowed to create, edit,
     * or delete orders (Inventory Manager - view-only, see
     * order_role_can_write()), or null if the caller may proceed. Workflow
     * transitions don't need this - order_can_transition() already excludes
     * Inventory Manager on its own.
     */
    private function denyIfCannotWriteOrders(): ?RedirectResponse
    {
        helper('order_workflow');

        if (order_role_can_write((int) session()->get('role_id'))) {
            return null;
        }

        return redirect()->to('/orders')->with('error', 'You do not have permission to perform this action.');
    }

    /**
     * Throws a 404 if $recordBranchId doesn't match the current session's
     * branch scope (Admin, whose scope is null, always passes). Returning
     * 404 rather than 403 means a cross-branch order looks like it simply
     * doesn't exist, per "must not be able to see or edit another branch's
     * data, even by guessing a URL/ID."
     */
    private function guardBranchOwnership($recordBranchId): void
    {
        $scope = branch_scope_id();

        if ($scope !== null && (int) $recordBranchId !== $scope) {
            throw PageNotFoundException::forPageNotFound();
        }
    }

    /**
     * Throws a 404 if $productId doesn't exist, or belongs to a branch
     * other than the current session's scope (Admin, whose scope is null,
     * always passes).
     */
    private function guardProductWithinScope($productId): void
    {
        $scope = branch_scope_id();

        if ($scope === null) {
            return;
        }

        $product = $this->productModel->find($productId);

        if ($product === null || (int) $product['branch_id'] !== $scope) {
            throw PageNotFoundException::forPageNotFound();
        }
    }

    /**
     * The product list for the Create/Edit Order product selector: every
     * ACTIVE product for Admin (scope null), or only ACTIVE products
     * belonging to the session's own branch for a scoped (non-admin) user -
     * an inactive product must never be orderable, regardless of branch.
     * Sorted alphabetically by name for a predictable, scannable dropdown/
     * searchable-select list rather than raw insertion order.
     */
    private function productsForScope(?int $scope): array
    {
        $builder = $this->productModel->where('status', 'active');

        if ($scope !== null) {
            $builder->where('branch_id', $scope);
        }

        return $builder->orderBy('name', 'ASC')->findAll();
    }
}
