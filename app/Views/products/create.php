<?php helper(['form', 'url']); ?>
<?= $this->extend('layouts/layout') ?>

<?= $this->section('content') ?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h4 mb-0">Create Product</h1>
    <a href="<?= site_url('products') ?>" class="btn btn-outline-secondary">Back to Products</a>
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

<div class="card shadow-sm border-0">
    <div class="card-body">
        <?= form_open('products/create') ?>
            <?= csrf_field() ?>

            <div class="mb-3">
                <label for="name" class="form-label">Product Name</label>
                <input type="text" class="form-control" id="name" name="name" value="<?= esc(old('name')) ?>">
            </div>

            <div class="mb-3">
                <label class="form-label d-block">SKU</label>
                <span class="badge bg-light text-dark border">Auto-generated after saving</span>
            </div>

            <div class="mb-3">
                <label for="category_id" class="form-label">Category</label>
                <select class="form-select" id="category_id" name="category_id">
                    <option value="">-- Select Category --</option>
                    <?php foreach ($categories as $category) : ?>
                        <option value="<?= esc((string) $category['id']) ?>" <?= (string) old('category_id') === (string) $category['id'] ? 'selected' : '' ?>>
                            <?= esc($category['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="mb-3">
                <label for="branch_id" class="form-label">Branch</label>
                <select class="form-select" id="branch_id" name="branch_id">
                    <option value="">-- Select Branch --</option>
                    <?php foreach ($branches as $branch) : ?>
                        <option value="<?= esc((string) $branch['id']) ?>" <?= (string) old('branch_id') === (string) $branch['id'] ? 'selected' : '' ?>>
                            <?= esc($branch['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="alert alert-light border small mb-3">
                New products always start at <strong>0</strong> quantity. Use Stock Movements (Stock IN) to establish initial stock.
            </div>

            <div class="mb-3">
                <label for="price" class="form-label">Price</label>
                <input type="number" min="0" step="0.01" class="form-control" id="price" name="price" value="<?= esc(old('price')) ?>">
            </div>

            <div class="mb-4">
                <label for="status" class="form-label">Status</label>
                <select class="form-select" id="status" name="status">
                    <option value="">-- Select Status --</option>
                    <option value="active" <?= old('status') === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= old('status') === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                </select>
            </div>

            <button type="submit" class="btn btn-primary">Save Product</button>
            <a href="<?= site_url('products') ?>" class="btn btn-outline-secondary">Cancel</a>

        <?= form_close() ?>
    </div>
</div>

<?= $this->endSection() ?>
