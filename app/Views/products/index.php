<?php helper(['form', 'url']); ?>
<?= $this->extend('layouts/layout') ?>

<?= $this->section('content') ?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h4 mb-0">Products</h1>
    <a href="<?= site_url('products/create') ?>" class="btn btn-primary">+ Add Product</a>
</div>

<?php if (session()->getFlashdata('success')) : ?>
    <div class="alert alert-success" role="alert">
        <?= esc(session()->getFlashdata('success')) ?>
    </div>
<?php endif; ?>

<div class="card shadow-sm border-0 mb-3">
    <div class="card-body">
        <?= form_open('products', ['method' => 'get', 'class' => 'row g-2 align-items-end']) ?>
            <div class="col-md-3">
                <label for="search" class="form-label">Search by Name</label>
                <input type="text" class="form-control" id="search" name="search" value="<?= esc($filters['search'] ?? '') ?>" placeholder="Product name...">
            </div>
            <div class="col-md-3">
                <label for="category_id" class="form-label">Category</label>
                <select class="form-select" id="category_id" name="category_id">
                    <option value="">All</option>
                    <?php foreach ($categories as $category) : ?>
                        <option value="<?= esc((string) $category['id']) ?>" <?= (string) ($filters['category_id'] ?? '') === (string) $category['id'] ? 'selected' : '' ?>>
                            <?= esc($category['name']) ?>
                        </option>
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
                <label for="status" class="form-label">Status</label>
                <select class="form-select" id="status" name="status">
                    <option value="">All</option>
                    <option value="active" <?= ($filters['status'] ?? '') === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= ($filters['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                </select>
            </div>
            <div class="col-md-auto">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="<?= site_url('products') ?>" class="btn btn-outline-secondary">Clear</a>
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
                    <th>Product Name</th>
                    <th>SKU</th>
                    <th>Category</th>
                    <th>Branch</th>
                    <th>Quantity</th>
                    <th>Price</th>
                    <th>Status</th>
                    <th>Created Date</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($products)) : ?>
                    <tr>
                        <td colspan="10" class="text-center text-muted py-4">No products found.</td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($products as $product) : ?>
                        <tr>
                            <td><?= esc((string) $product['id']) ?></td>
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
                            <td><?= esc($product['created_at'] ?? '—') ?></td>
                            <td>
                                <a href="<?= site_url('products/edit/' . $product['id']) ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                                <?= form_open('products/delete/' . $product['id'], [
                                    'class'    => 'd-inline',
                                    'onsubmit' => "return confirm('Are you sure you want to delete this product?');",
                                ]) ?>
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                <?= form_close() ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?= $this->endSection() ?>
