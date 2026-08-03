<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Seeds the default Category set. Idempotent by name, same pattern as
 * RoleSeeder: every category in the list is checked for existence first
 * and only inserted if missing, so running this seeder multiple times
 * (or against a database that already has some of these categories) never
 * creates duplicates and never touches an existing row.
 */
class CategorySeeder extends Seeder
{
    public function run()
    {
        $categories = [
            'General',
            'Electronics',
            'Furniture',
            'Office Supplies',
            'Networking',
            'Storage',
            'Accessories',
            'Cleaning',
            'Kitchen',
        ];

        foreach ($categories as $name) {
            $exists = $this->db->table('categories')->where('name', $name)->get()->getRow();

            if ($exists === null) {
                $this->db->table('categories')->insert([
                    'name'       => $name,
                    'status'     => 'active',
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
            }
        }
    }
}
