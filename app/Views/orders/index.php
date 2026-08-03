<?php helper(['form', 'url', 'order_workflow']); ?>
<?= $this->extend('layouts/layout') ?>

<?php
    $canWriteOrders = order_role_can_write((int) session()->get('role_id'));
    $currentUserId  = (int) session()->get('user_id');
    $isStaffRole    = (int) session()->get('role_id') === 2;

    // Staff-only presentation: friendly stage names/colors for the simplified
    // tracking table below. Deliberately separate from order_status_label()/
    // order_status_badge_class() in order_workflow_helper.php, which stay
    // untouched (used by every other role's Orders view).
    $stageMeta = [
        'pending'           => ['label' => 'Pending',              'class' => 'stage-pending'],
        'awaiting_approval' => ['label' => 'Waiting for Approval', 'class' => 'stage-awaiting-approval'],
        'approved'          => ['label' => 'Waiting for Packing',  'class' => 'stage-waiting-packing'],
        'packed'            => ['label' => 'Packed',                'class' => 'stage-packed'],
        'shipped'           => ['label' => 'Shipped',               'class' => 'stage-shipped'],
        'delivered'         => ['label' => 'Delivered',             'class' => 'stage-delivered'],
        'rejected'          => ['label' => 'Rejected',              'class' => 'stage-rejected'],
        'cancelled'         => ['label' => 'Cancelled',             'class' => 'stage-cancelled'],
    ];

    // The most recent non-null workflow timestamp for an order - datetime
    // strings in 'Y-m-d H:i:s' format sort correctly with plain max().
    $staffLastUpdatedAt = static function (array $order): ?string {
        $timestamps = array_filter([
            $order['created_at'] ?? null,
            $order['submitted_at'] ?? null,
            $order['approved_at'] ?? null,
            $order['rejected_at'] ?? null,
            $order['packed_at'] ?? null,
            $order['shipped_at'] ?? null,
            $order['delivered_at'] ?? null,
            $order['cancelled_at'] ?? null,
        ]);

        return empty($timestamps) ? null : max($timestamps);
    };

    $staffFormatDate = static function (?string $datetime): string {
        if ($datetime === null || $datetime === '') {
            return '—';
        }

        $timestamp = strtotime($datetime);

        return $timestamp === false ? '—' : date('M j, Y g:i A', $timestamp);
    };

    // Phase 2: a compact, accurate stand-in for the old single product_name
    // cell now that an order can hold more than one product line - e.g.
    // "Laptop +2 more" - built from the real order_items set
    // ($itemsByOrder, fetched by OrderController::index()), never from the
    // legacy single product_id column which only ever reflects one item.
    $summarizeItems = static function (array $items): string {
        if ($items === []) {
            return '—';
        }

        $first = trim((string) ($items[0]['product_name'] ?? '')) ?: 'Unknown product';
        $extra = count($items) - 1;

        return $extra > 0 ? "{$first} +{$extra} more" : $first;
    };

    $totalUnits = static function (array $items): int {
        return (int) array_sum(array_column($items, 'quantity'));
    };

    // The per-order item list, priced, for the View modal's full breakdown
    // table (Product | SKU | Quantity | Unit Price | Line Total) - computed
    // once here so the modal JS only ever renders, never recalculates.
    $itemsForModal = static function (array $items): array {
        return array_map(static function (array $item): array {
            $quantity = (int) $item['quantity'];
            $price    = (float) $item['price'];

            return [
                'product_name' => $item['product_name'] ?? 'Unknown product',
                'product_sku'  => $item['product_sku'] ?? '—',
                'quantity'     => $quantity,
                'price'        => number_format($price, 2, '.', ''),
                'line_total'   => number_format($quantity * $price, 2, '.', ''),
            ];
        }, $items);
    };
?>

<?= $this->section('content') ?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h4 mb-0">Orders</h1>
    <?php if ($canWriteOrders) : ?>
        <a href="<?= site_url('orders/create') ?>" class="btn btn-primary">+ Add Order</a>
    <?php endif; ?>
</div>

