<?php

namespace App\Controllers;

use App\Models\BranchModel;
use App\Models\CategoryModel;
use App\Models\OrderItemModel;
use App\Models\OrderModel;
use App\Models\ProductModel;
use App\Models\StockMovementModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

/**
 * Three genuinely different dashboards share this one controller/view pair
 * (reusing the page rather than building three separate ones), picked by
 * role - NOT by branch_scope_id() alone, since Admin and Inventory Manager
 * both resolve to a null (global) scope for entirely different reasons and
 * need entirely different content (see branch_scope_id()'s doc comment in
 * auth_helper.php):
 *   - Admin (1): system-wide monitoring only - no product/stock/approval
 *     KPIs, no actionable buttons.
 *   - Inventory Manager (4): global inventory KPIs across every branch,
 *     with an explicit Branch filter, and Pack actions.
 *   - Branch Manager/Staff (3/2): the original branch-scoped dashboard,
 *     unchanged.
 */
class DashboardController extends BaseController
{
    protected ProductModel $productModel;
    protected CategoryModel $categoryModel;
    protected UserModel $userModel;
    protected OrderModel $orderModel;
    protected OrderItemModel $orderItemModel;
    protected BranchModel $branchModel;
    protected StockMovementModel $stockMovementModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);

        $this->productModel       = new ProductModel();
        $this->categoryModel      = new CategoryModel();
        $this->userModel          = new UserModel();
        $this->orderModel         = new OrderModel();
        $this->orderItemModel     = new OrderItemModel();
        $this->branchModel        = new BranchModel();
        $this->stockMovementModel = new StockMovementModel();
    }

    public function index()
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        helper('order_workflow');
        $roleId = (int) session()->get('role_id');

        if ($roleId === 1) {
            return $this->adminDashboard();
        }

        if ($roleId === 4) {
            return $this->inventoryManagerDashboard();
        }

        return $this->branchScopedDashboard($roleId);
    }

    /**
     * Admin: system-wide monitoring only. No product/category/stock-
     * movement KPIs (Admin isn't an inventory operator - see
     * role_permissions()), and no approval queue/actions (Admin no longer
     * approves/rejects orders - see order_workflow_transitions()) - just
     * global counts and a read-only "Recent Orders Across Branches" list.
     */
    private function adminDashboard()
    {
        $recentOrders = $this->orderModel->getAllWithDetails([], 10);

        $data = [
            'activePage'       => 'dashboard',
            'title'            => 'Dashboard',
            'dashboardVariant' => 'admin',

            'totalUsers'    => $this->userModel->countAllResults(),
            'totalBranches' => $this->branchModel->countAllResults(),
            // Order counts stay order counts (COUNT over the orders table
            // itself), never derived from order_items - an order with 3
            // items is still 1 order here.
            'totalOrders'   => $this->orderModel->countAllResults(),

            'orderStatusCounts' => $this->orderModel->getStatusCounts(null),
            'recentOrders'      => $recentOrders,
            // Phase 3: each recent order's real product line(s), for the
            // "N items / first product +N more" summary - not the legacy
            // single product_name the view used to show, which only ever
            // reflected an order's first item.
            'recentOrdersItems' => $this->orderItemModel->getItemsForOrders(array_column($recentOrders, 'id')),
        ];

        return view('dashboard/index', $data);
    }

    /**
     * Inventory Manager: one central user's global inventory view across
     * every branch, narrowable via an explicit Branch filter (?branch_id=)
     * that affects every KPI and both recent-activity tables alike.
     */
    private function inventoryManagerDashboard()
    {
        $selectedBranchId = $this->resolveSelectedBranchId();
        $orderStatusCounts = $this->orderModel->getStatusCounts($selectedBranchId);

        $recentApprovedOrders = $this->orderModel->getRecentApproved($selectedBranchId, 10);
        $recentApprovedItems  = $this->orderItemModel->getItemsForOrders(array_column($recentApprovedOrders, 'id'));

        $data = [
            'activePage'       => 'dashboard',
            'title'            => 'Dashboard',
            'dashboardVariant' => 'inventory_manager',
            'roleId'           => 4,
            'currentUserId'    => (int) session()->get('user_id'),

            'branches'         => $this->branchModel->where('status', 'active')->findAll(),
            'selectedBranchId' => $selectedBranchId,

            'totalProducts'      => $selectedBranchId === null
                ? $this->productModel->countAllResults()
                : $this->productModel->where('branch_id', $selectedBranchId)->countAllResults(),
            'totalStockQuantity' => $this->productModel->getTotalQuantity($selectedBranchId),
            // Same default threshold as the Reports page's low-stock filter.
            'lowStockCount'      => $this->productModel->countLowStock(10, $selectedBranchId),
            'outOfStockCount'    => $this->productModel->countOutOfStock($selectedBranchId),
            'approvedWaitingCount' => $orderStatusCounts['approved'],
            'packedCount'          => $orderStatusCounts['packed'],

            'recentApprovedOrders' => $recentApprovedOrders,
            // Phase 3: each order's real product line(s), plus (below) a
            // per-order "every item has enough stock" flag computed across
            // ALL of them - the view's old $order['available_stock'] >=
            // $order['quantity'] check only ever compared the order's
            // FIRST item, so a multi-item order missing stock on its 2nd/
            // 3rd item would have shown a "Pack" button that
            // OrderModel::transitionStatus() (the actual authority here)
            // would then correctly refuse. This is purely a display fix -
            // transitionStatus() already re-validates every item itself
            // regardless of what this button shows.
            'recentApprovedItems'  => $recentApprovedItems,
            'recentApprovedCanPack' => array_map(
                static fn (array $items): bool => array_reduce(
                    $items,
                    static fn (bool $ok, array $item): bool => $ok && (int) $item['quantity'] <= (int) ($item['available_stock'] ?? 0),
                    true,
                ) && $items !== [],
                $recentApprovedItems,
            ),
            'recentMovements'      => $this->stockMovementModel->getRecent(10, $selectedBranchId),
        ];

        return view('dashboard/index', $data);
    }

    /**
     * Branch Manager/Staff: unchanged from the original branch-scoped
     * dashboard - own-branch product/category/order/stock-movement counts,
     * Orders by Status, and (Branch Manager only) the approval queue.
     */
    private function branchScopedDashboard(int $roleId)
    {
        $scope = branch_scope_id();

        // Only Branch Manager can ever approve/reject an order now (Admin
        // no longer can - see order_role_can_approve()).
        $showApprovalQueue = order_role_can_approve($roleId);
        $awaitingApprovalOrders = $showApprovalQueue ? $this->orderModel->getAwaitingApproval($scope, 10) : [];

        $data = [
            'activePage'       => 'dashboard',
            'title'            => 'Dashboard',
            'dashboardVariant' => 'branch',
            'branchScope'      => $scope,

            'totalProducts'   => $this->productModel->where('branch_id', $scope)->countAllResults(),
            'totalCategories' => $this->categoryModel->countAllResults(),
            'totalOrders'     => $this->orderModel->where('branch_id', $scope)->countAllResults(),
            'totalMovements'  => $this->stockMovementModel->countByBranch($scope),
            'recentMovements' => $this->stockMovementModel->getRecent(5, $scope),

            'orderStatusCounts'      => $this->orderModel->getStatusCounts($scope),
            'showApprovalQueue'      => $showApprovalQueue,
            'awaitingApprovalOrders' => $awaitingApprovalOrders,
            // Phase 3: each awaiting-approval order's real product line(s).
            'awaitingApprovalItems'  => $this->orderItemModel->getItemsForOrders(array_column($awaitingApprovalOrders, 'id')),
        ];

        return view('dashboard/index', $data);
    }

    /**
     * The GET ?branch_id= value for the Inventory Manager's Branch filter,
     * validated as an existing, active branch - null (meaning "All
     * Branches") for anything missing/invalid, never trusted blindly.
     */
    private function resolveSelectedBranchId(): ?int
    {
        $requested = $this->request->getGet('branch_id');

        if ($requested === null || $requested === '') {
            return null;
        }

        $branch = $this->branchModel->find((int) $requested);

        return ($branch !== null && $branch['status'] === 'active') ? (int) $branch['id'] : null;
    }
}
