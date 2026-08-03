<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddProductFieldsToOrders extends Migration
{
    public function up()
    {
        $this->forge->addColumn('orders', [
            'order_number' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'null'       => true,
                'after'      => 'id',
            ],
            'product_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'after'      => 'branch_id',
            ],
            'quantity' => [
                'type'       => 'INT',
                'constraint' => 11,
                'after'      => 'product_id',
            ],
            'unit_price' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,2',
                'after'      => 'quantity',
            ],
        ]);

        $this->forge->addKey('product_id');
        $this->forge->addForeignKey('product_id', 'products', 'id', 'CASCADE', 'CASCADE');
        $this->forge->processIndexes('orders');
    }

    public function down()
    {
        $this->forge->dropForeignKey('orders', 'orders_product_id_foreign');
        $this->forge->dropColumn('orders', ['order_number', 'product_id', 'quantity', 'unit_price']);
    }
}
