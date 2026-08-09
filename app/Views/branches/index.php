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

<div class="modal fade" id="deleteBranchModal" tabindex="-1" aria-labelledby="deleteBranchModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deleteBranchModalLabel">Delete Branch Permanently</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Deleting this branch will permanently delete the branch and all related users, products, orders, order items, stock movements, and other branch data.</p>
                <p class="fw-bold text-danger mb-0">This action cannot be undone.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmDeleteBranchBtn">Delete Branch and All Data</button>
            </div>
        </div>
    </div>
</div>

<!-- Single shared, hidden delete form - its action is pointed at the
     right branch by JS before the modal opens (see script below), so
     every row's Delete button can reuse the same CSRF-protected form
     instead of one form per row. -->
<?= form_open('branches/delete/0', ['id' => 'deleteBranchForm']) ?>
    <?= csrf_field() ?>
<?= form_close() ?>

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
                                <button
                                    type="button"
                                    class="btn btn-sm btn-danger delete-branch-btn"
                                    data-delete-url="<?= site_url('branches/delete/' . $branch['id']) ?>"
                                >Delete</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
(function () {
    var form         = document.getElementById('deleteBranchForm');
    var modalEl      = document.getElementById('deleteBranchModal');
    var confirmBtn   = document.getElementById('confirmDeleteBranchBtn');
    var modal        = null;
    var submitting   = false;

    // bootstrap.bundle.min.js loads in layouts/footer.php, included
    // AFTER this content section - creating the Modal instance here,
    // at parse time, would run before it exists. Build it lazily, on
    // the first click, by which point the whole page (footer included)
    // has already loaded.
    function getModal() {
        if (! modal && modalEl && window.bootstrap) {
            modal = new bootstrap.Modal(modalEl);
        }

        return modal;
    }

    document.querySelectorAll('.delete-branch-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (submitting) {
                return;
            }

            form.action = btn.dataset.deleteUrl;

            var m = getModal();

            if (m) {
                m.show();
            }
        });
    });

    confirmBtn.addEventListener('click', function () {
        if (submitting || ! form.action || form.action.indexOf('/branches/delete/0') !== -1) {
            return;
        }

        submitting = true;
        confirmBtn.disabled = true;

        var m = getModal();

        if (m) {
            m.hide();
        }

        // HTMLFormElement.submit() does not fire the 'submit' event, so
        // this is exactly one submission - no loop, no double delete.
        form.submit();
    });
})();
</script>

<?= $this->endSection() ?>
