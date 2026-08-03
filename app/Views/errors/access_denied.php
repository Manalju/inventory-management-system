<?php helper(['url']); ?>
<?= $this->extend('layouts/layout') ?>

<?= $this->section('content') ?>

<div class="d-flex flex-column align-items-center justify-content-center text-center py-5">
    <div class="card shadow-sm border-0" style="max-width: 480px;">
        <div class="card-body p-5">
            <h1 class="h3 text-danger mb-3">Access Denied</h1>
            <p class="text-muted mb-4">You do not have permission to access this page.</p>
            <a href="<?= site_url('dashboard') ?>" class="btn btn-primary">Return to Dashboard</a>
        </div>
    </div>
</div>

<?= $this->endSection() ?>
