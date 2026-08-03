<?php

namespace App\Controllers;

use App\Models\BranchModel;
use App\Models\OrderItemModel;
use App\Models\OrderModel;
use App\Models\ProductModel;
use App\Models\ReportsModel;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class ReportsController extends BaseController
{
    protected ReportsModel $reportsModel;
    protected ProductModel $productModel;
    protected BranchModel $branchModel;
    protected OrderModel $orderModel;
    protected OrderItemModel $orderItemModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);

        $this->reportsModel   = new ReportsModel();
        $this->productModel   = new ProductModel();
        $this->branchModel    = new BranchModel();
        $this->orderModel     = new OrderModel();
        $this->orderItemModel = new OrderItemModel();
    }

    public function index()
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        $scope = branch_scope_id();

        [$dateFrom, $dateTo, $dateError] = $this->resolveDateRange();
        $threshold  = $this->resolveThreshold();
        $effective  = $this->resolveEffectiveBranchId($scope);

        // Extra filters, relevant mainly to the Inventory Manager's global
        // inventory reports (see role_permissions()) but harmless and
        // applied the same way for anyone reaching this globally-scoped
        // view (currently just Admin/Inventory Manager - both null-scoped,
        // see branch_scope_id()).
        $productSearch = $this->request->getGet('product');
        $movementType  = $this->request->getGet('type');
        $orderStatus   = $this->request->getGet('order_status');

        $orderStatusCounts = $this->orderModel->getStatusCounts($effective);
        $recentOrders      = $this->reportsModel->getRecentOrders(5, $dateFrom, $dateTo, $effective, $orderStatus, $productSearch);

        $data = [
            'activePage' => 'reports',
            'title'      => 'Reports',
            // Non-null only for a branch-scoped (non-admin) session; the
            // view uses this to decide whether to show the Admin-only
            // branch filter dropdown or a fixed "your branch" label.
            'branchScope'       => $scope,
            'branches'          => $scope === null ? $this->branchModel->findAll() : [],
            'selectedBranchId'  => $effective,
            'selectedBranchName' => $this->resolveBranchName($effective),

            'dateFrom'  => $dateFrom,
            'dateTo'    => $dateTo,
            'dateError' => $dateError,

            'productSearch' => $productSearch,
            'movementType'  => $movementType,
            'orderStatus'   => $orderStatus,

            'lowStockThreshold' => $threshold,
            'lowStockProducts'  => $this->reportsModel->getLowStockProducts($threshold, $effective, $productSearch),
            'outOfStockCount'   => $this->reportsModel->getOutOfStockCount($effective),
            'stockMovementTotals' => $this->reportsModel->getStockMovementTotals($effective, $dateFrom, $dateTo),
            'approvedOrdersCount' => $orderStatusCounts['approved'],
            'packedOrdersCount'   => $orderStatusCounts['packed'],

            'summary'         => $this->reportsModel->getSummary($effective, $dateFrom, $dateTo),
            'ordersByStatus'  => $this->reportsModel->getOrdersByStatus($dateFrom, $dateTo, $effective),
            'recentOrders'    => $recentOrders,
            // Phase 3: each recent order's real product line(s), fetched in
            // one batched query - see ReportsModel::getRecentOrders()'s
            // docblock for why the report query itself never joins
            // order_items directly.
            'recentOrdersItems' => $this->orderItemModel->getItemsForOrders(array_column($recentOrders, 'id')),
            'recentMovements' => $this->reportsModel->getRecentMovements(5, $dateFrom, $dateTo, $effective, $movementType, $productSearch),
            'productList'     => $this->productModel->getAllWithDetails(array_filter([
                'branch_id' => $effective,
                'search'    => $productSearch,
            ]), 10),
        ];

        return view('reports/index', $data);
    }

    /**
     * Exports the low-stock products report as CSV. Reuses the exact same
     * ReportsModel::getLowStockProducts() call and the same branch-scope
     * resolution the on-screen report uses - no separate query, no separate
     * authorization logic to drift out of sync.
     */
    public function exportLowStock()
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        $threshold = $this->resolveThreshold();
        $effective = $this->resolveEffectiveBranchId(branch_scope_id());
        $productSearch = $this->request->getGet('product');
        $products  = $this->reportsModel->getLowStockProducts($threshold, $effective, $productSearch);

        $handle = fopen('php://temp', 'w+');
        fputcsv($handle, ['ID', 'Product Name', 'SKU', 'Category', 'Branch', 'Quantity']);

        foreach ($products as $product) {
            fputcsv($handle, [
                $product['id'],
                $product['name'],
                $product['sku'],
                $product['category_name'] ?? '',
                $product['branch_name'] ?? '',
                $product['quantity'],
            ]);
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $this->response
            ->setHeader('Content-Type', 'text/csv')
            ->setHeader('Content-Disposition', 'attachment; filename="low_stock_report.csv"')
            ->setBody($csv);
    }

    /**
     * Exports every order matching the Reports page's current filters as
     * CSV - one row per order ITEM (not one row per order), so a 3-item
     * order produces 3 rows sharing the same Order Number. Reuses
     * ReportsModel::getOrdersForExport() (same filters as the on-screen
     * Recent Orders section, but with no row limit) and
     * OrderItemModel::getItemsForOrders() for the per-order line items -
     * order_items is the authoritative product/quantity/price source, same
     * as everywhere else in this pass; orders.total is still the
     * authoritative order-level total, repeated on every one of that
     * order's rows for easy spreadsheet subtotaling.
     */
    public function exportOrders()
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        [$dateFrom, $dateTo] = $this->resolveDateRange();
        $effective     = $this->resolveEffectiveBranchId(branch_scope_id());
        $productSearch = $this->request->getGet('product');
        $orderStatus   = $this->request->getGet('order_status');

        $orders       = $this->reportsModel->getOrdersForExport($dateFrom, $dateTo, $effective, $orderStatus, $productSearch);
        $itemsByOrder = $this->orderItemModel->getItemsForOrders(array_column($orders, 'id'));

        $handle = fopen('php://temp', 'w+');
        fputcsv($handle, [
            'Order Number', 'Branch', 'Product', 'SKU', 'Quantity', 'Unit Price',
            'Line Total', 'Order Total', 'Status', 'Created By', 'Created Date',
        ]);

        foreach ($orders as $order) {
            $items = $itemsByOrder[$order['id']] ?? [];

            if ($items === []) {
                // An order with no order_items rows (shouldn't normally
                // happen - see OrderModel::createOrder()) still gets one
                // row, so it isn't silently missing from the export.
                fputcsv($handle, [
                    $order['order_number'], $order['branch_name'] ?? '', '', '', '', '',
                    '', number_format((float) $order['total'], 2, '.', ''),
                    $order['status'], $order['created_by_name'] ?? '', $order['created_at'],
                ]);

                continue;
            }

            foreach ($items as $item) {
                $lineTotal = (int) $item['quantity'] * (float) $item['price'];

                fputcsv($handle, [
                    $order['order_number'],
                    $order['branch_name'] ?? '',
                    $item['product_name'] ?? '',
                    $item['product_sku'] ?? '',
                    $item['quantity'],
                    number_format((float) $item['price'], 2, '.', ''),
                    number_format($lineTotal, 2, '.', ''),
                    number_format((float) $order['total'], 2, '.', ''),
                    $order['status'],
                    $order['created_by_name'] ?? '',
                    $order['created_at'],
                ]);
            }
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $this->response
            ->setHeader('Content-Type', 'text/csv')
            ->setHeader('Content-Disposition', 'attachment; filename="orders_report.csv"')
            ->setBody($csv);
    }

    /**
     * The branch every report query should actually be restricted to. A
     * non-admin's own session branch always wins and is never taken from
     * client input; Admin may optionally narrow to one branch via
     * ?branch_id=, validated against BranchModel so an unrecognized id
     * behaves as "no filter" rather than a silently broken query.
     */
    private function resolveEffectiveBranchId(?int $sessionScope): ?int
    {
        if ($sessionScope !== null) {
            return $sessionScope;
        }

        $requested = $this->request->getGet('branch_id');

        if ($requested === null || $requested === '') {
            return null;
        }

        $branch = $this->branchModel->find((int) $requested);

        return $branch !== null ? (int) $branch['id'] : null;
    }

    /**
     * The branch name shown in the page subtitle: the Branch Manager's own
     * branch, the Admin's selected filter branch, or null for "all
     * branches".
     */
    private function resolveBranchName(?int $effective): ?string
    {
        if ($effective === null) {
            return null;
        }

        $branch = $this->branchModel->find($effective);

        return $branch['name'] ?? null;
    }

    private function resolveThreshold(): int
    {
        return (int) ($this->request->getGet('low_stock_threshold') ?: 10);
    }

    /**
     * Validates the optional date_from/date_to GET filters shared by every
     * report section. If both are valid but From is after To, the range is
     * discarded entirely (treated as "no filter") and an error message is
     * returned for display, rather than silently running a query that
     * would just return nothing.
     *
     * @return array{0: ?string, 1: ?string, 2: ?string}
     */
    private function resolveDateRange(): array
    {
        helper('filter');

        $dateFrom = $this->request->getGet('date_from');
        $dateTo   = $this->request->getGet('date_to');

        $validFrom = ! empty($dateFrom) && is_valid_filter_date($dateFrom);
        $validTo   = ! empty($dateTo) && is_valid_filter_date($dateTo);

        if ($validFrom && $validTo && $dateFrom > $dateTo) {
            return [null, null, 'Date From cannot be later than Date To. Showing all dates instead.'];
        }

        return [
            $validFrom ? $dateFrom : null,
            $validTo ? $dateTo : null,
            null,
        ];
    }
}
