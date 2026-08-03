<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Read-only aggregation/reporting queries spanning multiple tables.
 * Unlike the other Models, this one isn't tied to a single $table - each
 * method builds its own query via $this->db->table(...), since reports
 * routinely need data from several tables at once.
 *
 * Every method that can be scoped to a branch takes an optional $branchId:
 * null means unrestricted (Admin), an int restricts the result to that one
 * branch. Callers (ReportsController) are responsible for resolving the
 * correct value - a Branch Manager's own session branch always wins, and
 * is never taken from client input.
 */
class ReportsModel extends Model
{
    protected $table = 'products';

    /**
     * The 5 headline KPI cards. Product/quantity totals reflect current
     * state (not date-ranged); order and stock-movement counts respect the
     * same optional date range as the rest of the page, so every number on
     * screen is consistent with the active filter bar.
     */
    public function getSummary(?int $branchId = null, ?string $dateFrom = null, ?string $dateTo = null): array
    {
        $productBuilder = $this->db->table('products');
        if ($branchId !== null) {
            $productBuilder->where('branch_id', $branchId);
        }
        $totalQuantityRow = $productBuilder
            ->selectSum('quantity', 'total_quantity')
            ->get()
            ->getRowArray();

        $productsCountBuilder = $this->db->table('products');
        $ordersCountBuilder   = $this->db->table('orders');
        $movementsBuilder     = $this->db->table('stock_movements')
            ->join('products', 'products.id = stock_movements.product_id', 'left');

        if ($branchId !== null) {
            $productsCountBuilder->where('branch_id', $branchId);
            $ordersCountBuilder->where('branch_id', $branchId);
            $movementsBuilder->where('products.branch_id', $branchId);
        }

        $this->applyDateRange($ordersCountBuilder, 'created_at', $dateFrom, $dateTo);
        $this->applyDateRange($movementsBuilder, 'stock_movements.created_at', $dateFrom, $dateTo);

        return [
            'total_products'        => $productsCountBuilder->countAllResults(),
            'total_orders'          => $ordersCountBuilder->countAllResults(),
            'total_stock_movements' => $movementsBuilder->countAllResults(),
            'total_stock_quantity'  => (int) ($totalQuantityRow['total_quantity'] ?? 0),
        ];
    }

