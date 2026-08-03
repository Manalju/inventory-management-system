<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run()
    {
        $roles = ['Admin', 'Staff', 'Branch Manager', 'Inventory Manager'];

        foreach ($roles as $role) {
            $exists = $this->db->table('roles')->where('name', $role)->get()->getRow();

            if ($exists === null) {
                $this->db->table('roles')->insert(['name' => $role]);
            }
        }
    }
}
