<?php helper(['form', 'url', 'order_workflow']); ?>
<?= $this->extend('layouts/layout') ?>

<?= $this->section('content') ?>

<link href="https://cdn.jsdelivr.net/npm/tom-select@2/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">

<?php
    // Phase 2: repopulate every submitted row after a validation failure
    // (old('items') round-trips the whole posted items[][...] array); a
    // first-visit GET falls back to the order's actual current order_items
    // (passed in as $items by OrderController::edit()).
    $initialItems = old('items') ?? array_map(
        static fn (array $i): array => ['product_id' => $i['product_id'], 'quantity' => $i['quantity']],
        $items,
    );

    if ($initialItems === []) {
        $initialItems = [['product_id' => '', 'quantity' => 1]];
    }
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h4 mb-0">Edit Order</h1>
    <a href="<?= site_url('orders') ?>" class="btn btn-outline-secondary">Back to Orders</a>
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
        <?= form_open('orders/edit/' . $order['id']) ?>
            <?= csrf_field() ?>

            <label class="form-label">Products</label>
            <div id="itemsContainer" class="mb-2"></div>

            <button type="button" id="addItemBtn" class="btn btn-outline-primary btn-sm mb-4">+ Add Another Product</button>

            <div class="d-flex justify-content-end align-items-center mb-4">
                <span class="text-muted me-2">Grand Total:</span>
                <span class="fs-5 fw-bold" id="grandTotalDisplay">0.00</span>
            </div>

            <div class="mb-4">
                <label class="form-label d-block">Status</label>
                <span class="badge <?= order_status_badge_class($order['status']) ?>"><?= esc(order_status_label($order['status'])) ?></span>
                <div class="form-text">Status changes go through the workflow actions on the Orders list, not this form.</div>
            </div>

            <button type="submit" class="btn btn-primary">Update Order</button>
            <a href="<?= site_url('orders') ?>" class="btn btn-outline-secondary">Cancel</a>

        <?= form_close() ?>
    </div>
</div>

<style>
    /* Tom Select's own Bootstrap 5 theme handles normal/focus states; this
       just mirrors Bootstrap's .is-invalid red border onto its wrapper for
       the client-side duplicate-product warning (see checkDuplicates()) -
       the wrapper is a plain <div>, not a .form-control/.form-select, so
       Bootstrap's own .is-invalid rule never matches it directly. */
    .ts-wrapper.is-invalid .ts-control {
        border-color: #dc3545 !important;
    }
</style>