<?php if (session()->getFlashdata('success')) : ?>
    <div class="alert alert-success" role="alert">
        <?= esc(session()->getFlashdata('success')) ?>
    </div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')) : ?>
    <div class="alert alert-danger" role="alert">
        <?= esc(session()->getFlashdata('error')) ?>
    </div>
<?php endif; ?>

<?php if ($isStaffRole) : ?>

    <style>
        .staff-orders-card { border-radius: 12px; }
        .staff-orders-table thead th {
            background-color: #f5f5f5;
            font-weight: 700;
            color: #333;
            border-bottom: 1px solid #e0e0e0;
            padding: 0.9rem 1.1rem;
            white-space: nowrap;
        }
        .staff-orders-table tbody td {
            padding: 1rem 1.1rem;
            vertical-align: middle;
            border-color: #eee;
        }
        .staff-orders-table tbody tr:hover {
            background-color: #fafafa;
        }
        .stage-badge {
            display: inline-block;
            padding: 0.4em 0.85em;
            border-radius: 999px;
            font-size: 0.78rem;
            font-weight: 600;
            white-space: nowrap;
        }
        .stage-pending             { background-color: #fff3cd; color: #7a5c00; }
        .stage-awaiting-approval   { background-color: #ffe1c2; color: #8a4b00; }
        .stage-waiting-packing     { background-color: #cfe2ff; color: #084298; }
        .stage-packed              { background-color: #e6d7fb; color: #4a1d8f; }
        .stage-shipped             { background-color: #1f3a63; color: #ffffff; }
        .stage-delivered           { background-color: #d4f4dd; color: #146c2e; }
        .stage-rejected            { background-color: #f8d7da; color: #842029; }
        .stage-cancelled           { background-color: #e9ecef; color: #495057; }
        .stage-detail {
            display: block;
            margin-top: 0.25rem;
            font-size: 0.78rem;
            color: #6c757d;
        }
        .staff-empty-state { padding: 3.5rem 1rem; text-align: center; color: #8a8a8a; }
        .staff-empty-state i { font-size: 2rem; display: block; margin-bottom: 0.6rem; color: #ccc; }
    </style>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body">
            <?= form_open('orders', ['method' => 'get', 'class' => 'row g-2 align-items-end']) ?>
                <div class="col-md-4">
                    <label for="search" class="form-label">Search</label>
                    <input type="text" class="form-control" id="search" name="search" value="<?= esc($filters['search'] ?? '') ?>" placeholder="Order number or product...">
                </div>
                <div class="col-md-3">
                    <label for="status" class="form-label">Status</label>
                    <select class="form-select" id="status" name="status">
                        <option value="">All</option>
                        <?php foreach ($stageMeta as $statusKey => $meta) : ?>
                            <option value="<?= esc($statusKey) ?>" <?= ($filters['status'] ?? '') === $statusKey ? 'selected' : '' ?>><?= esc($meta['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="date_from" class="form-label">From</label>
                    <input type="date" class="form-control" id="date_from" name="date_from" value="<?= esc($filters['date_from'] ?? '') ?>">
                </div>
                <div class="col-md-2">
                    <label for="date_to" class="form-label">To</label>
                    <input type="date" class="form-control" id="date_to" name="date_to" value="<?= esc($filters['date_to'] ?? '') ?>">
                </div>
                <div class="col-md-auto d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Filter</button>
                    <a href="<?= site_url('orders') ?>" class="btn btn-outline-secondary">Clear</a>
                </div>
            <?= form_close() ?>
        </div>
    </div>

    <div class="card shadow-sm border-0 staff-orders-card">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle staff-orders-table">
                <thead>
                    <tr>
                        <th>Order Number</th>
                        <th>Items</th>
                        <th>Units</th>
                        <th>Status</th>
                        <th>Last Updated</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($orders)) : ?>
                        <tr>
                            <td colspan="6">
                                <div class="staff-empty-state">
                                    <i class="bi bi-inbox"></i>
                                    You have no orders yet.
                                </div>
                            </td>
                        </tr>
                    <?php else : ?>
                        <?php foreach ($orders as $order) : ?>
                            <?php
                                $orderItems = $itemsByOrder[$order['id']] ?? [];
                                $meta       = $stageMeta[$order['status']] ?? ['label' => ucfirst($order['status']), 'class' => 'stage-cancelled'];
                                $lastUpdated = $staffFormatDate($staffLastUpdatedAt($order));

                                $stageDetail = '';
                                if ($order['status'] === 'delivered' && ! empty($order['delivered_at'])) {
                                    $stageDetail = 'Delivered on ' . $staffFormatDate($order['delivered_at']);
                                } elseif ($order['status'] === 'rejected' && ! empty($order['rejection_reason'])) {
                                    $stageDetail = 'Reason: ' . $order['rejection_reason'];
                                }

                                // Same authoritative transition/write checks the admin table uses
                                // (order_allowed_transitions()/$canWriteOrders) - just surfaced inside
                                // the View modal instead of as inline row buttons, to keep this list a
                                // clean tracking table. A Staff order only ever has at most one allowed
                                // transition at a time (Pending -> Awaiting Approval, or Rejected ->
                                // Pending to reopen for correction).
                                $staffTransitions      = order_allowed_transitions($order['status'], 2, (int) $order['created_by'], $currentUserId);
                                $staffTransitionTarget = $staffTransitions[0] ?? '';
                                $staffTransitionLabel  = match ($staffTransitionTarget) {
                                    'awaiting_approval' => 'Submit for Approval',
                                    'pending'            => 'Reopen Order',
                                    default              => '',
                                };
                                $staffCanEditDelete = $canWriteOrders && $order['status'] === 'pending';
                            ?>
                            <tr>
                                <td><?= esc($order['order_number'] ?? '—') ?></td>
                                <td><?= esc($summarizeItems($orderItems)) ?></td>
                                <td><?= esc((string) $totalUnits($orderItems)) ?></td>
                                <td><span class="stage-badge <?= $meta['class'] ?>"><?= esc($meta['label']) ?></span></td>
                                <td><?= esc($lastUpdated) ?></td>
                                <td>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-secondary"
                                        data-bs-toggle="modal"
                                        data-bs-target="#staffOrderViewModal"
                                        data-order-number="<?= esc($order['order_number'] ?? '—') ?>"
                                        data-items="<?= esc(json_encode($itemsForModal($orderItems)), 'attr') ?>"
                                        data-stage-label="<?= esc($meta['label']) ?>"
                                        data-stage-class="<?= esc($meta['class']) ?>"
                                        data-stage-detail="<?= esc($stageDetail) ?>"
                                        data-last-updated="<?= esc($lastUpdated) ?>"
                                        data-edit-url="<?= $staffCanEditDelete ? site_url('orders/edit/' . $order['id']) : '' ?>"
                                        data-delete-url="<?= $staffCanEditDelete ? site_url('orders/delete/' . $order['id']) : '' ?>"
                                        data-transition-url="<?= $staffTransitionTarget !== '' ? site_url('orders/transition/' . $order['id']) : '' ?>"
                                        data-transition-target="<?= esc($staffTransitionTarget) ?>"
                                        data-transition-label="<?= esc($staffTransitionLabel) ?>"
                                    >View</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="modal fade" id="staffOrderViewModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Order Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <dl class="row mb-3">
                        <dt class="col-5 text-muted fw-normal">Order Number</dt>
                        <dd class="col-7" id="staffModalOrderNumber">—</dd>

                        <dt class="col-5 text-muted fw-normal">Status</dt>
                        <dd class="col-7">
                            <span class="stage-badge" id="staffModalStatusBadge">—</span>
                            <span class="stage-detail" id="staffModalStageDetail"></span>
                        </dd>

                        <dt class="col-5 text-muted fw-normal">Last Updated</dt>
                        <dd class="col-7" id="staffModalLastUpdated">—</dd>
                    </dl>

                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th>SKU</th>
                                    <th class="text-end">Quantity</th>
                                    <th class="text-end">Unit Price</th>
                                    <th class="text-end">Line Total</th>
                                </tr>
                            </thead>
                            <tbody id="staffModalItemsBody"></tbody>
                            <tfoot>
                                <tr>
                                    <th colspan="4" class="text-end">Grand Total</th>
                                    <th class="text-end" id="staffModalGrandTotal">0.00</th>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
                <div class="modal-footer flex-wrap justify-content-start gap-2" id="staffModalActions">
                    <a href="#" class="btn btn-sm btn-outline-primary d-none" id="staffModalEditBtn">Edit</a>

                    <?= form_open('', ['class' => 'd-inline', 'id' => 'staffModalTransitionForm']) ?>
                        <?= csrf_field() ?>
                        <input type="hidden" name="target_status" id="staffModalTransitionTarget" value="">
                        <button type="submit" class="btn btn-sm btn-outline-success d-none" id="staffModalTransitionBtn"></button>
                    <?= form_close() ?>

                    <?= form_open('', ['class' => 'd-inline', 'id' => 'staffModalDeleteForm']) ?>
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-sm btn-outline-danger d-none" id="staffModalDeleteBtn">Delete</button>
                    <?= form_close() ?>
                </div>
            </div>
        </div>
    </div>

    <script>
    (function () {
        var modal = document.getElementById('staffOrderViewModal');
        if (! modal) {
            return;
        }

        var editBtn       = document.getElementById('staffModalEditBtn');
        var transitionForm = document.getElementById('staffModalTransitionForm');
        var transitionBtn  = document.getElementById('staffModalTransitionBtn');
        var transitionTarget = document.getElementById('staffModalTransitionTarget');
        var deleteForm     = document.getElementById('staffModalDeleteForm');
        var deleteBtn      = document.getElementById('staffModalDeleteBtn');

        modal.addEventListener('show.bs.modal', function (event) {
            var button = event.relatedTarget;
            if (! button) {
                return;
            }

            document.getElementById('staffModalOrderNumber').textContent = button.getAttribute('data-order-number');
            document.getElementById('staffModalLastUpdated').textContent = button.getAttribute('data-last-updated');

            var items = [];
            try {
                items = JSON.parse(button.getAttribute('data-items') || '[]');
            } catch (e) {
                items = [];
            }

            var itemsBody   = document.getElementById('staffModalItemsBody');
            var grandTotal  = 0;
            itemsBody.innerHTML = '';

            items.forEach(function (item) {
                grandTotal += parseFloat(item.line_total) || 0;

                var row = document.createElement('tr');
                row.innerHTML =
                    '<td></td><td></td><td class="text-end"></td><td class="text-end"></td><td class="text-end"></td>';
                row.children[0].textContent = item.product_name;
                row.children[1].textContent = item.product_sku;
                row.children[2].textContent = item.quantity;
                row.children[3].textContent = item.price;
                row.children[4].textContent = item.line_total;
                itemsBody.appendChild(row);
            });

            if (items.length === 0) {
                var emptyRow = document.createElement('tr');
                emptyRow.innerHTML = '<td colspan="5" class="text-center text-muted">No items on this order.</td>';
                itemsBody.appendChild(emptyRow);
            }

            document.getElementById('staffModalGrandTotal').textContent = grandTotal.toFixed(2);

            var stageLabel = button.getAttribute('data-stage-label');
            var stageClass = button.getAttribute('data-stage-class');
            var stageDetail = button.getAttribute('data-stage-detail');

            var badge = document.getElementById('staffModalStatusBadge');
            badge.textContent = stageLabel;
            badge.className = 'stage-badge ' + stageClass;

            var detailEl = document.getElementById('staffModalStageDetail');
            if (stageDetail) {
                detailEl.textContent = stageDetail;
                detailEl.style.display = 'block';
            } else {
                detailEl.textContent = '';
                detailEl.style.display = 'none';
            }

            // Edit
            var editUrl = button.getAttribute('data-edit-url');
            if (editUrl) {
                editBtn.href = editUrl;
                editBtn.classList.remove('d-none');
            } else {
                editBtn.classList.add('d-none');
            }

            // Submit for Approval / Reopen
            var transitionUrl   = button.getAttribute('data-transition-url');
            var transitionLabel = button.getAttribute('data-transition-label');
            if (transitionUrl) {
                transitionForm.action = transitionUrl;
                transitionTarget.value = button.getAttribute('data-transition-target');
                transitionBtn.textContent = transitionLabel;
                transitionBtn.classList.remove('d-none');
                transitionForm.onsubmit = function () {
                    return confirm('Mark this order as ' + transitionLabel + '?');
                };
            } else {
                transitionBtn.classList.add('d-none');
                transitionForm.onsubmit = null;
            }

            // Delete
            var deleteUrl = button.getAttribute('data-delete-url');
            if (deleteUrl) {
                deleteForm.action = deleteUrl;
                deleteBtn.classList.remove('d-none');
                deleteForm.onsubmit = function () {
                    return confirm('Are you sure you want to delete this order?');
                };
            } else {
                deleteBtn.classList.add('d-none');
                deleteForm.onsubmit = null;
            }
        });
    })();
    </script>

<?php else : ?>

<div class="card shadow-sm border-0 mb-3">
    <div class="card-body">
        <?= form_open('orders', ['method' => 'get', 'class' => 'row g-2 align-items-end']) ?>
            <div class="col-md-3">
                <label for="search" class="form-label">Search</label>
                <input type="text" class="form-control" id="search" name="search" value="<?= esc($filters['search'] ?? '') ?>" placeholder="Order number or product...">
            </div>
            <div class="col-md-2">
                <label for="status" class="form-label">Status</label>
                <select class="form-select" id="status" name="status">
                    <option value="">All</option>
                    <?php foreach (['pending', 'awaiting_approval', 'approved', 'rejected', 'packed', 'shipped', 'delivered', 'cancelled'] as $statusOption) : ?>
                        <option value="<?= $statusOption ?>" <?= ($filters['status'] ?? '') === $statusOption ? 'selected' : '' ?>><?= order_status_label($statusOption) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label for="branch_id" class="form-label">Branch</label>
                <select class="form-select" id="branch_id" name="branch_id">
                    <option value="">All</option>
                    <?php foreach ($branches as $branch) : ?>
                        <option value="<?= esc((string) $branch['id']) ?>" <?= (string) ($filters['branch_id'] ?? '') === (string) $branch['id'] ? 'selected' : '' ?>>
                            <?= esc($branch['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label for="date_from" class="form-label">From</label>
                <input type="date" class="form-control" id="date_from" name="date_from" value="<?= esc($filters['date_from'] ?? '') ?>">
            </div>
            <div class="col-md-2">
                <label for="date_to" class="form-label">To</label>
                <input type="date" class="form-control" id="date_to" name="date_to" value="<?= esc($filters['date_to'] ?? '') ?>">
            </div>
            <div class="col-md-auto">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="<?= site_url('orders') ?>" class="btn btn-outline-secondary">Clear</a>
            </div>
        <?= form_close() ?>
    </div>
</div>

<div class="card shadow-sm border-0">
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead class="table-light">
                <tr>
                    <th>ID</th>
                    <th>Order Number</th>
                    <?php if ($branchScope === null) : ?>
                        <th>Branch</th>
                    <?php endif; ?>
                    <th>Items</th>
                    <th>Total Price</th>
                    <th>Created By</th>
                    <th>Submitted By</th>
                    <th>Submitted Date</th>
                    <th>Approved By</th>
                    <th>Approved Date</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($orders)) : ?>
                    <tr>
                        <td colspan="<?= $branchScope === null ? 11 : 10 ?>" class="text-center text-muted py-4">No orders found.</td>
                    </tr>
                <?php else : ?>
                    <?php $roleId = (int) session()->get('role_id'); ?>
                    <?php foreach ($orders as $order) : ?>
                        <?php
                            $orderCreatedBy      = (int) $order['created_by'];
                            $allowedTransitions  = order_allowed_transitions($order['status'], $roleId, $orderCreatedBy, $currentUserId);
                            $orderItems          = $itemsByOrder[$order['id']] ?? [];
                        ?>
                        <tr>
                            <td><?= esc((string) $order['id']) ?></td>
                            <td><?= esc($order['order_number'] ?? '—') ?></td>
                            <?php if ($branchScope === null) : ?>
                                <td><?= esc($order['branch_name'] ?? '—') ?></td>
                            <?php endif; ?>
                            <td><?= esc($summarizeItems($orderItems)) ?></td>
                            <td><?= number_format((float) $order['total'], 2) ?></td>
                            <td><?= esc($order['created_by_name'] ?? '—') ?></td>
                            <td><?= esc($order['submitted_by_name'] ?? '—') ?></td>
                            <td><?= esc($order['submitted_at'] ?? '—') ?></td>
                            <td><?= esc($order['approved_by_name'] ?? '—') ?></td>
                            <td><?= esc($order['approved_at'] ?? '—') ?></td>
                            <td>
                                <span class="badge <?= order_status_badge_class($order['status']) ?>"><?= esc(order_status_label($order['status'])) ?></span>
                                <?php if ($order['status'] === 'rejected' && ! empty($order['rejection_reason'])) : ?>
                                    <div class="small text-muted mt-1">Reason: <?= esc($order['rejection_reason']) ?></div>
                                <?php endif; ?>
                                <?php if ($order['status'] === 'cancelled' && ! empty($order['cancellation_reason'])) : ?>
                                    <div class="small text-muted mt-1">Reason: <?= esc($order['cancellation_reason']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="d-flex flex-wrap gap-1">
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-secondary"
                                        data-bs-toggle="modal"
                                        data-bs-target="#orderItemsModal"
                                        data-order-number="<?= esc($order['order_number'] ?? '—') ?>"
                                        data-branch="<?= esc($order['branch_name'] ?? '—') ?>"
                                        data-status-label="<?= esc(order_status_label($order['status'])) ?>"
                                        data-status-class="<?= esc(order_status_badge_class($order['status'])) ?>"
                                        data-items="<?= esc(json_encode($itemsForModal($orderItems)), 'attr') ?>"
                                    >View</button>

                                    <?php if ($canWriteOrders && $order['status'] === 'pending') : ?>
                                        <a href="<?= site_url('orders/edit/' . $order['id']) ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                                    <?php endif; ?>

                                    <?php foreach ($allowedTransitions as $targetStatus) : ?>
                                        <?php
                                            $actionLabel = match ($targetStatus) {
                                                'awaiting_approval' => 'Submit for Approval',
                                                'approved'          => 'Approve',
                                                'rejected'          => 'Reject',
                                                'packed'            => 'Pack',
                                                'shipped'           => 'Ship',
                                                'delivered'         => 'Deliver',
                                                'cancelled'         => 'Cancel',
                                                // Only reachable from 'rejected', reopening for correction.
                                                'pending'           => 'Reopen',
                                                default             => order_status_label($targetStatus),
                                            };
                                            $buttonClass = match ($targetStatus) {
                                                'cancelled', 'rejected' => 'btn-outline-danger',
                                                'pending'               => 'btn-outline-secondary',
                                                default                 => 'btn-outline-success',
                                            };
                                            $confirmMessage = match ($targetStatus) {
                                                'pending' => 'Reopen this order for correction and resubmission?',
                                                default   => "Mark this order as {$actionLabel}?",
                                            };
                                        ?>
                                        <?php if ($targetStatus === 'rejected') : ?>
                                            <?= form_open('orders/transition/' . $order['id'], [
                                                'class'    => 'd-inline order-reject-form',
                                                'onsubmit' => "var reason = prompt('Enter a reason for rejecting this order:'); if (reason === null || reason.trim() === '') { return false; } this.querySelector('[name=rejection_reason]').value = reason.trim(); return true;",
                                            ]) ?>
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="target_status" value="rejected">
                                                <input type="hidden" name="rejection_reason" value="">
                                                <button type="submit" class="btn btn-sm <?= $buttonClass ?>"><?= esc($actionLabel) ?></button>
                                            <?= form_close() ?>
                                        <?php elseif ($targetStatus === 'cancelled') : ?>
                                            <?= form_open('orders/transition/' . $order['id'], [
                                                'class'    => 'd-inline order-cancel-form',
                                                'onsubmit' => "var reason = prompt('Enter a reason for cancelling this order:'); if (reason === null || reason.trim() === '') { return false; } this.querySelector('[name=cancellation_reason]').value = reason.trim(); return true;",
                                            ]) ?>
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="target_status" value="cancelled">
                                                <input type="hidden" name="cancellation_reason" value="">
                                                <button type="submit" class="btn btn-sm <?= $buttonClass ?>"><?= esc($actionLabel) ?></button>
                                            <?= form_close() ?>
                                        <?php else : ?>
                                            <?= form_open('orders/transition/' . $order['id'], [
                                                'class'    => 'd-inline',
                                                'onsubmit' => "return confirm('" . esc($confirmMessage, 'js') . "');",
                                            ]) ?>
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="target_status" value="<?= esc($targetStatus) ?>">
                                                <button type="submit" class="btn btn-sm <?= $buttonClass ?>"><?= esc($actionLabel) ?></button>
                                            <?= form_close() ?>
                                        <?php endif; ?>
                                    <?php endforeach; ?>

                                    <?php if ($canWriteOrders && $order['status'] === 'pending') : ?>
                                        <?= form_open('orders/delete/' . $order['id'], [
                                            'class'    => 'd-inline',
                                            'onsubmit' => "return confirm('Are you sure you want to delete this order?');",
                                        ]) ?>
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                        <?= form_close() ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="orderItemsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Order Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <dl class="row mb-3">
                    <dt class="col-3 text-muted fw-normal">Order Number</dt>
                    <dd class="col-9" id="orderItemsModalOrderNumber">—</dd>

                    <dt class="col-3 text-muted fw-normal">Branch</dt>
                    <dd class="col-9" id="orderItemsModalBranch">—</dd>

                    <dt class="col-3 text-muted fw-normal">Status</dt>
                    <dd class="col-9"><span class="badge" id="orderItemsModalStatusBadge">—</span></dd>
                </dl>

                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>SKU</th>
                                <th class="text-end">Quantity</th>
                                <th class="text-end">Unit Price</th>
                                <th class="text-end">Line Total</th>
                            </tr>
                        </thead>
                        <tbody id="orderItemsModalBody"></tbody>
                        <tfoot>
                            <tr>
                                <th colspan="4" class="text-end">Grand Total</th>
                                <th class="text-end" id="orderItemsModalGrandTotal">0.00</th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var modal = document.getElementById('orderItemsModal');
    if (! modal) {
        return;
    }

    modal.addEventListener('show.bs.modal', function (event) {
        var button = event.relatedTarget;
        if (! button) {
            return;
        }

        document.getElementById('orderItemsModalOrderNumber').textContent = button.getAttribute('data-order-number');
        document.getElementById('orderItemsModalBranch').textContent      = button.getAttribute('data-branch');

        var statusBadge = document.getElementById('orderItemsModalStatusBadge');
        statusBadge.textContent = button.getAttribute('data-status-label');
        statusBadge.className   = 'badge ' + button.getAttribute('data-status-class');

        var items = [];
        try {
            items = JSON.parse(button.getAttribute('data-items') || '[]');
        } catch (e) {
            items = [];
        }

        var itemsBody  = document.getElementById('orderItemsModalBody');
        var grandTotal = 0;
        itemsBody.innerHTML = '';

        items.forEach(function (item) {
            grandTotal += parseFloat(item.line_total) || 0;

            var row = document.createElement('tr');
            row.innerHTML = '<td></td><td></td><td class="text-end"></td><td class="text-end"></td><td class="text-end"></td>';
            row.children[0].textContent = item.product_name;
            row.children[1].textContent = item.product_sku;
            row.children[2].textContent = item.quantity;
            row.children[3].textContent = item.price;
            row.children[4].textContent = item.line_total;
            itemsBody.appendChild(row);
        });

        if (items.length === 0) {
            var emptyRow = document.createElement('tr');
            emptyRow.innerHTML = '<td colspan="5" class="text-center text-muted">No items on this order.</td>';
            itemsBody.appendChild(emptyRow);
        }

        document.getElementById('orderItemsModalGrandTotal').textContent = grandTotal.toFixed(2);
    });
})();
</script>

<?php endif; ?>

<?= $this->endSection() ?>
