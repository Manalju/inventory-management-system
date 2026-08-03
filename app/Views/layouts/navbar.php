<nav class="navbar navbar-dark bg-dark px-3">
    <span class="navbar-brand mb-0 h1">Inventory Management System</span>
    <div class="d-flex align-items-center text-light">
        <span class="me-3">
            <a href="<?= site_url('profile') ?>" class="text-light text-decoration-none">
                <?= esc(session()->get('user_name')) ?>
            </a>
            <span class="badge bg-secondary"><?= esc(session()->get('role_name') ?? 'Unknown') ?></span>
        </span>
        <a href="<?= site_url('logout') ?>" class="btn btn-outline-light btn-sm">Logout</a>
    </div>
</nav>
