<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * users.branch_id was NOT NULL (required for every role). Per the "central
 * Inventory Manager" business decision, branch assignment is now optional
 * for Admin and Inventory Manager (both globally-scoped - see
 * branch_scope_id()) while remaining required for Branch Manager/Staff
 * (enforced in UserModel's validation, not at the schema level, since a
 * value-dependent-on-another-field rule isn't expressible as a static DB
 * constraint). The FK itself (ON DELETE CASCADE, ON UPDATE CASCADE) is
 * unaffected - a nullable FK column simply has no cascade effect while its
 * value is NULL.
 */
class MakeUserBranchIdNullable extends Migration
{
    public function up()
    {
        $this->forge->modifyColumn('users', [
            'branch_id' => [
                'name'       => 'branch_id',
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
            ],
        ]);
    }

    public function down()
    {
        $this->forge->modifyColumn('users', [
            'branch_id' => [
                'name'       => 'branch_id',
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => false,
            ],
        ]);
    }
}
