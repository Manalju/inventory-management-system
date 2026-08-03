<?php
helper(['form', 'url', 'auth']);

// Presentation-only status styling. Deliberately covers the full intended
// order workflow (not just the statuses that exist today) so new statuses
// added later automatically get a sensible badge instead of falling
// through to "no data displayed" - the section above only ever renders
// statuses actually returned by the model, this just decides their color.
$statusBadges = [
    'pending'           => 'bg-secondary',
    'awaiting_approval' => 'bg-info text-dark',
    'approved'          => 'bg-primary',
    'rejected'          => 'bg-danger',
    'packed'            => 'bg-primary',
    'shipped'           => 'bg-primary',
    'delivered'         => 'bg-success',
    'cancelled'         => 'bg-secondary',
];

// Phase 3: a compact, accurate stand-in for the old single product_name/sku
// cell now that an order can hold more than one product line - built from
// the order's real order_items ($recentOrdersItems, fetched by
// ReportsController::index() via OrderItemModel::getItemsForOrders()),
// never from the legacy single product_id column.
$summarizeOrderItems = static function (array $items): string {
    if ($items === []) {
        return '—';
    }

    $first = trim((string) ($items[0]['product_name'] ?? '')) ?: 'Unknown product';
    $extra = count($items) - 1;

    return $extra > 0 ? "{$first} +{$extra} more" : $first;
};
?>
<?= $this->extend('layouts/layout') ?>

<?= $this->section('content') ?>

<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
    <div>
        <h1 class="page-title mb-0"><i class="bi bi-bar-chart-line me-2"></i>Reports</h1>
        <p class="page-subtitle">
            <?= $branchScope === null
                ? 'Overview of inventory and order performance across all branches.'
                : 'Overview of inventory and order performance for your branch.' ?>
            <?php if ($selectedBranchName !== null) : ?>
                <span class="badge bg-light text-dark border ms-1"><?= esc($selectedBranchName) ?></span>
            <?php endif; ?>
        </p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= site_url('reports/export/low-stock?' . http_build_query([
            'low_stock_threshold' => $lowStockThreshold,
            'branch_id'           => $selectedBranchId,
            'product'             => $productSearch,
        ])) ?>" class="btn btn-outline-primary btn-sm"><i class="bi bi-download"></i> Export Low Stock CSV</a>
        <a href="<?= site_url('reports/export/orders?' . http_build_query([
            'date_from'    => $dateFrom,
            'date_to'      => $dateTo,
            'branch_id'    => $selectedBranchId,
            'product'      => $productSearch,
            'order_status' => $orderStatus,
        ])) ?>" class="btn btn-outline-primary btn-sm"><i class="bi bi-download"></i> Export Orders CSV</a>
    </div>
</div>

<?php if ($dateError !== null) : ?>
    <div class="alert alert-warning py-2" role="alert"><?= esc($dateError) ?></div>
<?php endif; ?>

