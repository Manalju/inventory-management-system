<?php helper(['form', 'url']); ?>
<?= $this->extend('layouts/layout') ?>

<?= $this->section('content') ?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h4 mb-0">Create Stock Movement</h1>
    <a href="<?= site_url('stock-movements') ?>" class="btn btn-outline-secondary">Back to Stock Movements</a>
</div>

<?php if (session()->getFlashdata('errors')) : ?>
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0 ps-3">
            <?php foreach (session()->getFlashdata('errors') as $error) : ?>
                <li><?= esc($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<?php if ($chooseBranch) : ?>
    <div class="card shadow-sm border-0">
        <div class="card-body">
            <p class="text-muted">Choose a branch to record a stock movement for.</p>
            <?= form_open('stock-movements/create', ['method' => 'get']) ?>
                <div class="mb-3">
                    <label for="branch_id" class="form-label">Branch</label>
                    <select class="form-select" id="branch_id" name="branch_id">
                        <option value="">-- Select Branch --</option>
                        <?php foreach ($branches as $branch) : ?>
                            <option value="<?= esc((string) $branch['id']) ?>"><?= esc($branch['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary">Continue</button>
            <?= form_close() ?>
        </div>
    </div>
<?php else : ?>
    <?php
        $productInfoBranchName = $branchName ?? ((new \App\Models\BranchModel())->find($branchId)['name'] ?? '');

        $categoryNames = [];
        if (! empty($products)) {
            foreach ((new \App\Models\CategoryModel())->findAll() as $category) {
                $categoryNames[$category['id']] = $category['name'];
            }
        }
    ?>
    <div class="card shadow-sm border-0">
        <div class="card-body">
            <?php if ($branchName !== null) : ?>
                <p class="mb-3">
                    Branch: <strong><?= esc($branchName) ?></strong>
                    &mdash; <a href="<?= site_url('stock-movements/create') ?>">Change branch</a>
                </p>
            <?php endif; ?>
            <?= form_open('stock-movements/create') ?>
                <?= csrf_field() ?>
                <input type="hidden" name="branch_id" value="<?= esc((string) $branchId) ?>">

                <div class="mb-3">
                    <label for="product_id" class="form-label">Product</label>
                    <select class="form-select" id="product_id" name="product_id">
                        <option value="">-- Select Product --</option>
                        <?php foreach ($products as $product) : ?>
                            <option
                                value="<?= esc((string) $product['id']) ?>"
                                data-sku="<?= esc($product['sku']) ?>"
                                data-category="<?= esc($categoryNames[$product['category_id']] ?? '—') ?>"
                                data-branch="<?= esc($productInfoBranchName) ?>"
                                data-quantity="<?= esc((string) $product['quantity']) ?>"
                                data-price="<?= esc(number_format((float) $product['price'], 3)) ?>"
                                data-status="<?= esc(ucfirst($product['status'] ?? 'active')) ?>"
                                <?= (string) old('product_id') === (string) $product['id'] ? 'selected' : '' ?>
                            >
                                <?= esc(trim($product['name']) . ' (' . $product['sku'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="card border-0 shadow-sm mb-3 d-none" id="product_info_card">
                    <div class="card-body">
                        <h6 class="card-title mb-3">Product Information</h6>
                        <div class="row gy-3">
                            <div class="col-6 col-md-4">
                                <span class="text-muted small d-block">SKU</span>
                                <span id="pi_sku" class="fw-medium">&mdash;</span>
                            </div>
                            <div class="col-6 col-md-4">
                                <span class="text-muted small d-block">Category</span>
                                <span id="pi_category" class="fw-medium">&mdash;</span>
                            </div>
                            <div class="col-6 col-md-4">
                                <span class="text-muted small d-block">Branch</span>
                                <span id="pi_branch" class="fw-medium">&mdash;</span>
                            </div>
                            <div class="col-6 col-md-4">
                                <span class="text-muted small d-block">Current Stock</span>
                                <span id="pi_stock">&mdash;</span>
                            </div>
                            <div class="col-6 col-md-4">
                                <span class="text-muted small d-block">Unit Price</span>
                                <span id="pi_price" class="fw-medium">&mdash;</span>
                            </div>
                            <div class="col-6 col-md-4">
                                <span class="text-muted small d-block">Status</span>
                                <span id="pi_status">&mdash;</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="type" class="form-label">Movement Type</label>
                    <select class="form-select" id="type" name="type">
                        <option value="">-- Select Type --</option>
                        <option value="in" <?= old('type') === 'in' ? 'selected' : '' ?>>IN</option>
                        <option value="out" <?= old('type') === 'out' ? 'selected' : '' ?>>OUT</option>
                    </select>
                </div>

                <div class="mb-3">
                    <label for="quantity" class="form-label">Quantity</label>
                    <input type="number" min="1" step="1" class="form-control" id="quantity" name="quantity" value="<?= esc(old('quantity')) ?>">
                </div>

                <div class="mb-4">
                    <label for="note" class="form-label">Reason / Note</label>
                    <textarea class="form-control" id="note" name="note" rows="3"><?= esc(old('note')) ?></textarea>
                </div>

                <button type="submit" class="btn btn-primary">Save Movement</button>
                <a href="<?= site_url('stock-movements') ?>" class="btn btn-outline-secondary">Cancel</a>

            <?= form_close() ?>
        </div>
    </div>

    <script>
    (function () {
        var productSelect = document.getElementById('product_id');
        var infoCard       = document.getElementById('product_info_card');

        function updateProductInfo() {
            var selected = productSelect.options[productSelect.selectedIndex];

            if (! selected || selected.value === '') {
                infoCard.classList.add('d-none');
                return;
            }

            infoCard.classList.remove('d-none');

            document.getElementById('pi_sku').textContent      = selected.getAttribute('data-sku');
            document.getElementById('pi_category').textContent = selected.getAttribute('data-category');
            document.getElementById('pi_branch').textContent   = selected.getAttribute('data-branch');
            document.getElementById('pi_price').textContent    = selected.getAttribute('data-price') + ' OMR';

            var quantity    = parseInt(selected.getAttribute('data-quantity'), 10) || 0;
            var stockClass  = 'bg-success';
            var stockLabel  = 'In Stock';

            if (quantity === 0) {
                stockClass = 'bg-danger';
                stockLabel = 'Out of Stock';
            } else if (quantity <= 10) {
                stockClass = 'bg-warning text-dark';
                stockLabel = 'Low Stock';
            }

            document.getElementById('pi_stock').innerHTML =
                quantity + ' Units <span class="badge ' + stockClass + ' ms-1">' + stockLabel + '</span>';

            var status      = selected.getAttribute('data-status');
            var statusClass = status === 'Active' ? 'bg-success' : 'bg-secondary';

            document.getElementById('pi_status').innerHTML =
                '<span class="badge ' + statusClass + ' text-uppercase">' + status + '</span>';
        }

        productSelect.addEventListener('change', updateProductInfo);
        updateProductInfo();
    })();
    </script>
<?php endif; ?>

<?= $this->endSection() ?>
