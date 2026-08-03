<?php $activePage ??= ''; ?>
<div class="sidebar p-3" style="width: 220px;">
    <ul class="nav nav-pills flex-column gap-1">
        <?php if (role_can('dashboard')) : ?>
            <li class="nav-item">
                <a href="<?= site_url('dashboard') ?>" class="nav-link <?= $activePage === 'dashboard' ? 'active' : '' ?>"><i class="bi bi-speedometer2"></i> Dashboard</a>
            </li>
        <?php endif; ?>
        <?php if (role_can('products')) : ?>
            <li class="nav-item">
                <a href="<?= site_url('products') ?>" class="nav-link <?= $activePage === 'products' ? 'active' : '' ?>"><i class="bi bi-box-seam"></i> Products</a>
            </li>
        <?php endif; ?>
        <?php if (role_can('categories')) : ?>
            <li class="nav-item">
                <a href="<?= site_url('categories') ?>" class="nav-link <?= $activePage === 'categories' ? 'active' : '' ?>"><i class="bi bi-tags"></i> Categories</a>
            </li>
        <?php endif; ?>
        <?php if (role_can('orders')) : ?>
            <li class="nav-item">
                <a href="<?= site_url('orders') ?>" class="nav-link <?= $activePage === 'orders' ? 'active' : '' ?>"><i class="bi bi-cart3"></i> Orders</a>
            </li>
        <?php endif; ?>
        <?php if (role_can('stock_movements')) : ?>
            <li class="nav-item">
                <a href="<?= site_url('stock-movements') ?>" class="nav-link <?= $activePage === 'stock_movements' ? 'active' : '' ?>"><i class="bi bi-arrow-left-right"></i> Stock Movements</a>
            </li>
        <?php endif; ?>
        <?php if (role_can('reports')) : ?>
            <li class="nav-item">
                <a href="<?= site_url('reports') ?>" class="nav-link <?= $activePage === 'reports' ? 'active' : '' ?>"><i class="bi bi-bar-chart-line"></i> Reports</a>
            </li>
        <?php endif; ?>
        <?php if (role_can('users')) : ?>
            <li class="nav-item">
                <a href="<?= site_url('users') ?>" class="nav-link <?= $activePage === 'users' ? 'active' : '' ?>"><i class="bi bi-people"></i> Users</a>
            </li>
        <?php endif; ?>
        <?php if (role_can('branches')) : ?>
            <li class="nav-item">
                <a href="<?= site_url('branches') ?>" class="nav-link <?= $activePage === 'branches' ? 'active' : '' ?>"><i class="bi bi-diagram-3"></i> Branches</a>
            </li>
        <?php endif; ?>
    </ul>
</div>
