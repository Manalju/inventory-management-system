<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddQuantityStatusCreatedAtToProducts extends Migration
{
    public function up()
    {
        $this->forge->addColumn('products', [
            'quantity' => [
                'type'       => 'INT',
                'constraint' => 11,
                'default'    => 0,
                'after'      => 'price',
            ],
            'status' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
                'default'    => 'active',
                'after'      => 'quantity',
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
                'after' => 'status',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('products', ['quantity', 'status', 'created_at']);
    }
}
