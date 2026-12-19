<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Division;
use App\Models\FinancialAttachment;
use App\Models\Role;
use App\Policies\AdminPolicy;
use App\Policies\OperationalPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthorizationPolicyTest extends TestCase
{
    use RefreshDatabase;

    private Admin $ketua;
    private Admin $sekretaris;
    private Division $division;

    protected function setUp(): void
    {
        parent::setUp();

        $ketuaRole = Role::create(['name' => 'ketua', 'display_name' => 'Ketua']);
        $sekretarisRole = Role::create(['name' => 'sekretaris', 'display_name' => 'Sekretaris']);

        $this->ketua = Admin::create([
            'role_id' => $ketuaRole->id,
            'name' => 'Ketua Orbit',
            'email' => 'ketua-auth@orbit.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $this->sekretaris = Admin::create([
            'role_id' => $sekretarisRole->id,
            'name' => 'Sekretaris Orbit',
            'email' => 'sekretaris-auth@orbit.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $this->division = Division::create([
            'name' => 'Divisi IT',
            'description' => 'Teknologi Informasi',
        ]);
    }

    public function test_guest_receives_401_on_internal_json_endpoints(): void
    {
        $this->getJson('/internal/work-programs')->assertUnauthorized();
        $this->getJson('/internal/lpj-documents')->assertUnauthorized();
        $this->getJson('/internal/finance/categories')->assertUnauthorized();
        $this->getJson('/internal/audit-logs')->assertUnauthorized();
        $this->postJson('/internal/work-programs', [])->assertUnauthorized();
    }

    public function test_ketua_is_read_only_on_operational_endpoints(): void
    {
        $this->actingAs($this->ketua);

        $this->getJson('/internal/work-programs')->assertOk();
        $this->getJson('/internal/lpj-documents')->assertOk();
        $this->getJson('/internal/finance/categories')->assertOk();
        $this->getJson('/internal/audit-logs')->assertOk();

        $this->postJson('/internal/work-programs', [
            'title' => 'Proker Ketua',
            'division_id' => $this->division->id,
            'period_year' => 2026,
        ])->assertForbidden();

        $this->postJson('/internal/finance/categories', [
            'name' => 'Kategori Ketua',
            'type' => 'income',
        ])->assertForbidden();
    }

    public function test_sekretaris_can_perform_operational_writes(): void
    {
        $this->actingAs($this->sekretaris);

        $this->postJson('/internal/work-programs', [
            'title' => 'Proker Sekretaris',
            'division_id' => $this->division->id,
            'period_year' => 2026,
        ])->assertCreated();

        $this->postJson('/internal/finance/categories', [
            'name' => 'Kategori Sekretaris',
            'type' => 'income',
        ])->assertCreated();
    }

    public function test_admin_policy_allows_ketua_to_deactivate_sekretaris_only(): void
    {
        $this->assertTrue(Gate::forUser($this->ketua)->allows('deactivate', $this->sekretaris));
        $this->assertFalse(Gate::forUser($this->ketua)->allows('deactivate', $this->ketua));
        $this->assertFalse(Gate::forUser($this->ketua)->allows('create', Admin::class));
        $this->assertFalse(Gate::forUser($this->ketua)->allows('update', Admin::class));

        $this->assertTrue(Gate::forUser($this->sekretaris)->allows('create', Admin::class));
        $this->assertFalse(Gate::forUser($this->sekretaris)->allows('deactivate', $this->sekretaris));
    }

    public function test_audit_log_policy_is_read_only_for_both_roles(): void
    {
        $log = AuditLog::create([
            'admin_id' => $this->sekretaris->id,
            'role_name' => 'sekretaris',
            'action' => 'test',
            'module' => 'system',
            'record_id' => 1,
        ]);

        $this->assertTrue(Gate::forUser($this->ketua)->allows('viewAny', AuditLog::class));
        $this->assertTrue(Gate::forUser($this->sekretaris)->allows('viewAny', AuditLog::class));
        $this->assertFalse(Gate::forUser($this->ketua)->allows('update', $log));
        $this->assertFalse(Gate::forUser($this->sekretaris)->allows('update', $log));
        $this->assertFalse(Gate::forUser($this->ketua)->allows('delete', $log));
        $this->assertFalse(Gate::forUser($this->sekretaris)->allows('delete', $log));
    }

    public function test_operational_policy_covers_financial_attachments_and_view_actions(): void
    {
        $this->assertInstanceOf(OperationalPolicy::class, Gate::getPolicyFor(FinancialAttachment::class));

        $attachment = new FinancialAttachment();

        foreach ([$this->ketua, $this->sekretaris] as $admin) {
            $this->assertTrue(Gate::forUser($admin)->allows('viewAny', FinancialAttachment::class));
            $this->assertTrue(Gate::forUser($admin)->allows('view', $attachment));
            $this->assertTrue(Gate::forUser($admin)->allows('view', Division::class));
        }

        $this->assertFalse(Gate::forUser($this->ketua)->allows('create', FinancialAttachment::class));
        $this->assertTrue(Gate::forUser($this->sekretaris)->allows('create', FinancialAttachment::class));
    }

    public function test_admin_policy_methods_and_inactive_admin_are_enforced(): void
    {
        $this->assertInstanceOf(AdminPolicy::class, Gate::getPolicyFor(Admin::class));

        $this->assertTrue(Gate::forUser($this->ketua)->allows('viewAny', Admin::class));
        $this->assertTrue(Gate::forUser($this->ketua)->allows('view', $this->sekretaris));
        $this->assertFalse(Gate::forUser($this->ketua)->allows('create', Admin::class));
        $this->assertFalse(Gate::forUser($this->ketua)->allows('update', $this->sekretaris));
        $this->assertTrue(Gate::forUser($this->ketua)->allows('deactivate', $this->sekretaris));
        $this->assertFalse(Gate::forUser($this->ketua)->allows('activate', $this->sekretaris));

        $this->assertTrue(Gate::forUser($this->sekretaris)->allows('create', Admin::class));
        $this->assertTrue(Gate::forUser($this->sekretaris)->allows('update', $this->ketua));
        $this->assertTrue(Gate::forUser($this->sekretaris)->allows('deactivate', $this->ketua));
        $this->assertTrue(Gate::forUser($this->sekretaris)->allows('activate', $this->ketua));
        $this->assertFalse(Gate::forUser($this->sekretaris)->allows('deactivate', $this->sekretaris));
        $this->assertFalse(Gate::forUser($this->sekretaris)->allows('activate', $this->sekretaris));

        $inactive = Admin::create([
            'role_id' => $this->sekretaris->role_id,
            'name' => 'Sekretaris Nonaktif',
            'email' => 'sekretaris-inactive@orbit.test',
            'password' => Hash::make('password123'),
            'is_active' => false,
        ]);

        $this->assertFalse(Gate::forUser($inactive)->allows('viewAny', Admin::class));
        $this->assertFalse(Gate::forUser($inactive)->allows('viewAny', Division::class));
        $this->assertFalse(Gate::forUser($inactive)->allows('create', Division::class));
        $this->assertFalse(Gate::forUser($inactive)->allows('deactivate', $this->ketua));
    }
}
