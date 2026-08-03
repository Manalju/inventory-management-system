<?php helper(['form', 'url', 'order_workflow']); ?>
<?= $this->extend('layouts/layout') ?>

<?php
    // Phase 3: a compact, accurate stand-in for the old single product_name
    // cell now that an order can hold more than one product line - never
    // built from the legacy single product_id column, which only ever
    // reflected an order's first item.
    $summarizeDashboardItems = static function (array $items): string {
        if ($items === []) {
            return '—';
        }

        $first = trim((string) ($items[0]['product_name'] ?? '')) ?: 'Unknown product';
        $extra = count($items) - 1;

        return $extra > 0 ? "{$first} +{$extra} more" : $first;
    };
?>

<?= $this->section('content') ?>

<h1 class="h4 mb-4">Dashboard</h1>

<?php if ($dashboardVariant === 'admin') : ?>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-lg-4 col-xl">
            <div class="card stat-card shadow-sm border-0 h-100">
                <div class="card-body">
                    <div class="text-muted small">Total Users</div>
                    <div class="stat-value"><?= esc((string) $totalUsers) ?></div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-4 col-xl">
            <div class="card stat-card shadow-sm border-0 h-100">
                <div class="card-body">
                    <div class="text-muted small">Total Branches</div>
                    <div class="stat-value"><?= esc((string) $totalBranches) ?></div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-4 col-xl">
            <div class="card stat-card shadow-sm border-0 h-100">
                <div class="card-body">
                    <div class="text-muted small">Total Orders</div>
                    <div class="stat-value"><?= esc((string) $totalOrders) ?></div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-white">
            <strong>Orders by Status</strong>
        </div>
        <div class="card-body">
            <div class="d-flex flex-wrap gap-3">
                <?php foreach ($orderStatusCounts as $status => $count) : ?>
                    <div class="text-center">
                        <div class="stat-value"><?= esc((string) $count) ?></div>
                        <span class="badge <?= order_status_badge_class($status) ?>"><?= esc(order_status_label($status)) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <strong>Recent Orders Across Branches</strong>
            <a href="<?= site_url('orders') ?>" class="small">View All Orders &rarr;</a>
        </div>
        <?php if (empty($recentOrders)) : ?>
            <div class="card-body">
                <div class="alert alert-light border text-muted mb-0 text-center py-3">No orders found.</div>
            </div>
        <?php else : ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Order Number</th>
                            <th>Branch</th>
                            <th>Items</th>
                            <th>Submitted By</th>
                            <th>Status</th>
                            <th>Last Updated</th>
                            <th>View</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentOrders as $order) : ?>
                            <tr>
                                <td><?= esc($order['order_number'] ?? '—') ?></td>
                                <td><?= esc($order['branch_name'] ?? '—') ?></td>
                                <td><?= esc($summarizeDashboardItems($recentOrdersItems[$order['id']] ?? [])) ?></td>
                                <td><?= esc($order['submitted_by_name'] ?? '—') ?></td>
                                <td><span class="badge <?= order_status_badge_class($order['status']) ?>"><?= esc(order_status_label($order['status'])) ?></span></td>
                                <td><?= esc($order['created_at'] ?? '—') ?></td>
                                <td><a href="<?= site_url('orders?search=' . urlencode($order['order_number'] ?? '')) ?>" class="small">View</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

