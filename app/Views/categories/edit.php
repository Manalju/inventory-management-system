<?php helper(['form', 'url']); ?>
<?= $this->extend('layouts/layout') ?>

<?= $this->section('content') ?>

<?php
    $name        = old('name') ?? $category['name'];
    $description = old('description') ?? $category['description'];
    $status      = old('status') ?? $category['status'];
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h4 mb-0">Edit Category</h1>
    <a href="<?= site_url('categories') ?>" class="btn btn-outline-secondary">Back to Categories</a>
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
        <?= form_open('categories/edit/' . $category['id']) ?>
            <?= csrf_field() ?>

            <div class="mb-3">
                <label for="name" class="form-label">Category Name</label>
                <input type="text" class="form-control" id="name" name="name" value="<?= esc($name) ?>">
            </div>

            <div class="mb-3">
                <label for="description" class="form-label">Description</label>
                <textarea class="form-control" id="description" name="description" rows="4"><?= esc($description ?? '') ?></textarea>
            </div>

            <div class="mb-4">
                <label for="status" class="form-label">Status</label>
                <select class="form-select" id="status" name="status">
                    <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                </select>
            </div>

            <button type="submit" class="btn btn-primary">Update Category</button>
            <a href="<?= site_url('categories') ?>" class="btn btn-outline-secondary">Cancel</a>

        <?= form_close() ?>
    </div>
</div>

<?= $this->endSection() ?>
