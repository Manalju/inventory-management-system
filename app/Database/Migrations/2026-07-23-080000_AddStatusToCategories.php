<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddStatusToCategories extends Migration
{
    public function up()
    {
        $this->forge->addColumn('categories', [
            'status' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
                'default'    => 'active',
                'after'      => 'description',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('categories', 'status');
    }
}
