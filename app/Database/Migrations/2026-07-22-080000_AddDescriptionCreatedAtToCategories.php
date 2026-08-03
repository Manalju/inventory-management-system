<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddDescriptionCreatedAtToCategories extends Migration
{
    public function up()
    {
        $this->forge->addColumn('categories', [
            'description' => [
                'type' => 'TEXT',
                'null' => true,
                'after' => 'name',
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
                'after' => 'description',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('categories', ['description', 'created_at']);
    }
}
