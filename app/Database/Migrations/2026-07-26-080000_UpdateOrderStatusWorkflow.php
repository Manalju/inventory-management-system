<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Data-only migration: the order workflow now has 6 statuses (pending,
 * confirmed, packed, shipped, delivered, cancelled) instead of the old 3
 * (pending, completed, cancelled). 'completed' is no longer a valid status
 * going forward, so any existing orders using it are renamed to its
 * workflow equivalent, 'delivered'. No schema change is needed - orders.status
 * is already VARCHAR(30), which comfortably fits every new status value.
 */
class UpdateOrderStatusWorkflow extends Migration
{
    public function up()
    {
        $this->db->table('orders')
            ->where('status', 'completed')
            ->update(['status' => 'delivered']);
    }

    public function down()
    {
        $this->db->table('orders')
            ->where('status', 'delivered')
            ->update(['status' => 'completed']);
    }
}
