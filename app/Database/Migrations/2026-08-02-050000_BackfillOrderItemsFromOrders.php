<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Phase-1 order_items backfill: inserts one order_items row for every
 * existing order that has product_id/quantity/unit_price set (i.e. every
 * order created under the current single-product-per-order design, which
 * is all of them - see AddProductFieldsToOrders), mirroring exactly what
 * OrderModel::createOrder()/updateOrder() now do for new/edited orders.
 *
 * Idempotent: skips any order that already has a matching order_items row,
 * so running this more than once (e.g. re-deploying) never creates
 * duplicates. Does not touch or delete any existing orders data - this is
 * purely additive.
 */
class BackfillOrderItemsFromOrders extends Migration
{
    public function up()
    {
        $orders = $this->db->table('orders')
            ->select('id, product_id, quantity, unit_price')
            ->where('product_id IS NOT NULL')
            ->where('quantity IS NOT NULL')
            ->where('unit_price IS NOT NULL')
            ->get()
            ->getResultArray();

        foreach ($orders as $order) {
            $alreadyHasItem = $this->db->table('order_items')
                ->where('order_id', $order['id'])
                ->countAllResults() > 0;

            if ($alreadyHasItem) {
                continue;
            }

            $this->db->table('order_items')->insert([
                'order_id'   => $order['id'],
                'product_id' => $order['product_id'],
                'quantity'   => $order['quantity'],
                'price'      => $order['unit_price'],
            ]);
        }
    }

    public function down()
    {
        // Intentionally a no-op: this is a one-way data backfill, not a
        // schema change. From the moment this migration ships, the
        // application itself also inserts into order_items on every new
        // order (see OrderModel::createOrder()), so there is no reliable
        // way to distinguish "rows this migration backfilled" from "rows
        // the application has created since" in order to reverse only the
        // former. Per this phase's "do not delete or alter existing order
        // data" requirement, down() deliberately leaves order_items data
        // alone rather than risk deleting real rows.
    }
}
