<?php helper(['form', 'url']); ?>
<?= $this->extend('layouts/layout') ?>

<?= $this->section('content') ?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h4 mb-0">Categories</h1>
    <a href="<?= site_url('categories/create') ?>" class="btn btn-primary">+ Add Category</a>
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

<div class="card shadow-sm border-0 mb-3">
    <div class="card-body">
        <?= form_open('categories', ['method' => 'get', 'class' => 'row g-2 align-items-end']) ?>
            <div class="col-md-4">
                <label for="search" class="form-label">Search by Name</label>
                <input type="text" class="form-control" id="search" name="search" value="<?= esc($filters['search'] ?? '') ?>" placeholder="Category name...">
            </div>
            <div class="col-md-3">
                <label for="status" class="form-label">Status</label>
                <select class="form-select" id="status" name="status">
                    <option value="">All</option>
                    <option value="active" <?= ($filters['status'] ?? '') === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= ($filters['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                </select>
            </div>
            <div class="col-md-auto">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="<?= site_url('categories') ?>" class="btn btn-outline-secondary">Clear</a>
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
                    <th>Category Name</th>
                    <th>Products Count</th>
                    <th>Status</th>
                    <th>Description</th>
                    <th>Created Date</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($categories)) : ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">No categories found.</td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($categories as $category) : ?>
                        <tr>
                            <td><?= esc((string) $category['id']) ?></td>
                            <td><?= esc($category['name']) ?></td>
                            <td><?= esc((string) $category['products_count']) ?></td>
                            <td>
                                <?php $statusClass = $category['status'] === 'active' ? 'bg-success' : 'bg-secondary'; ?>
                                <span class="badge <?= $statusClass ?> text-uppercase"><?= esc($category['status'] ?? 'active') ?></span>
                            </td>
                            <td><?= esc($category['description'] ?? '—') ?></td>
                            <td><?= esc($category['created_at'] ?? '—') ?></td>
                            <td>
                                <a href="<?= site_url('categories/edit/' . $category['id']) ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                                <?= form_open('categories/delete/' . $category['id'], [
                                    'class'    => 'd-inline',
                                    'onsubmit' => "return confirm('Are you sure you want to delete this category?');",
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
