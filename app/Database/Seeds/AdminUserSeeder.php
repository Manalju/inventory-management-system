<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    public function run()
    {
        // Admin role must exist before it can be assigned.
        $this->call(RoleSeeder::class);

        $adminRole = $this->db->table('roles')->where('name', 'Admin')->get()->getRow();

        // users.branch_id is a required FK; create a default branch if none exists yet.
        $branch = $this->db->table('branches')->where('name', 'Main Branch')->get()->getRow();

        if ($branch === null) {
            $this->db->table('branches')->insert([
                'name'     => 'Main Branch',
                'location' => 'Head Office',
            ]);

            $branch = $this->db->table('branches')->where('name', 'Main Branch')->get()->getRow();
        }

        $existingUser = $this->db->table('users')->where('email', 'admin@example.com')->get()->getRow();

        if ($existingUser === null) {
            $this->db->table('users')->insert([
                'name'          => 'Administrator',
                'email'         => 'admin@example.com',
                'password_hash' => password_hash('Admin@123', PASSWORD_DEFAULT),
                'role_id'       => $adminRole->id,
                'branch_id'     => $branch->id,
                'status'        => 'active',
                'created_at'    => date('Y-m-d H:i:s'),
            ]);
        }
    }
}
