<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Data-only migration (no schema change): backfills the new 'Inventory
 * Manager' role for a database that was already seeded before this role
 * existed - mirrors RenameViewerRoleToBranchManager's approach of editing
 * already-seeded role data via a migration.
 *
 * On a brand-new, not-yet-seeded database this is a deliberate no-op: it
 * only acts once the three original roles (Admin, Staff, Branch Manager)
 * are already present. RoleSeeder has been updated to include 'Inventory
 * Manager' in its own list, so a fresh install gets all four roles inserted
 * in order by the seeder instead, landing on the same id (4) that
 * role_permissions()/order_workflow_transitions() hardcode for it.
 */
class AddInventoryManagerRole extends Migration
{
    public function up()
    {
        $roles = $this->db->table('roles');

        $baseRolesSeeded = $roles->where('name', 'Admin')->get()->getRow() !== null
            && $roles->where('name', 'Staff')->get()->getRow() !== null
            && $roles->where('name', 'Branch Manager')->get()->getRow() !== null;

        if (! $baseRolesSeeded) {
            return;
        }

        $exists = $roles->where('name', 'Inventory Manager')->get()->getRow();

        if ($exists !== null) {
            return;
        }

        $idTaken = $roles->where('id', 4)->get()->getRow();

        $roles->insert($idTaken === null
            ? ['id' => 4, 'name' => 'Inventory Manager']
            : ['name' => 'Inventory Manager']);
    }

    public function down()
    {
        $this->db->table('roles')
            ->where('name', 'Inventory Manager')
            ->delete();
    }
}
