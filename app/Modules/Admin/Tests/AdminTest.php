<?php

namespace App\Modules\Admin\Tests;

use App\Modules\Admin\Events\AdminUserCreated;
use App\Modules\Admin\Events\ConfigUpdated;
use App\Modules\Admin\Events\RoleAssigned;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\AuditLog;
use App\Modules\Admin\Models\Permission;
use App\Modules\Admin\Models\Role;
use App\Modules\Admin\Models\SystemConfig;
use App\Modules\Admin\Services\AdminService;
use App\Modules\Admin\Services\AuditService;
use App\Modules\Admin\Services\ConfigService;
use App\Modules\Admin\Services\RoleService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Admin Module Feature Tests
 *
 * Covers: admin user CRUD, RBAC assignment, gate enforcement,
 * audit logging, config service (cache + encryption), and dashboard metrics.
 *
 * Multi-connection note: RefreshDatabase only migrates the default DB connection.
 * We manually migrate and rollback the 'admin' connection in setUp/tearDown.
 */
class AdminTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // RefreshDatabase handles the default (core) connection.
        // Manually migrate the admin connection for Admin module tables.
        Artisan::call('migrate', [
            '--path'     => 'app/Modules/Admin/Database/Migrations',
            '--database' => 'admin',
            '--force'    => true,
        ]);

        Artisan::call('db:seed', [
            '--class' => \App\Modules\Admin\Database\Seeders\AdminSeeder::class,
        ]);
    }

    protected function tearDown(): void
    {
        // Roll back admin connection tables to keep each test isolated
        Artisan::call('migrate:rollback', [
            '--path'     => 'app/Modules/Admin/Database/Migrations',
            '--database' => 'admin',
            '--force'    => true,
        ]);

        parent::tearDown();
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Admin User CRUD
    // ─────────────────────────────────────────────────────────────────────────

    /** @test */
    public function test_super_admin_can_create_a_new_admin_user(): void
    {
        Event::fake([AdminUserCreated::class]);

        $superAdmin = $this->createSuperAdmin();
        $this->actingAs($superAdmin, 'admin');

        $response = $this->postJson('/api/v1/admin/users', [
            'name'                  => 'KYC Reviewer One',
            'email'                 => 'kyc1@blocpoint.com',
            'password'              => 'Secure@Pass123',
            'password_confirmation' => 'Secure@Pass123',
            'role'                  => 'kyc_reviewer',
        ]);

        $response->assertStatus(201)
            ->assertJsonStructure(['data' => ['id', 'name', 'email', 'status']]);

        $this->assertDatabaseHas('admin_users', ['email' => 'kyc1@blocpoint.com'], 'admin');
        Event::assertDispatched(AdminUserCreated::class);
    }

    /** @test */
    public function test_super_admin_can_suspend_an_admin_user(): void
    {
        $superAdmin = $this->createSuperAdmin();
        $target = $this->createAdminUser('support');

        $this->actingAs($superAdmin, 'admin');

        $response = $this->postJson("/api/v1/admin/users/{$target->id}/suspend");

        $response->assertStatus(200);
        $this->assertDatabaseHas('admin_users', ['id' => $target->id, 'status' => 'suspended'], 'admin');
    }

    /** @test */
    public function test_non_super_admin_cannot_manage_admin_users(): void
    {
        $kycReviewer = $this->createAdminUser('kyc_reviewer');
        $this->actingAs($kycReviewer, 'admin');

        $response = $this->getJson('/api/v1/admin/users');

        $response->assertStatus(403);
    }

    /** @test */
    public function test_super_admin_can_activate_a_suspended_admin(): void
    {
        $superAdmin = $this->createSuperAdmin();
        $target = $this->createAdminUser('support', 'suspended');

        $this->actingAs($superAdmin, 'admin');

        $response = $this->postJson("/api/v1/admin/users/{$target->id}/activate");

        $response->assertStatus(200);
        $this->assertDatabaseHas('admin_users', ['id' => $target->id, 'status' => 'active'], 'admin');
    }

    // ─────────────────────────────────────────────────────────────────────────
    // RBAC — Role Assignment
    // ─────────────────────────────────────────────────────────────────────────

    /** @test */
    public function test_super_admin_can_assign_a_role_to_admin_user(): void
    {
        Event::fake([RoleAssigned::class]);

        $superAdmin = $this->createSuperAdmin();
        $target = $this->createAdminUser('support');

        $this->actingAs($superAdmin, 'admin');

        $response = $this->postJson("/api/v1/admin/users/{$target->id}/roles", [
            'role' => 'kyc_reviewer',
        ]);

        $response->assertStatus(200);
        $this->assertTrue($target->fresh()->hasRole('kyc_reviewer'));
        Event::assertDispatched(RoleAssigned::class);
    }

    /** @test */
    public function test_assigning_non_existent_role_returns_422(): void
    {
        $superAdmin = $this->createSuperAdmin();
        $target = $this->createAdminUser('support');
        $this->actingAs($superAdmin, 'admin');

        $response = $this->postJson("/api/v1/admin/users/{$target->id}/roles", [
            'role' => 'ghost_role',
        ]);

        $response->assertStatus(422);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // RBAC — Permission Gates
    // ─────────────────────────────────────────────────────────────────────────

    /** @test */
    public function test_kyc_reviewer_can_access_kyc_queue_but_not_system_config(): void
    {
        $kycReviewer = $this->createAdminUserWithRole('kyc_reviewer');
        $this->actingAs($kycReviewer, 'admin');

        // kyc.view permission → allowed
        $this->assertTrue(Gate::check('kyc.view'));

        // config.view permission → denied (super_admin only)
        $this->assertFalse(Gate::check('config.view'));
    }

    /** @test */
    public function test_finance_admin_can_reverse_transactions_but_not_approve_kyc(): void
    {
        $financeAdmin = $this->createAdminUserWithRole('finance');
        $this->actingAs($financeAdmin, 'admin');

        $this->assertTrue(Gate::check('transactions.reverse'));
        $this->assertFalse(Gate::check('kyc.approve'));
    }

    /** @test */
    public function test_super_admin_passes_all_permission_gates(): void
    {
        $superAdmin = $this->createSuperAdmin();
        $this->actingAs($superAdmin, 'admin');

        $this->assertTrue(Gate::check('kyc.approve'));
        $this->assertTrue(Gate::check('transactions.reverse'));
        $this->assertTrue(Gate::check('config.view'));
        $this->assertTrue(Gate::check('risk.resolve'));
    }

    /** @test */
    public function test_support_admin_has_read_only_access(): void
    {
        $support = $this->createAdminUserWithRole('support');
        $this->actingAs($support, 'admin');

        $this->assertTrue(Gate::check('agents.view'));
        $this->assertTrue(Gate::check('transactions.view'));
        $this->assertFalse(Gate::check('agents.suspend'));
        $this->assertFalse(Gate::check('transactions.reverse'));
        $this->assertFalse(Gate::check('kyc.approve'));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Audit Logging
    // ─────────────────────────────────────────────────────────────────────────

    /** @test */
    public function test_audit_log_is_written_when_admin_user_is_created(): void
    {
        $superAdmin = $this->createSuperAdmin();
        $this->actingAs($superAdmin, 'admin');

        $this->postJson('/api/v1/admin/users', [
            'name'                  => 'Finance Admin',
            'email'                 => 'finance@blocpoint.com',
            'password'              => 'Secure@Pass123',
            'password_confirmation' => 'Secure@Pass123',
            'role'                  => 'finance',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'AdminUserCreated',
        ], 'admin');
    }

    /** @test */
    public function test_audit_log_is_written_when_role_is_assigned(): void
    {
        $superAdmin = $this->createSuperAdmin();
        $target = $this->createAdminUser('support');
        $this->actingAs($superAdmin, 'admin');

        $this->postJson("/api/v1/admin/users/{$target->id}/roles", ['role' => 'finance']);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'RoleAssigned',
        ], 'admin');
    }

    /** @test */
    public function test_audit_log_records_are_immutable(): void
    {
        $log = AuditLog::create([
            'action'     => 'TestAction',
            'old_values' => null,
            'new_values' => ['key' => 'value'],
        ]);

        $this->expectException(\RuntimeException::class);
        $log->update(['action' => 'Tampered']);
    }

    /** @test */
    public function test_audit_logs_can_be_filtered_by_action(): void
    {
        $superAdmin = $this->createSuperAdmin();
        $this->actingAs($superAdmin, 'admin');

        AuditLog::create(['action' => 'AdminUserCreated', 'new_values' => ['email' => 'a@b.com']]);
        AuditLog::create(['action' => 'RoleAssigned', 'new_values' => ['role' => 'finance']]);

        $response = $this->getJson('/api/v1/admin/audit-logs?action=AdminUserCreated');

        $response->assertStatus(200);
        $response->assertJsonPath('data.0.action', 'AdminUserCreated');
    }

    // ─────────────────────────────────────────────────────────────────────────
    // System Config
    // ─────────────────────────────────────────────────────────────────────────

    /** @test */
    public function test_config_service_returns_typed_value(): void
    {
        SystemConfig::create([
            'key'   => 'test.limit',
            'value' => '500',
            'type'  => 'integer',
        ]);

        $configService = app(ConfigService::class);

        $this->assertSame(500, $configService->get('test.limit'));
        $this->assertIsInt($configService->get('test.limit'));
    }

    /** @test */
    public function test_config_set_busts_redis_cache(): void
    {
        Cache::put('system_config:test.feature', 'old_value', 3600);

        $superAdmin = $this->createSuperAdmin();
        SystemConfig::create([
            'key'   => 'test.feature',
            'value' => 'old_value',
            'type'  => 'string',
        ]);

        $configService = app(ConfigService::class);
        $configService->set('test.feature', 'new_value', $superAdmin);

        $this->assertNull(Cache::get('system_config:test.feature'));
    }

    /** @test */
    public function test_config_set_dispatches_config_updated_event(): void
    {
        Event::fake([ConfigUpdated::class]);

        $superAdmin = $this->createSuperAdmin();
        SystemConfig::create([
            'key'   => 'feature.flag',
            'value' => 'false',
            'type'  => 'boolean',
        ]);

        $configService = app(ConfigService::class);
        $configService->set('feature.flag', 'true', $superAdmin);

        Event::assertDispatched(ConfigUpdated::class);
    }

    /** @test */
    public function test_encrypted_config_value_is_redacted_in_api_response(): void
    {
        SystemConfig::create([
            'key'          => 'firs.api_key',
            'value'        => encrypt('super-secret-api-key'),
            'type'         => 'string',
            'is_encrypted' => true,
        ]);

        $superAdmin = $this->createSuperAdmin();
        $this->actingAs($superAdmin, 'admin');

        $response = $this->getJson('/api/v1/admin/config');

        $response->assertStatus(200);
        // Encrypted values must never appear in the API response
        $this->assertStringNotContainsString('super-secret-api-key', $response->getContent());
        $this->assertStringContainsString('[ENCRYPTED]', $response->getContent());
    }

    /** @test */
    public function test_non_super_admin_cannot_access_config_endpoint(): void
    {
        $finance = $this->createAdminUserWithRole('finance');
        $this->actingAs($finance, 'admin');

        $response = $this->getJson('/api/v1/admin/config');

        $response->assertStatus(403);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Dashboard
    // ─────────────────────────────────────────────────────────────────────────

    /** @test */
    public function test_dashboard_returns_expected_metric_structure(): void
    {
        $superAdmin = $this->createSuperAdmin();
        $this->actingAs($superAdmin, 'admin');

        $response = $this->getJson('/api/v1/admin/dashboard');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'agents' => ['total', 'active', 'suspended', 'pending_kyc'],
                    'kyc'    => ['pending', 'approved', 'rejected'],
                    'system' => ['status', 'cached_at'],
                ],
            ]);
    }

    /** @test */
    public function test_unauthenticated_request_cannot_access_admin_routes(): void
    {
        $response = $this->getJson('/api/v1/admin/dashboard');
        $response->assertStatus(401);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Role Permissions Sync
    // ─────────────────────────────────────────────────────────────────────────

    /** @test */
    public function test_super_admin_can_sync_permissions_on_a_role(): void
    {
        $superAdmin = $this->createSuperAdmin();
        $this->actingAs($superAdmin, 'admin');

        $role = Role::where('name', 'support')->first();

        $response = $this->postJson("/api/v1/admin/roles/{$role->id}/permissions", [
            'permissions' => ['agents.view', 'kyc.view', 'transactions.view'],
        ]);

        $response->assertStatus(200);

        $roleService = app(RoleService::class);
        $support = $this->createAdminUserWithRole('support');
        $this->actingAs($support, 'admin');

        $this->assertTrue($roleService->canDo($support, 'agents.view'));
        $this->assertTrue($roleService->canDo($support, 'kyc.view'));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Helpers
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Create a super_admin admin user.
     */
    private function createSuperAdmin(): AdminUser
    {
        $admin = AdminUser::create([
            'name'     => 'Super Admin',
            'email'    => 'super@blocpoint.com',
            'password' => Hash::make('SecurePass@123'),
            'role'     => 'super_admin',
            'status'   => 'active',
        ]);

        $superAdminRole = Role::where('name', 'super_admin')->first();
        if ($superAdminRole) {
            $admin->roles()->attach($superAdminRole->id);
        }

        return $admin;
    }

    /**
     * Create a plain admin user with a given legacy role column value.
     */
    private function createAdminUser(string $role, string $status = 'active'): AdminUser
    {
        return AdminUser::create([
            'name'     => ucfirst($role) . ' User',
            'email'    => $role . '_' . uniqid() . '@blocpoint.com',
            'password' => Hash::make('SecurePass@123'),
            'role'     => $role,
            'status'   => $status,
        ]);
    }

    /**
     * Create an admin user and attach the named role via the pivot table.
     */
    private function createAdminUserWithRole(string $roleSlug): AdminUser
    {
        $admin = $this->createAdminUser($roleSlug);
        $role = Role::where('name', $roleSlug)->first();

        if ($role) {
            $admin->roles()->attach($role->id);
        }

        return $admin;
    }
}
