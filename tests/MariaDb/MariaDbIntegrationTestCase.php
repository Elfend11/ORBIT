<?php

namespace Tests\MariaDb;

use App\Models\Admin;
use App\Models\Role;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\MariaDb\Support\InteractsWithPrivateStorage;
use Tests\MariaDb\Support\MariaDbTestGuard;
use Tests\TestCase;

abstract class MariaDbIntegrationTestCase extends TestCase
{
    use DatabaseTransactions;
    use InteractsWithPrivateStorage;

    protected string $suffix;

    protected function setUp(): void
    {
        parent::setUp();

        MariaDbTestGuard::assertSafeTarget();

        $this->setUpPrivateStorage('integration');
        $this->suffix = Str::lower(Str::random(10));
    }

    protected function tearDown(): void
    {
        $this->tearDownPrivateStorage();
        $this->cleanupTempFiles();

        parent::tearDown();
    }

    /**
     * @return array{ketua: Admin, sekretaris: Admin}
     */
    protected function seedAdmins(): array
    {
        $this->seed(RoleSeeder::class);

        $ketuaRole = Role::where('name', 'ketua')->firstOrFail();
        $secretaryRole = Role::where('name', 'sekretaris')->firstOrFail();

        $ketua = Admin::create([
            'role_id' => $ketuaRole->id,
            'name' => 'Ketua ' . $this->suffix,
            'email' => 'ketua-' . $this->suffix . '@example.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $sekretaris = Admin::create([
            'role_id' => $secretaryRole->id,
            'name' => 'Sekretaris ' . $this->suffix,
            'email' => 'sekretaris-' . $this->suffix . '@example.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        return ['ketua' => $ketua, 'sekretaris' => $sekretaris];
    }
}
