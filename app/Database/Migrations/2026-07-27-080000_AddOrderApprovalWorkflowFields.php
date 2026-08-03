<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Adds the audit trail columns the manager-approval workflow needs (one
 * latest-occurrence timestamp/actor pair per stage, not a full multi-cycle
 * history log - reopening a rejected order for correction intentionally
 * leaves the prior rejected_at/rejected_by/rejection_reason in place rather
 * than clearing them, so the last rejection stays visible until either a
 * new rejection or an approval overwrites it).
 *
 * The *_by columns use SET NULL on delete (not the CASCADE/CASCADE already
 * used by orders.branch_id/created_by/product_id): those existing columns
 * are required, load-bearing relationships an order cannot exist without,
 * whereas these are optional audit references - deleting a user who once
 * approved/packed/shipped an order must never delete that order.
 *
 * Also renames any existing 'confirmed' orders to 'approved', the closest
 * equivalent in the new workflow (both mean "past initial review, ready to
 * pack") - same data-migration approach as
 * 2026-07-26-080000_UpdateOrderStatusWorkflow's completed -> delivered
 * rename when the workflow was last extended.
 */
class AddOrderApprovalWorkflowFields extends Migration
{
    private const AUDIT_USER_COLUMNS = [
        'submitted_by',
        'approved_by',
        'rejected_by',
        'packed_by',
        'shipped_by',
        'delivered_by',
    ];

    public function up()
    {
        $this->forge->addColumn('orders', [
            'submitted_at' => [
                'type' => 'DATETIME',
                'null' => true,
                'after' => 'status',
            ],
            'submitted_by' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'submitted_at',
            ],
            'approved_at' => [
                'type' => 'DATETIME',
                'null' => true,
                'after' => 'submitted_by',
            ],
            'approved_by' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'approved_at',
            ],
            'rejected_at' => [
                'type' => 'DATETIME',
                'null' => true,
                'after' => 'approved_by',
            ],
            'rejected_by' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'rejected_at',
            ],
            'rejection_reason' => [
                'type' => 'TEXT',
                'null' => true,
                'after' => 'rejected_by',
            ],
            'packed_at' => [
                'type' => 'DATETIME',
                'null' => true,
                'after' => 'rejection_reason',
            ],
            'packed_by' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'packed_at',
            ],
            'shipped_at' => [
                'type' => 'DATETIME',
                'null' => true,
                'after' => 'packed_by',
            ],
            'shipped_by' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'shipped_at',
            ],
            'delivered_at' => [
                'type' => 'DATETIME',
                'null' => true,
                'after' => 'shipped_by',
            ],
            'delivered_by' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'delivered_at',
            ],
        ]);

        foreach (self::AUDIT_USER_COLUMNS as $column) {
            $this->forge->addKey($column);
            $this->forge->addForeignKey($column, 'users', 'id', 'CASCADE', 'SET NULL', 'orders_' . $column . '_foreign');
        }

        $this->forge->processIndexes('orders');

        $this->db->table('orders')->where('status', 'confirmed')->update(['status' => 'approved']);
    }

    public function down()
    {
        $this->db->table('orders')->where('status', 'approved')->update(['status' => 'confirmed']);

        foreach (self::AUDIT_USER_COLUMNS as $column) {
            $this->forge->dropForeignKey('orders', 'orders_' . $column . '_foreign');
        }

        $this->forge->dropColumn('orders', [
            'submitted_at', 'submitted_by',
            'approved_at', 'approved_by',
            'rejected_at', 'rejected_by', 'rejection_reason',
            'packed_at', 'packed_by',
            'shipped_at', 'shipped_by',
            'delivered_at', 'delivered_by',
        ]);
    }
}
