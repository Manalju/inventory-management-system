<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Data migration (no schema change): renames the existing 'Viewer' role to
 * 'Branch Manager' to align with the project brief's actual role model.
 * The role's id (and therefore every user's role_id) is untouched - only
 * the display name changes.
 */
class RenameViewerRoleToBranchManager extends Migration
{
    public function up()
    {
        $this->db->table('roles')
            ->where('name', 'Viewer')
            ->update(['name' => 'Branch Manager']);
    }

    public function down()
    {
        $this->db->table('roles')
            ->where('name', 'Branch Manager')
            ->update(['name' => 'Viewer']);
    }
}