<?php elseif ($dashboardVariant === 'inventory_manager') : ?>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body">
            <?= form_open('dashboard', ['method' => 'get', 'class' => 'row g-2 align-items-end']) ?>
                <div class="col-md-3">
                    <label for="branch_id" class="form-label">Branch</label>
                    <select class="form-select" id="branch_id" name="branch_id" onchange="this.form.submit()">
                        <option value="" <?= $selectedBranchId === null ? 'selected' : '' ?>>All Branches</option>
                        <?php foreach ($branches as $branch) : ?>
                            <option value="<?= esc((string) $branch['id']) ?>" <?= $selectedBranchId === (int) $branch['id'] ? 'selected' : '' ?>>
                                <?= esc($branch['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-auto">
                    <button type="submit" class="btn btn-primary">Filter</button>
                    <a href="<?= site_url('dashboard') ?>" class="btn btn-outline-secondary">All Branches</a>
                </div>
            <?= form_close() ?>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-lg-4 col-xl">
            <div class="card stat-card shadow-sm border-0 h-100">
                <div class="card-body">
                    <div class="text-muted small">Total Products</div>
                    <div class="stat-value"><?= esc((string) $totalProducts) ?></div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-4 col-xl">
            <div class="card stat-card shadow-sm border-0 h-100">
                <div class="card-body">
                    <div class="text-muted small">Total Stock Quantity</div>
                    <div class="stat-value"><?= esc((string) $totalStockQuantity) ?></div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-4 col-xl">
            <div class="card stat-card shadow-sm border-0 h-100">
                <div class="card-body">
                    <div class="text-muted small">Low Stock Products</div>
                    <div class="stat-value <?= $lowStockCount > 0 ? 'text-danger' : '' ?>"><?= esc((string) $lowStockCount) ?></div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-4 col-xl">
            <div class="card stat-card shadow-sm border-0 h-100">
                <div class="card-body">
                    <div class="text-muted small">Out of Stock Products</div>
                    <div class="stat-value <?= $outOfStockCount > 0 ? 'text-danger' : '' ?>"><?= esc((string) $outOfStockCount) ?></div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-4 col-xl">
            <div class="card stat-card shadow-sm border-0 h-100">
                <div class="card-body">
                    <div class="text-muted small">Approved Orders Waiting for Packing</div>
                    <div class="stat-value"><?= esc((string) $approvedWaitingCount) ?></div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-4 col-xl">
            <div class="card stat-card shadow-sm border-0 h-100">
                <div class="card-body">
                    <div class="text-muted small">Packed Orders</div>
                    <div class="stat-value"><?= esc((string) $packedCount) ?></div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <strong>Recent Approved Orders</strong>
            <a href="<?= site_url('orders?status=approved') ?>" class="small">View All &rarr;</a>
        </div>
        <?php if (empty($recentApprovedOrders)) : ?>
            <div class="card-body">
                <div class="alert alert-light border text-muted mb-0 text-center py-3">No orders are currently approved and waiting for packing.</div>
            </div>
        <?php else : ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Order Number</th>
                            <th>Branch</th>
                            <th>Items</th>
                            <th>Submitted By</th>
                            <th>Approved By</th>
                            <th>Approved Date</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentApprovedOrders as $order) : ?>
                            <?php
                                // Phase 3: whether EVERY item on this order currently
                                // has enough stock - not just the first, which is all
                                // the old $order['available_stock'] >= $order['quantity']
                                // check (both legacy single-item columns) ever verified.
                                // Purely a display hint either way -
                                // OrderModel::transitionStatus() re-checks every item
                                // itself before actually allowing Pack to proceed.
                                $canPack = $recentApprovedCanPack[$order['id']] ?? false;
                            ?>
                            <tr>
                                <td><?= esc($order['order_number'] ?? '—') ?></td>
                                <td><?= esc($order['branch_name'] ?? '—') ?></td>
                                <td><?= esc($summarizeDashboardItems($recentApprovedItems[$order['id']] ?? [])) ?></td>
                                <td><?= esc($order['submitted_by_name'] ?? '—') ?></td>
                                <td><?= esc($order['approved_by_name'] ?? '—') ?></td>
                                <td><?= esc($order['approved_at'] ?? '—') ?></td>
                                <td><span class="badge bg-primary">Approved</span></td>
                                <td>
                                    <?php if ($canPack) : ?>
                                        <?= form_open('orders/transition/' . $order['id'], [
                                            'class'    => 'd-inline',
                                            'onsubmit' => "return confirm('Mark this order as Packed?');",
                                        ]) ?>
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="target_status" value="packed">
                                            <button type="submit" class="btn btn-sm btn-outline-success">Pack</button>
                                        <?= form_close() ?>
                                    <?php else : ?>
                                        <span class="text-danger small">Insufficient stock</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <strong>Recent Stock Movements</strong>
            <a href="<?= site_url('stock-movements') ?>" class="small">View All &rarr;</a>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Branch</th>
                        <th>Product</th>
                        <th>Type</th>
                        <th>Quantity</th>
                        <th>Reason</th>
                        <th>Created By</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recentMovements)) : ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">No stock movements recorded yet.</td>
                        </tr>
                    <?php else : ?>
                        <?php foreach ($recentMovements as $movement) : ?>
                            <tr>
                                <td><?= esc($movement['branch_name'] ?? '—') ?></td>
                                <td><?= esc($movement['product_name'] ?? '—') ?></td>
                                <td>
                                    <span class="badge bg-secondary text-uppercase"><?= esc($movement['type']) ?></span>
                                </td>
                                <td><?= esc((string) $movement['quantity']) ?></td>
                                <td><?= esc($movement['note'] ?? '') ?></td>
                                <td><?= esc($movement['user_name'] ?? '—') ?></td>
                                <td><?= esc($movement['created_at']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php else : ?>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-lg-4 col-xl">
            <div class="card stat-card shadow-sm border-0 h-100">
                <div class="card-body">
                    <div class="text-muted small">My Branch Products</div>
                    <div class="stat-value"><?= esc((string) $totalProducts) ?></div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-4 col-xl">
            <div class="card stat-card shadow-sm border-0 h-100">
                <div class="card-body">
                    <div class="text-muted small">Total Categories</div>
                    <div class="stat-value"><?= esc((string) $totalCategories) ?></div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-4 col-xl">
            <div class="card stat-card shadow-sm border-0 h-100">
                <div class="card-body">
                    <div class="text-muted small">My Branch Orders</div>
                    <div class="stat-value"><?= esc((string) $totalOrders) ?></div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-4 col-xl">
            <div class="card stat-card shadow-sm border-0 h-100">
                <div class="card-body">
                    <div class="text-muted small">My Branch Stock Movements</div>
                    <div class="stat-value"><?= esc((string) $totalMovements) ?></div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-white">
            <strong>Orders by Status</strong>
        </div>
        <div class="card-body">
            <div class="d-flex flex-wrap gap-3">
                <?php foreach ($orderStatusCounts as $status => $count) : ?>
                    <div class="text-center">
                        <div class="stat-value"><?= esc((string) $count) ?></div>
                        <span class="badge <?= order_status_badge_class($status) ?>"><?= esc(order_status_label($status)) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <?php if ($showApprovalQueue) : ?>
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <strong>Orders Awaiting Approval</strong>
            <a href="<?= site_url('orders?status=awaiting_approval') ?>" class="small">View All &rarr;</a>
        </div>
        <?php if (empty($awaitingApprovalOrders)) : ?>
            <div class="card-body">
                <div class="alert alert-light border text-muted mb-0 text-center py-3">No orders are currently awaiting approval.</div>
            </div>
        <?php else : ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Order Number</th>
                            <th>Items</th>
                            <th>Submitted By</th>
                            <th>Submitted Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($awaitingApprovalOrders as $order) : ?>
                            <tr>
                                <td><?= esc($order['order_number'] ?? '—') ?></td>
                                <td><?= esc($summarizeDashboardItems($awaitingApprovalItems[$order['id']] ?? [])) ?></td>
                                <td><?= esc($order['submitted_by_name'] ?? '—') ?></td>
                                <td><?= esc($order['submitted_at'] ?? '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="card shadow-sm border-0">
        <div class="card-header bg-white">
            <strong>Recent Stock Movements (My Branch)</strong>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Product</th>
                        <th>Type</th>
                        <th>Quantity</th>
                        <th>Note</th>
                        <th>By</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recentMovements)) : ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">No stock movements recorded yet.</td>
                        </tr>
                    <?php else : ?>
                        <?php foreach ($recentMovements as $movement) : ?>
                            <tr>
                                <td><?= esc($movement['product_name'] ?? '—') ?></td>
                                <td>
                                    <span class="badge bg-secondary text-uppercase"><?= esc($movement['type']) ?></span>
                                </td>
                                <td><?= esc((string) $movement['quantity']) ?></td>
                                <td><?= esc($movement['note'] ?? '') ?></td>
                                <td><?= esc($movement['user_name'] ?? '—') ?></td>
                                <td><?= esc($movement['created_at']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php endif; ?>

<?= $this->endSection() ?>