<!-- Shared filter bar -->
<div class="card shadow-sm border-0 report-section">
    <div class="card-header bg-white">
        <span class="section-title"><i class="bi bi-funnel me-2"></i>Report Filters</span>
    </div>
    <div class="card-body">
        <?= form_open('reports', ['method' => 'get', 'class' => 'row g-2 align-items-end']) ?>
            <div class="col-6 col-md-2">
                <label for="date_from" class="form-label small mb-1">Date From</label>
                <input type="date" class="form-control form-control-sm" id="date_from" name="date_from" value="<?= esc($dateFrom ?? '') ?>">
            </div>
            <div class="col-6 col-md-2">
                <label for="date_to" class="form-label small mb-1">Date To</label>
                <input type="date" class="form-control form-control-sm" id="date_to" name="date_to" value="<?= esc($dateTo ?? '') ?>">
            </div>
            <div class="col-6 col-md-2">
                <label for="low_stock_threshold" class="form-label small mb-1">Low Stock Threshold</label>
                <input type="number" min="0" class="form-control form-control-sm" id="low_stock_threshold" name="low_stock_threshold" value="<?= esc((string) $lowStockThreshold) ?>">
            </div>
            <?php if ($branchScope === null) : ?>
                <div class="col-6 col-md-3">
                    <label for="branch_id" class="form-label small mb-1">Branch</label>
                    <select class="form-select form-select-sm" id="branch_id" name="branch_id">
                        <option value="">All Branches</option>
                        <?php foreach ($branches as $branch) : ?>
                            <option value="<?= esc((string) $branch['id']) ?>" <?= (string) $selectedBranchId === (string) $branch['id'] ? 'selected' : '' ?>>
                                <?= esc($branch['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <div class="col-6 col-md-2">
                <label for="product" class="form-label small mb-1">Product</label>
                <input type="text" class="form-control form-control-sm" id="product" name="product" value="<?= esc($productSearch ?? '') ?>" placeholder="Product name...">
            </div>
            <div class="col-6 col-md-2">
                <label for="type" class="form-label small mb-1">Movement Type</label>
                <select class="form-select form-select-sm" id="type" name="type">
                    <option value="">All</option>
                    <option value="in" <?= $movementType === 'in' ? 'selected' : '' ?>>IN</option>
                    <option value="out" <?= $movementType === 'out' ? 'selected' : '' ?>>OUT</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label for="order_status" class="form-label small mb-1">Order Status</label>
                <select class="form-select form-select-sm" id="order_status" name="order_status">
                    <option value="">All</option>
                    <?php foreach (['pending', 'awaiting_approval', 'approved', 'rejected', 'packed', 'shipped', 'delivered', 'cancelled'] as $statusOption) : ?>
                        <option value="<?= $statusOption ?>" <?= $orderStatus === $statusOption ? 'selected' : '' ?>><?= esc(ucfirst(str_replace('_', ' ', $statusOption))) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-auto d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-check2"></i> Apply</button>
                <a href="<?= site_url('reports') ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-counterclockwise"></i> Reset</a>
            </div>
        <?= form_close() ?>
    </div>
</div>

<!-- KPI cards -->
<div class="row g-3 report-section">
    <div class="col-6 col-md-4 col-xl">
        <div class="card stat-card shadow-sm border-0 h-100">
            <div class="card-body">
                <div class="stat-label">Total Products</div>
                <div class="stat-value"><?= esc((string) $summary['total_products']) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl">
        <div class="card stat-card shadow-sm border-0 h-100">
            <div class="card-body">
                <div class="stat-label">Total Orders</div>
                <div class="stat-value"><?= esc((string) $summary['total_orders']) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl">
        <div class="card stat-card shadow-sm border-0 h-100">
            <div class="card-body">
                <div class="stat-label">Total Stock Quantity</div>
                <div class="stat-value"><?= esc((string) $summary['total_stock_quantity']) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl">
        <div class="card stat-card shadow-sm border-0 h-100">
            <div class="card-body">
                <div class="stat-label">Low Stock Products</div>
                <div class="stat-value <?= count($lowStockProducts) > 0 ? 'text-danger' : '' ?>"><?= esc((string) count($lowStockProducts)) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl">
        <div class="card stat-card shadow-sm border-0 h-100">
            <div class="card-body">
                <div class="stat-label">Total Stock Movements</div>
                <div class="stat-value"><?= esc((string) $summary['total_stock_movements']) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl">
        <div class="card stat-card shadow-sm border-0 h-100">
            <div class="card-body">
                <div class="stat-label">Out of Stock Products</div>
                <div class="stat-value <?= $outOfStockCount > 0 ? 'text-danger' : '' ?>"><?= esc((string) $outOfStockCount) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl">
        <div class="card stat-card shadow-sm border-0 h-100">
            <div class="card-body">
                <div class="stat-label">Total Stock IN</div>
                <div class="stat-value"><?= esc((string) $stockMovementTotals['in']) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl">
        <div class="card stat-card shadow-sm border-0 h-100">
            <div class="card-body">
                <div class="stat-label">Total Stock OUT</div>
                <div class="stat-value"><?= esc((string) $stockMovementTotals['out']) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl">
        <div class="card stat-card shadow-sm border-0 h-100">
            <div class="card-body">
                <div class="stat-label">Approved Orders</div>
                <div class="stat-value"><?= esc((string) $approvedOrdersCount) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl">
        <div class="card stat-card shadow-sm border-0 h-100">
            <div class="card-body">
                <div class="stat-label">Packed Orders</div>
                <div class="stat-value"><?= esc((string) $packedOrdersCount) ?></div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 report-section">
    <!-- Order Status Overview -->
    <div class="col-lg-6">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-header bg-white"><span class="section-title"><i class="bi bi-pie-chart me-2"></i>Order Status Overview</span></div>
            <?php if (empty($ordersByStatus)) : ?>
                <div class="empty-state">
                    <i class="bi bi-inbox"></i>
                    <p>No orders found for the selected filters.</p>
                </div>
            <?php else : ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr><th>Status</th><th>Orders</th><th>Total Amount</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($ordersByStatus as $row) : ?>
                                <?php $badgeClass = $statusBadges[$row['status']] ?? 'bg-secondary'; ?>
                                <tr>
                                    <td><span class="badge <?= $badgeClass ?> text-uppercase"><?= esc($row['status']) ?></span></td>
                                    <td><?= esc((string) $row['order_count']) ?></td>
                                    <td><?= number_format((float) $row['total_amount'], 2) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Low Stock -->
    <div class="col-lg-6">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="section-title"><i class="bi bi-exclamation-triangle me-2"></i>Low Stock Products</span>
                <?php if (role_can('products')) : ?>
                    <a href="<?= site_url('products') ?>" class="small">Manage Products &rarr;</a>
                <?php endif; ?>
            </div>
            <?php if (empty($lowStockProducts)) : ?>
                <div class="empty-state">
                    <i class="bi bi-check-circle"></i>
                    <p>No low-stock products found.</p>
                </div>
            <?php else : ?>
                <div class="table-responsive" style="max-height: 320px;">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr><th>Product</th><th>SKU</th><th>Category</th><th>Branch</th><th>Qty</th><th>Level</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($lowStockProducts as $product) : ?>
                                <?php $level = $product['quantity'] <= 3 ? ['Critical', 'bg-danger'] : ['Low', 'bg-warning text-dark']; ?>
                                <tr>
                                    <td><?= esc($product['name']) ?></td>
                                    <td><?= esc($product['sku']) ?></td>
                                    <td><?= esc($product['category_name'] ?? '—') ?></td>
                                    <td><?= esc($product['branch_name'] ?? '—') ?></td>
                                    <td><?= esc((string) $product['quantity']) ?></td>
                                    <td><span class="badge <?= $level[1] ?>"><?= $level[0] ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="row g-3 report-section">
    <!-- Recent Orders -->
    <div class="col-lg-6">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="section-title"><i class="bi bi-cart3 me-2"></i>Recent Orders</span>
                <a href="<?= site_url('orders') ?>" class="small">View All Orders &rarr;</a>
            </div>
            <?php if (empty($recentOrders)) : ?>
                <div class="empty-state">
                    <i class="bi bi-inbox"></i>
                    <p>No orders found for the selected filters.</p>
                </div>
            <?php else : ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr><th>Order #</th><th>Branch</th><th>Items</th><th>Item Count</th><th>Status</th><th>Total</th><th>Created By</th><th>Date</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentOrders as $order) : ?>
                                <?php
                                    $badgeClass = $statusBadges[$order['status']] ?? 'bg-secondary';
                                    $orderItems = $recentOrdersItems[$order['id']] ?? [];
                                ?>
                                <tr>
                                    <td><?= esc($order['order_number'] ?? '—') ?></td>
                                    <td><?= esc($order['branch_name'] ?? '—') ?></td>
                                    <td><?= esc($summarizeOrderItems($orderItems)) ?></td>
                                    <td><?= esc((string) count($orderItems)) ?></td>
                                    <td><span class="badge <?= $badgeClass ?> text-uppercase"><?= esc($order['status']) ?></span></td>
                                    <td><?= number_format((float) $order['total'], 2) ?></td>
                                    <td><?= esc($order['created_by_name'] ?? '—') ?></td>
                                    <td><?= esc($order['created_at'] ?? '—') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Recent Stock Movements -->
    <div class="col-lg-6">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="section-title"><i class="bi bi-arrow-left-right me-2"></i>Recent Stock Movements</span>
                <?php if (role_can('stock_movements')) : ?>
                    <a href="<?= site_url('stock-movements') ?>" class="small">View All Stock Movements &rarr;</a>
                <?php endif; ?>
            </div>
            <?php if (empty($recentMovements)) : ?>
                <div class="empty-state">
                    <i class="bi bi-inbox"></i>
                    <p>No stock movements found for the selected filters.</p>
                </div>
            <?php else : ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr><th>Product</th><th>SKU</th><th>Type</th><th>Qty</th><th>Branch</th><th>Created By</th><th>Date</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentMovements as $movement) : ?>
                                <tr>
                                    <td><?= esc($movement['product_name'] ?? '—') ?></td>
                                    <td><?= esc($movement['product_sku'] ?? '—') ?></td>
                                    <td><span class="badge <?= $movement['type'] === 'in' ? 'bg-success' : 'bg-danger' ?> text-uppercase"><?= esc($movement['type']) ?></span></td>
                                    <td><?= esc((string) $movement['quantity']) ?></td>
                                    <td><?= esc($movement['branch_name'] ?? '—') ?></td>
                                    <td><?= esc($movement['created_by_name'] ?? '—') ?></td>
                                    <td><?= esc($movement['created_at'] ?? '—') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Product Summary -->
<div class="card shadow-sm border-0 report-section">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="section-title"><i class="bi bi-box-seam me-2"></i>Product Summary by Branch</span>
        <?php if (role_can('products')) : ?>
            <a href="<?= site_url('products') ?>" class="small">Manage Products &rarr;</a>
        <?php endif; ?>
    </div>
    <?php if (empty($productList)) : ?>
        <div class="empty-state">
            <i class="bi bi-box-seam"></i>
            <p>No products found.</p>
        </div>
    <?php else : ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead class="table-light">
                    <tr><th>Product</th><th>SKU</th><th>Category</th><th>Branch</th><th>Quantity</th><th>Price</th><th>Status</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($productList as $product) : ?>
                        <tr>
                            <td><?= esc($product['name']) ?></td>
                            <td><?= esc($product['sku']) ?></td>
                            <td><?= esc($product['category_name'] ?? '—') ?></td>
                            <td><?= esc($product['branch_name'] ?? '—') ?></td>
                            <td><?= esc((string) $product['quantity']) ?></td>
                            <td><?= number_format((float) $product['price'], 2) ?></td>
                            <td>
                                <?php $statusClass = $product['status'] === 'active' ? 'bg-success' : 'bg-secondary'; ?>
                                <span class="badge <?= $statusClass ?> text-uppercase"><?= esc($product['status'] ?? 'active') ?></span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?= $this->endSection() ?>
