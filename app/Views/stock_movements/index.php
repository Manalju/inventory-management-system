<?php helper(['form', 'url']); ?>
<?= $this->extend('layouts/layout') ?>

<?= $this->section('content') ?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h4 mb-0">Stock Movements</h1>
    <a href="<?= site_url('stock-movements/create') ?>" class="btn btn-primary">+ Add Movement</a>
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
        <?= form_open('stock-movements', ['method' => 'get', 'class' => 'row g-2 align-items-end']) ?>
            <div class="col-md-3">
                <label for="search" class="form-label">Search by Product</label>
                <input type="text" class="form-control" id="search" name="search" value="<?= esc($filters['search'] ?? '') ?>" placeholder="Product name...">
            </div>
            <div class="col-md-2">
                <label for="type" class="form-label">Movement Type</label>
                <select class="form-select" id="type" name="type">
                    <option value="">All</option>
                    <option value="in" <?= ($filters['type'] ?? '') === 'in' ? 'selected' : '' ?>>IN</option>
                    <option value="out" <?= ($filters['type'] ?? '') === 'out' ? 'selected' : '' ?>>OUT</option>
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
                <a href="<?= site_url('stock-movements') ?>" class="btn btn-outline-secondary">Clear</a>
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
                    <th>Branch</th>
                    <th>Product</th>
                    <th>Movement Type</th>
                    <th>Quantity</th>
                    <th>Note</th>
                    <th>Created By</th>
                    <th>Created Date</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($movements)) : ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted py-4">No stock movements found.</td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($movements as $movement) : ?>
                        <tr>
                            <td><?= esc((string) $movement['id']) ?></td>
                            <td><?= esc($movement['branch_name'] ?? '—') ?></td>
                            <td><?= esc($movement['product_name'] ?? '—') ?></td>
                            <td>
                                <?php $typeClass = $movement['type'] === 'in' ? 'bg-success' : 'bg-danger'; ?>
                                <span class="badge <?= $typeClass ?> text-uppercase"><?= esc($movement['type']) ?></span>
                            </td>
                            <td><?= esc((string) $movement['quantity']) ?></td>
                            <td><?= esc($movement['note'] ?? '') ?></td>
                            <td><?= esc($movement['user_name'] ?? '—') ?></td>
                            <td><?= esc($movement['created_at'] ?? '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?= $this->endSection() ?>
