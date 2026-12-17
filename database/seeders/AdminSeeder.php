<?php

namespace Database\Seeders;

use App\Models\Admin;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $ketuaRole = Role::where('name', 'ketua')->firstOrFail();
        $sekretarisRole = Role::where('name', 'sekretaris')->firstOrFail();

        $ketuaPassword = env('ORBIT_KETUA_PASSWORD');
        $sekretarisPassword = env('ORBIT_SEKRETARIS_PASSWORD');

        if ($ketuaPassword) {
            Admin::firstOrCreate(
                ['email' => env('ORBIT_KETUA_EMAIL', 'ketua@orbit.local')],
                [
                    'role_id' => $ketuaRole->id,
                    'name' => env('ORBIT_KETUA_NAME', 'Ketua Organisasi'),
                    'password' => Hash::make($ketuaPassword),
                    'is_active' => true,
                ]
            );
        }

        if ($sekretarisPassword) {
            Admin::firstOrCreate(
                ['email' => env('ORBIT_SEKRETARIS_EMAIL', 'sekretaris@orbit.local')],
                [
                    'role_id' => $sekretarisRole->id,
                    'name' => env('ORBIT_SEKRETARIS_NAME', 'Sekretaris Organisasi'),
                    'password' => Hash::make($sekretarisPassword),
                    'is_active' => true,
                ]
            );
        }
    }
}
