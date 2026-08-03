<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Adds the cancellation audit trail (cancelled_at/cancelled_by/
 * cancellation_reason), matching the existing pattern already used for
 * submitted/approved/rejected/packed/shipped/delivered (see
 * 2026-07-27-080000_AddOrderApprovalWorkflowFields). cancelled_by uses the
 * same ON DELETE SET NULL as those columns - it's an optional audit
 * reference, not a required relationship the order depends on.
 */
class AddOrderCancellationFields extends Migration
{
    public function up()
    {
        $this->forge->addColumn('orders', [
            'cancelled_at' => [
                'type' => 'DATETIME',
                'null' => true,
                'after' => 'delivered_by',
            ],
            'cancelled_by' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'cancelled_at',
            ],
            'cancellation_reason' => [
                'type' => 'TEXT',
                'null' => true,
                'after' => 'cancelled_by',
            ],
        ]);

        $this->forge->addKey('cancelled_by');
        $this->forge->addForeignKey('cancelled_by', 'users', 'id', 'CASCADE', 'SET NULL', 'orders_cancelled_by_foreign');

        $this->forge->processIndexes('orders');
    }

    public function down()
    {
        $this->forge->dropForeignKey('orders', 'orders_cancelled_by_foreign');
        $this->forge->dropColumn('orders', ['cancelled_at', 'cancelled_by', 'cancellation_reason']);
    }
}
