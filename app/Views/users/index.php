<?php helper(['form', 'url']); ?>
<?= $this->extend('layouts/layout') ?>

<?= $this->section('content') ?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h4 mb-0">Users</h1>
    <a href="<?= site_url('users/create') ?>" class="btn btn-primary">+ Add User</a>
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
                    <th>Full Name</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Branch</th>
                    <th>Status</th>
                    <th>Created Date</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($users)) : ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted py-4">No users found.</td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($users as $user) : ?>
                        <tr>
                            <td><?= esc((string) $user['id']) ?></td>
                            <td>
                                <?= esc($user['name']) ?>
                                <?php if ((int) $user['id'] === (int) session()->get('user_id')) : ?>
                                    <span class="badge bg-secondary">You</span>
                                <?php endif; ?>
                            </td>
                            <td><?= esc($user['email']) ?></td>
                            <td><?= esc($user['role_name'] ?? '—') ?></td>
                            <td><?= esc($user['branch_name'] ?? '—') ?></td>
                            <td>
                                <?php $statusClass = $user['status'] === 'active' ? 'bg-success' : 'bg-secondary'; ?>
                                <span class="badge <?= $statusClass ?> text-uppercase"><?= esc($user['status']) ?></span>
                            </td>
                            <td><?= esc($user['created_at'] ?? '—') ?></td>
                            <td>
                                <a href="<?= site_url('users/edit/' . $user['id']) ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                                <?php if ((int) $user['id'] === (int) session()->get('user_id')) : ?>
                                    <button type="button" class="btn btn-sm btn-danger" disabled title="You cannot delete your own account.">Delete</button>
                                <?php else : ?>
                                    <?= form_open('users/delete/' . $user['id'], [
                                        'class'    => 'd-inline',
                                        'onsubmit' => "return confirm('Are you sure you want to delete this user?');",
                                    ]) ?>
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                    <?= form_close() ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?= $this->endSection() ?>
