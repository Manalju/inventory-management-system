<?php

namespace App\Models;

use CodeIgniter\Model;

class OrderItemModel extends Model
{
    protected $table          = 'order_items';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useSoftDeletes = false;
    protected $useTimestamps  = false;

    protected $allowedFields = [
        'order_id',
        'product_id',
        'quantity',
        'price',
    ];

    protected $validationRules = [
        'order_id'   => 'required|integer|is_not_unique[orders.id]',
        'product_id' => 'required|integer|is_not_unique[products.id]',
        'quantity'   => 'required|integer|greater_than[0]',
        'price'      => 'required|decimal',
    ];
    protected $validationMessages = [];
    protected $skipValidation     = false;

    /**
     * Inserts one order_items row for a freshly created (or backfilled)
     * order.
     *
     * @return int|false Insert ID on success, false on validation failure.
     */
    public function insertForOrder(int $orderId, int $productId, int $quantity, float $price)
    {
        return $this->insert([
            'order_id'   => $orderId,
            'product_id' => $productId,
            'quantity'   => $quantity,
            'price'      => $price,
        ]);
    }

    /**
     * Inserts every line of a (possibly multi-product) order in one go -
     * the Phase 2 entry point used by OrderModel::createOrder(). Each
     * $items entry is ['product_id' => int, 'quantity' => int, 'price' =>
     * float] - already fully resolved/validated by the caller (server-side
     * price, never the browser's). Stops and returns false on the first
     * row that fails to insert; the caller is expected to be inside a DB
     * transaction so a false return here leads to a full rollback.
     */
    public function insertManyForOrder(int $orderId, array $items): bool
    {
        foreach ($items as $item) {
            $id = $this->insertForOrder(
                $orderId,
                (int) $item['product_id'],
                (int) $item['quantity'],
                (float) $item['price'],
            );

            if ($id === false) {
                return false;
            }
        }

        return true;
    }

    /**
     * Keeps a single-item order's order_items row synchronized with its
     * orders row after a legacy (non-items) update path. Updates every
     * existing row for $orderId - normally just one - and falls back to
     * inserting a row if none exists yet. Returns false only on an actual
     * validation/DB failure, never merely because there was nothing to
     * update.
     */
    public function updateForOrder(int $orderId, int $productId, int $quantity, float $price): bool
    {
        $existingRows = $this->where('order_id', $orderId)->findAll();

        if (empty($existingRows)) {
            return $this->insertForOrder($orderId, $productId, $quantity, $price) !== false;
        }

        foreach ($existingRows as $row) {
            $updated = $this->update($row['id'], [
                'order_id'   => $orderId,
                'product_id' => $productId,
                'quantity'   => $quantity,
                'price'      => $price,
            ]);

            if (! $updated) {
                return false;
            }
        }

        return true;
    }

    /**
     * Replaces every order_items row for $orderId with exactly $items -
     * the Phase 2 edit-sync entry point used by OrderModel::updateOrder().
     * Implemented as delete-then-insert rather than a per-row diff: the
     * end state (item rows exactly matching what was submitted) is
     * identical either way, and this is far simpler/safer than matching
     * submitted rows back to specific existing order_items ids. The
     * caller runs this inside its own DB transaction, so a mid-way
     * failure here is rolled back along with everything else - there is
     * no window where an order is left with a partial item set.
     *
     * @param list<array{product_id:int, quantity:int, price:float}> $items
     */
    public function replaceForOrder(int $orderId, array $items): bool
    {
        if (! $this->deleteForOrder($orderId)) {
            return false;
        }

        return $this->insertManyForOrder($orderId, $items);
    }

    /**
     * Deletes every order_items row belonging to $orderId - used when the
     * order itself is deleted, and as the first step of replaceForOrder().
     * The FK is already ON DELETE CASCADE at the schema level (see
     * CreateOrderItems migration), but this makes the cleanup explicit
     * rather than relying silently on that.
     */
    public function deleteForOrder(int $orderId): bool
    {
        return $this->where('order_id', $orderId)->delete();
    }

    /**
     * All order_items rows for one order, as stored (no product details
     * joined in) - used internally for stock validation/deduction, where
     * only product_id/quantity/price are needed.
     */
    public function getByOrderId(int $orderId): array
    {
        return $this->where('order_id', $orderId)->findAll();
    }

    /**
     * One order's items with product name/SKU/status/current-stock resolved
     * via join, for display (View/Details modal, CSV export). Ordered by
     * id so the display order matches insertion order (which for a
     * replaceForOrder()'d order is the order the user last submitted the
     * rows in).
     */
    public function getOrderItemsWithProductDetails(int $orderId): array
    {
        return $this->select('order_items.id, order_items.order_id, order_items.product_id, order_items.quantity, order_items.price, products.name AS product_name, products.sku AS product_sku, products.status AS product_status, products.quantity AS available_stock')
            ->join('products', 'products.id = order_items.product_id', 'left')
            ->where('order_items.order_id', $orderId)
            ->orderBy('order_items.id', 'ASC')
            ->findAll();
    }

    /**
     * Every item (product name/SKU/current-stock resolved) for a whole
     * batch of orders in a single query, grouped by order_id - powers
     * list-level "N items / first product +N more" summaries (Orders list,
     * Dashboard, Reports) without an N+1 query per order row. Returns
     * [order_id => list<array{product_id, product_name, product_sku, quantity, price, available_stock}>].
     *
     * @param list<int> $orderIds
     * @return array<int, list<array<string, mixed>>>
     */
    public function getItemsForOrders(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }

        $rows = $this->select('order_items.order_id, order_items.product_id, order_items.quantity, order_items.price, products.name AS product_name, products.sku AS product_sku, products.quantity AS available_stock')
            ->join('products', 'products.id = order_items.product_id', 'left')
            ->whereIn('order_items.order_id', $orderIds)
            ->orderBy('order_items.id', 'ASC')
            ->findAll();

        $grouped = [];

        foreach ($rows as $row) {
            $grouped[(int) $row['order_id']][] = $row;
        }

        return $grouped;
    }

    /**
     * Sum of quantity * price across one order's items, computed safely in
     * the database rather than trusting orders.total to already be
     * correct - used where a fresh, authoritative total is needed (e.g.
     * verifying orders.total during testing/auditing). OrderModel itself
     * still computes and stores orders.total directly from the same
     * resolved items at create/edit time; this is a read-only cross-check,
     * not the primary source of orders.total.
     */
    public function sumForOrder(int $orderId): float
    {
        $row = $this->select('SUM(quantity * price) AS items_total', false)
            ->where('order_id', $orderId)
            ->get()
            ->getRowArray();

        return (float) ($row['items_total'] ?? 0);
    }
}
