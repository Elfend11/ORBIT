<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            [
                'name' => 'ketua',
                'display_name' => 'Ketua',
                'description' => 'Pengawas organisasi dengan akses baca (read-only) terhadap data operasional.',
            ],
            [
                'name' => 'sekretaris',
                'display_name' => 'Sekretaris',
                'description' => 'Pengelola utama operasional dan administrasi ORBIT.',
            ],
        ];

        foreach ($roles as $role) {
            Role::firstOrCreate(['name' => $role['name']], $role);
        }
    }
}
