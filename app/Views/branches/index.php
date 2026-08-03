<?php helper(['form', 'url']); ?>
<?= $this->extend('layouts/layout') ?>

<?= $this->section('content') ?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h4 mb-0">Branches</h1>
    <a href="<?= site_url('branches/create') ?>" class="btn btn-primary">+ Add Branch</a>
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

<div class="card shadow-sm border-0">
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead class="table-light">
                <tr>
                    <th>ID</th>
                    <th>Branch Name</th>
                    <th>Location</th>
                    <th>Status</th>
                    <th>Created Date</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($branches)) : ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">No branches found.</td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($branches as $branch) : ?>
                        <tr>
                            <td><?= esc((string) $branch['id']) ?></td>
                            <td><?= esc($branch['name']) ?></td>
                            <td><?= esc($branch['location']) ?></td>
                            <td>
                                <?php $statusClass = $branch['status'] === 'active' ? 'bg-success' : 'bg-secondary'; ?>
                                <span class="badge <?= $statusClass ?> text-uppercase"><?= esc($branch['status'] ?? 'active') ?></span>
                            </td>
                            <td><?= esc($branch['created_at'] ?? '—') ?></td>
                            <td>
                                <a href="<?= site_url('branches/edit/' . $branch['id']) ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                                <?= form_open('branches/delete/' . $branch['id'], [
                                    'class'    => 'd-inline',
                                    'onsubmit' => "return confirm('Are you sure you want to delete this branch?');",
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