    /**
     * Products at or below the given quantity threshold, for restocking,
     * optionally restricted to a single branch. Not date-ranged - stock
     * level is a current-state fact, not a historical event.
     */
    public function getLowStockProducts(int $threshold, ?int $branchId = null, ?string $productSearch = null): array
    {
        $builder = $this->db->table('products')
            ->select('products.id, products.name, products.sku, products.quantity, categories.name AS category_name, branches.name AS branch_name')
            ->join('categories', 'categories.id = products.category_id', 'left')
            ->join('branches', 'branches.id = products.branch_id', 'left')
            ->where('products.quantity <=', $threshold);

        if ($branchId !== null) {
            $builder->where('products.branch_id', $branchId);
        }

        if (! empty($productSearch)) {
            $builder->groupStart()
                ->like('products.name', $productSearch)
                ->orLike('products.sku', $productSearch)
                ->groupEnd();
        }

        return $builder->orderBy('products.quantity', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * Count of products with exactly 0 quantity, optionally restricted to a
     * single branch - not date-ranged, same reasoning as
     * getLowStockProducts(). Powers the Inventory Manager report's "Out of
     * Stock Products" KPI (duplicates ProductModel::countOutOfStock() -
     * kept here too so every Reports-page number comes from this one
     * model, consistent with the rest of this class).
     */
    public function getOutOfStockCount(?int $branchId = null): int
    {
        $builder = $this->db->table('products')->where('quantity', 0);

        if ($branchId !== null) {
            $builder->where('branch_id', $branchId);
        }

        return $builder->countAllResults();
    }

    /**
     * Total quantity moved IN and OUT (separately) across matching stock
     * movements, respecting the same optional branch/date-range filters as
     * the rest of the page. Powers the "Total Stock IN"/"Total Stock OUT"
     * KPIs.
     *
     * @return array{in: int, out: int}
     */
    public function getStockMovementTotals(?int $branchId = null, ?string $dateFrom = null, ?string $dateTo = null): array
    {
        $totals = ['in' => 0, 'out' => 0];

        foreach (['in', 'out'] as $type) {
            $builder = $this->db->table('stock_movements')
                ->selectSum('stock_movements.quantity', 'total_quantity')
                ->join('products', 'products.id = stock_movements.product_id', 'left')
                ->where('stock_movements.type', $type);

            if ($branchId !== null) {
                $builder->where('products.branch_id', $branchId);
            }

            $this->applyDateRange($builder, 'stock_movements.created_at', $dateFrom, $dateTo);

            $totals[$type] = (int) ($builder->get()->getRowArray()['total_quantity'] ?? 0);
        }

        return $totals;
    }

    /**
     * Order count and total amount, grouped by whichever statuses actually
     * exist in the data for the given range/branch. Deliberately data-driven
     * rather than a hard-coded list of statuses: if the order workflow is
     * later extended (e.g. Confirmed/Packed/Shipped/Delivered), this method
     * needs no change - it will simply start returning those rows too.
     */
    public function getOrdersByStatus(?string $dateFrom = null, ?string $dateTo = null, ?int $branchId = null): array
    {
        $builder = $this->db->table('orders')
            ->select('status')
            ->selectCount('id', 'order_count')
            ->selectSum('total', 'total_amount')
            ->groupBy('status')
            ->orderBy('status', 'ASC');

        if ($branchId !== null) {
            $builder->where('branch_id', $branchId);
        }

        $this->applyDateRange($builder, 'created_at', $dateFrom, $dateTo);

        return $builder->get()->getResultArray();
    }

    /**
     * The most recent orders with branch and creator names resolved,
     * optionally limited to a created_at date range and/or restricted to a
     * single branch, order status, and/or a product name/SKU search.
     *
     * Phase 3: this - and every other order report query in this class -
     * is deliberately never joined to the legacy single orders.product_id/
     * quantity/unit_price columns, which only ever reflect an order's FIRST
     * line and would silently misreport a multi-item order. order_items is
     * the only authoritative source for what products/quantities an order
     * actually contains (see OrderModel's class docblock); orders.total
     * remains the authoritative order-level total either way. Callers that
     * need the actual per-order item list/count (Reports/Dashboard "N items
     * / first product +N more" summaries) fetch it separately via
     * OrderItemModel::getItemsForOrders() over the returned order ids - the
     * SELECT below stays FROM orders only, one row per order, so an order
     * with several matching items is never double-counted.
     */
    public function getRecentOrders(int $limit, ?string $dateFrom = null, ?string $dateTo = null, ?int $branchId = null, ?string $status = null, ?string $productSearch = null): array
    {
        $builder = $this->db->table('orders')
            ->select('orders.id, orders.order_number, orders.status, orders.total, orders.created_at, branches.name AS branch_name, users.name AS created_by_name')
            ->join('branches', 'branches.id = orders.branch_id', 'left')
            ->join('users', 'users.id = orders.created_by', 'left')
            ->orderBy('orders.created_at', 'DESC')
            ->limit($limit);

        $this->applyOrderReportFilters($builder, $branchId, $status, $productSearch);
        $this->applyDateRange($builder, 'orders.created_at', $dateFrom, $dateTo);

        return $builder->get()->getResultArray();
    }

    /**
     * Every order matching the same filters as getRecentOrders(), but with
     * no row limit - powers the order CSV export, which must include every
     * matching order (not just the on-screen "recent 5"). Kept as a
     * separate method rather than an optional $limit=null on
     * getRecentOrders() so the on-screen report's "recent" intent and the
     * export's "everything matching" intent stay clearly distinct at the
     * call site.
     */
    public function getOrdersForExport(?string $dateFrom = null, ?string $dateTo = null, ?int $branchId = null, ?string $status = null, ?string $productSearch = null): array
    {
        $builder = $this->db->table('orders')
            ->select('orders.id, orders.order_number, orders.status, orders.total, orders.created_at, branches.name AS branch_name, users.name AS created_by_name')
            ->join('branches', 'branches.id = orders.branch_id', 'left')
            ->join('users', 'users.id = orders.created_by', 'left')
            ->orderBy('orders.created_at', 'DESC');

        $this->applyOrderReportFilters($builder, $branchId, $status, $productSearch);
        $this->applyDateRange($builder, 'orders.created_at', $dateFrom, $dateTo);

        return $builder->get()->getResultArray();
    }

    /**
     * The branch/status/product filters shared by getRecentOrders() and
     * getOrdersForExport(). The product filter resolves to the set of
     * order ids having at least one matching order_items row (product name
     * or SKU), via a derived subquery joined to products - never a join of
     * order_items into $builder itself, which is what keeps this a
     * one-row-per-order result even when an order has several items and/or
     * several of them match. An empty match set filters to a
     * never-matching id (0) rather than an empty whereIn(), which some
     * drivers render as invalid SQL.
     */
    private function applyOrderReportFilters($builder, ?int $branchId, ?string $status, ?string $productSearch): void
    {
        if ($branchId !== null) {
            $builder->where('orders.branch_id', $branchId);
        }

        if (! empty($status)) {
            $builder->where('orders.status', $status);
        }

        if (! empty($productSearch)) {
            $matchingOrderIds = array_column(
                $this->db->table('order_items')
                    ->select('order_items.order_id')
                    ->join('products', 'products.id = order_items.product_id', 'left')
                    ->groupStart()
                        ->like('products.name', $productSearch)
                        ->orLike('products.sku', $productSearch)
                    ->groupEnd()
                    ->get()
                    ->getResultArray(),
                'order_id',
            );

            $builder->whereIn('orders.id', $matchingOrderIds === [] ? [0] : $matchingOrderIds);
        }
    }

    /**
     * The most recent stock movements with product, branch, and creator
     * names resolved, optionally limited to a created_at date range and/or
     * restricted to a single branch (via the product each movement moves -
     * stock_movements has no branch_id column of its own), movement type,
     * and/or product name search.
     */
    public function getRecentMovements(int $limit, ?string $dateFrom = null, ?string $dateTo = null, ?int $branchId = null, ?string $type = null, ?string $productSearch = null): array
    {
        $builder = $this->db->table('stock_movements')
            ->select('stock_movements.id, stock_movements.type, stock_movements.quantity, stock_movements.created_at, products.name AS product_name, products.sku AS product_sku, branches.name AS branch_name, users.name AS created_by_name')
            ->join('products', 'products.id = stock_movements.product_id', 'left')
            ->join('branches', 'branches.id = products.branch_id', 'left')
            ->join('users', 'users.id = stock_movements.created_by', 'left')
            ->orderBy('stock_movements.created_at', 'DESC')
            ->limit($limit);

        if ($branchId !== null) {
            $builder->where('products.branch_id', $branchId);
        }

        if (! empty($type)) {
            $builder->where('stock_movements.type', $type);
        }

        if (! empty($productSearch)) {
            $builder->groupStart()
                ->like('products.name', $productSearch)
                ->orLike('products.sku', $productSearch)
                ->groupEnd();
        }

        $this->applyDateRange($builder, 'stock_movements.created_at', $dateFrom, $dateTo);

        return $builder->get()->getResultArray();
    }

    /**
     * Applies an optional [$dateFrom, $dateTo] range to $column on
     * $builder, using the shared is_valid_filter_date() validator
     * (invalid input is silently ignored, same as Search & Filters).
     */
    private function applyDateRange($builder, string $column, ?string $dateFrom, ?string $dateTo): void
    {
        helper('filter');

        if (! empty($dateFrom) && is_valid_filter_date($dateFrom)) {
            $builder->where($column . ' >=', $dateFrom . ' 00:00:00');
        }

        if (! empty($dateTo) && is_valid_filter_date($dateTo)) {
            $builder->where($column . ' <=', $dateTo . ' 23:59:59');
        }
    }
}
