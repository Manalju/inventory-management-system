<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * The default entry point for `php spark db:seed` (with no argument) and
 * the single, ordered place to run every seeder for a fresh setup - run
 * explicitly via `php spark db:seed DatabaseSeeder`.
 *
 * Execution order and why:
 *
 *   1. RoleSeeder     - no dependencies of its own. Must run before
 *                       AdminUserSeeder, which assigns a role_id to the
 *                       admin user it creates.
 *   2. CategorySeeder - no dependencies of its own; independent of Roles.
 *                       Seeded here (rather than left for the app to create
 *                       lazily) because products.category_id is a required
 *                       FK, so a working Products screen needs at least one
 *                       category to exist from the very first run.
 *   3. AdminUserSeeder - depends on RoleSeeder (needs the 'Admin' role's id)
 *                       and also creates a default 'Main Branch' row if one
 *                       doesn't already exist (users.branch_id is a
 *                       required FK). Must run last of these three.
 *
 * All three seeders are idempotent (each checks for an existing row before
 * inserting), so running this - or any of them individually - more than
 * once never creates duplicates and never touches existing data.
 */
class DatabaseSeeder extends Seeder
{
    public function run()
    {
        $this->call(RoleSeeder::class);
        $this->call(CategorySeeder::class);
        $this->call(AdminUserSeeder::class);
    }
}
