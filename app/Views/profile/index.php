<?php helper(['form', 'url']); ?>
<?= $this->extend('layouts/layout') ?>

<?= $this->section('content') ?>

<h1 class="h4 mb-4">My Profile</h1>

<?php if (session()->getFlashdata('success')) : ?>
    <div class="alert alert-success" role="alert">
        <?= esc(session()->getFlashdata('success')) ?>
    </div>
<?php endif; ?>

<div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-white"><strong>Account Information</strong></div>
    <div class="card-body">
        <dl class="row mb-0">
            <dt class="col-sm-3">Full Name</dt>
            <dd class="col-sm-9"><?= esc($user['name']) ?></dd>

            <dt class="col-sm-3">Email</dt>
            <dd class="col-sm-9">
                <?= esc($user['email']) ?>
                <span class="text-muted small">(also used as your login username - this system has no separate username field)</span>
            </dd>

            <dt class="col-sm-3">Role</dt>
            <dd class="col-sm-9"><span class="badge bg-secondary"><?= esc($roleName) ?></span></dd>

            <dt class="col-sm-3">Branch</dt>
            <dd class="col-sm-9"><?= esc($branchName) ?></dd>

            <dt class="col-sm-3">Account Status</dt>
            <dd class="col-sm-9">
                <?php $statusClass = $user['status'] === 'active' ? 'bg-success' : 'bg-secondary'; ?>
                <span class="badge <?= $statusClass ?> text-uppercase"><?= esc($user['status']) ?></span>
            </dd>

            <dt class="col-sm-3">Member Since</dt>
            <dd class="col-sm-9 mb-0"><?= esc($user['created_at'] ?? '—') ?></dd>
        </dl>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-header bg-white"><strong>Update Profile</strong></div>
            <div class="card-body">
                <?php if (session()->getFlashdata('profileErrors')) : ?>
                    <div class="alert alert-danger" role="alert">
                        <ul class="mb-0 ps-3">
                            <?php foreach (session()->getFlashdata('profileErrors') as $error) : ?>
                                <li><?= esc($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <?= form_open('profile/update') ?>
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label for="name" class="form-label">Full Name</label>
                        <input type="text" class="form-control" id="name" name="name" value="<?= esc(old('name') ?? $user['name']) ?>">
                    </div>

                    <div class="mb-4">
                        <label for="email" class="form-label">Email</label>
                        <input type="email" class="form-control" id="email" name="email" value="<?= esc(old('email') ?? $user['email']) ?>">
                    </div>

                    <button type="submit" class="btn btn-primary">Save Changes</button>
                <?= form_close() ?>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-header bg-white"><strong>Change Password</strong></div>
            <div class="card-body">
                <?php if (session()->getFlashdata('passwordErrors')) : ?>
                    <div class="alert alert-danger" role="alert">
                        <ul class="mb-0 ps-3">
                            <?php foreach (session()->getFlashdata('passwordErrors') as $error) : ?>
                                <li><?= esc($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <?= form_open('profile/change-password') ?>
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label for="current_password" class="form-label">Current Password</label>
                        <input type="password" class="form-control" id="current_password" name="current_password">
                    </div>

                    <div class="mb-3">
                        <label for="new_password" class="form-label">New Password</label>
                        <input type="password" class="form-control" id="new_password" name="new_password">
                    </div>

                    <div class="mb-4">
                        <label for="confirm_password" class="form-label">Confirm New Password</label>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password">
                    </div>

                    <button type="submit" class="btn btn-primary">Change Password</button>
                <?= form_close() ?>
            </div>
        </div>
    </div>
</div>

<?= $this->endSection() ?>