<script src="https://cdn.jsdelivr.net/npm/tom-select@2/dist/js/tom-select.complete.min.js"></script>
<script>
(function () {
    var products = <?= json_encode(array_map(static fn (array $p): array => [
        'id'    => (string) $p['id'],
        'label' => $p['name'] . ' — ' . $p['sku'],
        'price' => (float) $p['price'],
    ], $products), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    var initialItems = <?= json_encode(array_map(static fn (array $i): array => [
        'product_id' => (string) ($i['product_id'] ?? ''),
        'quantity'   => (string) ($i['quantity'] ?? '1'),
    ], $initialItems), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

    var container          = document.getElementById('itemsContainer');
    var addBtn              = document.getElementById('addItemBtn');
    var grandTotalDisplay   = document.getElementById('grandTotalDisplay');
    var nextIndex           = 0;

    function escapeHtml(str) {
        var div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }

    function buildOptions(selectedId) {
        var html = '<option value="">-- Select Product --</option>';
        products.forEach(function (p) {
            var selected = String(selectedId) === p.id ? ' selected' : '';
            html += '<option value="' + p.id + '" data-price="' + p.price + '"' + selected + '>' + escapeHtml(p.label) + '</option>';
        });
        return html;
    }

    /**
     * Enhances one row's plain <select> (already built by buildOptions(),
     * options/prices/selected-state all still native <option> attributes)
     * into a searchable Tom Select control - reusing the existing Products
     * library already loaded on the page, not a second data source. Tom
     * Select keeps the underlying <select>'s value/selectedIndex in sync,
     * so recalculateRow()/checkDuplicates() (which read straight off the
     * native <select>) need no changes to keep working. Search matches
     * each option's visible text ("Product Name — SKU"), so typing either
     * the name or the SKU finds it - no separate searchField config needed.
     */
    function initProductSelect(select) {
        new TomSelect(select, {
            placeholder: 'Search or select a product',
            maxOptions: null,
            create: false,
        });
    }

    function addRow(item) {
        item = item || { product_id: '', quantity: '1' };
        var index = nextIndex++;

        var row = document.createElement('div');
        row.className = 'row g-2 align-items-start mb-2 item-row';
        row.dataset.index = String(index);
        row.innerHTML =
            '<div class="col-md-4">' +
                '<select class="form-select item-product" name="items[' + index + '][product_id]">' + buildOptions(item.product_id) + '</select>' +
                '<div class="invalid-feedback item-duplicate-feedback">This product is already in the order.</div>' +
            '</div>' +
            '<div class="col-md-2">' +
                '<input type="number" min="1" step="1" class="form-control item-quantity" name="items[' + index + '][quantity]" value="' + escapeHtml(String(item.quantity || '1')) + '">' +
            '</div>' +
            '<div class="col-md-2">' +
                '<input type="text" class="form-control item-unit-price" disabled placeholder="Unit Price">' +
            '</div>' +
            '<div class="col-md-2">' +
                '<input type="text" class="form-control item-line-total" disabled placeholder="Line Total">' +
            '</div>' +
            '<div class="col-md-2">' +
                '<button type="button" class="btn btn-outline-danger btn-sm w-100 remove-item-btn">Remove</button>' +
            '</div>';

        container.appendChild(row);

        var productSelect = row.querySelector('.item-product');

        initProductSelect(productSelect);

        productSelect.addEventListener('change', function () {
            recalculateRow(row);
            checkDuplicates();
            recalculateGrandTotal();
        });
        row.querySelector('.item-quantity').addEventListener('input', function () {
            recalculateRow(row);
            recalculateGrandTotal();
        });
        row.querySelector('.remove-item-btn').addEventListener('click', function () {
            if (productSelect.tomselect) {
                productSelect.tomselect.destroy();
            }
            row.remove();
            checkDuplicates();
            recalculateGrandTotal();
            updateRemoveButtons();
        });

        recalculateRow(row);
        updateRemoveButtons();
    }

    function recalculateRow(row) {
        var select         = row.querySelector('.item-product');
        var qtyInput        = row.querySelector('.item-quantity');
        var unitPriceBox     = row.querySelector('.item-unit-price');
        var lineTotalBox     = row.querySelector('.item-line-total');
        var selectedOption  = select.options[select.selectedIndex];
        var price            = selectedOption ? (parseFloat(selectedOption.getAttribute('data-price')) || 0) : 0;
        var qty              = parseInt(qtyInput.value, 10) || 0;

        unitPriceBox.value = price.toFixed(2);
        lineTotalBox.value = (price * qty).toFixed(2);
    }

    function recalculateGrandTotal() {
        var total = 0;
        container.querySelectorAll('.item-line-total').forEach(function (box) {
            total += parseFloat(box.value) || 0;
        });
        grandTotalDisplay.textContent = total.toFixed(2);
    }

    // Client-side duplicate-product guard (server still re-validates and
    // rejects duplicates authoritatively - see OrderModel::validateAndResolveItems()).
    // Toggles .is-invalid on both the native <select> and its Tom Select
    // wrapper (the actual visible control once enhanced - see
    // initProductSelect()), and shows/hides the feedback text directly
    // rather than relying on Bootstrap's .is-invalid ~ .invalid-feedback
    // sibling-selector CSS, which only ever matches a .form-control/
    // .form-select element immediately before it - not Tom Select's <div>
    // wrapper.
    function checkDuplicates() {
        var seen       = {};
        var duplicated = {};

        container.querySelectorAll('.item-product').forEach(function (select) {
            if (! select.value) {
                return;
            }
            if (seen[select.value]) {
                duplicated[select.value] = true;
            }
            seen[select.value] = true;
        });

        var hasDuplicates = false;

        container.querySelectorAll('.item-row').forEach(function (row) {
            var select      = row.querySelector('.item-product');
            var feedback    = row.querySelector('.item-duplicate-feedback');
            var isDuplicate = !! (select.value && duplicated[select.value]);

            if (isDuplicate) {
                hasDuplicates = true;
            }

            select.classList.toggle('is-invalid', isDuplicate);

            if (select.tomselect) {
                select.tomselect.wrapper.classList.toggle('is-invalid', isDuplicate);
            }

            if (feedback) {
                feedback.style.display = isDuplicate ? 'block' : 'none';
            }
        });

        return hasDuplicates;
    }

    // At least one row must always remain - hide Remove once only one is left.
    function updateRemoveButtons() {
        var rows = container.querySelectorAll('.item-row');
        rows.forEach(function (row) {
            row.querySelector('.remove-item-btn').style.visibility = rows.length > 1 ? 'visible' : 'hidden';
        });
    }

    addBtn.addEventListener('click', function () {
        addRow();
    });

    initialItems.forEach(function (item) {
        addRow(item);
    });
    recalculateGrandTotal();

    container.closest('form').addEventListener('submit', function (e) {
        if (container.querySelectorAll('.item-row').length === 0) {
            e.preventDefault();
            alert('Add at least one product to the order.');

            return;
        }

        if (checkDuplicates()) {
            e.preventDefault();
            alert('Each product can only appear once in an order - combine quantities into a single row instead.');
        }
    });
})();
</script>

<?= $this->endSection() ?>
