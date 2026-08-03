<?php helper(['url', 'auth']); ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($title ?? 'Inventory Management System') ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root {
            --erp-white: #ffffff;
            --erp-light-gray: #f4f5f7;
            --erp-border-gray: #e3e6ea;
            --erp-mid-gray: #8a94a6;
            --erp-dark-gray: #3f4757;
            --erp-black: #1c1f26;
            --erp-radius: 10px;
        }

        html, body {
            overflow-x: hidden;
        }

        body {
            background-color: #f5f7fa;
            color: var(--erp-dark-gray);
        }

        /* Sidebar */
        .sidebar {
            min-height: calc(100vh - 56px);
            background-color: #212529;
        }
        .sidebar .nav-link {
            color: rgba(255, 255, 255, 0.75);
            display: flex;
            align-items: center;
            gap: 0.65rem;
            border-radius: 8px;
        }
        .sidebar .nav-link i {
            width: 1.1rem;
            text-align: center;
            font-size: 1rem;
        }
        .sidebar .nav-link.active {
            color: #fff;
            font-weight: 600;
            background-color: rgba(255, 255, 255, 0.08);
        }
        .sidebar .nav-link.disabled {
            color: rgba(255, 255, 255, 0.35);
        }

        /* Typography hierarchy */
        .page-title {
            font-size: 32px;
            font-weight: 700;
            color: var(--erp-black);
            margin-bottom: 0.2rem;
            line-height: 1.25;
        }
        .page-subtitle {
            color: var(--erp-mid-gray);
            font-size: 0.95rem;
            margin-bottom: 0;
        }
        .section-title {
            font-size: 20px;
            font-weight: 600;
            color: var(--erp-black);
            margin-bottom: 0;
        }

        /* Cards */
        .card {
            border-radius: var(--erp-radius);
        }
        .card-header {
            font-weight: 600;
        }

        /* Section spacing */
        .report-section {
            margin-bottom: 2rem;
        }

        /* KPI / stat cards */
        .stat-card {
            border-radius: var(--erp-radius);
        }
        .stat-card .card-body {
            padding: 1.25rem;
        }
        .stat-card .stat-label {
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            color: var(--erp-mid-gray);
            font-weight: 600;
        }
        .stat-card .stat-value {
            font-size: 2.25rem;
            font-weight: 700;
            color: var(--erp-black);
            line-height: 1.2;
            margin-top: 0.25rem;
        }

        /* Tables - ERP style */
        .table thead th {
            background-color: var(--erp-light-gray);
            color: var(--erp-dark-gray);
            font-weight: 700;
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            padding-top: 0.9rem;
            padding-bottom: 0.9rem;
            border-bottom: 2px solid var(--erp-border-gray);
            white-space: nowrap;
        }
        .table-responsive thead th {
            position: sticky;
            top: 0;
            z-index: 2;
        }
        .table tbody td {
            padding-top: 0.75rem;
            padding-bottom: 0.75rem;
            vertical-align: middle;
        }
        .table-hover tbody tr:hover {
            background-color: #eef1f5;
        }
        .table tbody tr:nth-of-type(odd) {
            background-color: var(--erp-light-gray);
        }

        /* Badges */
        .badge {
            padding: 0.45em 0.75em;
            border-radius: 6px;
            font-size: 0.72rem;
            font-weight: 600;
            letter-spacing: 0.02em;
        }

        /* Buttons */
        .btn {
            border-radius: 8px;
            min-height: 38px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.4rem;
        }
        .btn-sm {
            min-height: 32px;
            border-radius: 8px;
        }

        /* Empty states */
        .empty-state {
            padding: 2.5rem 1rem;
            text-align: center;
            color: var(--erp-mid-gray);
        }
        .empty-state i {
            font-size: 1.75rem;
            display: block;
            margin-bottom: 0.5rem;
            color: #c3cad4;
        }
        .empty-state p {
            margin-bottom: 0;
        }

        /* Responsive */
        @media (max-width: 767.98px) {
            .page-title {
                font-size: 26px;
            }
        }
    </style>
</head>
<body>

<?= $this->include('layouts/navbar') ?>

<div class="d-flex">
    <?= $this->include('layouts/sidebar') ?>

    <div class="flex-grow-1 p-4" style="min-width: 0;">
        <?= $this->renderSection('content') ?>
    </div>
</div>

<?= $this->include('layouts/footer') ?>

</body>
</html>
