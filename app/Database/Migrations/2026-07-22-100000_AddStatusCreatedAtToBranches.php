<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddStatusCreatedAtToBranches extends Migration
{
    public function up()
    {
        $this->forge->addColumn('branches', [
            'status' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
                'default'    => 'active',
                'after'      => 'location',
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
        $this->forge->dropColumn('branches', ['status', 'created_at']);
    }
}
