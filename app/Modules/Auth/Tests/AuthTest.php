<?php

namespace App\Modules\Auth\Tests;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Agent\Models\Agent;
use App\Modules\Agent\Models\Tier;
use App\Modules\Auth\Models\Device;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AuthTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Drop and re-migrate all connections.
        // In SQLite test env, each named connection gets its own :memory: database,
        // so we must migrate tables on every connection that uses them.
        Schema::dropAllTables();  // default connection — for Sanctum token lookup
        Schema::connection('core')->dropAllTables();
        Schema::connection('admin')->dropAllTables();

        // Default connection: Sanctum's PersonalAccessToken queries the default
        // connection for token validation even though tokens are created via Agent (core).
        Artisan::call('migrate', [
            '--path'  => [
                'database/migrations',
                'vendor/laravel/sanctum/database/migrations',
            ],
            '--force' => true,
        ]);

        // Core connection: Agent, Auth (devices), financial modules
        Artisan::call('migrate', [
            '--database' => 'core',
            '--path'     => [
                'database/migrations',
                'vendor/laravel/sanctum/database/migrations',
                'app/Modules/Agent/Database/Migrations',
                'app/Modules/Auth/Database/Migrations',
            ],
            '--force' => true,
        ]);

        // Admin connection: admin_users, roles, permissions, audit_logs, etc.
        Artisan::call('migrate', [
            '--database' => 'admin',
            '--path'     => 'app/Modules/Admin/Database/Migrations',
            '--force'    => true,
        ]);
    }

    // ─────────────────────────────────────────────
    // Helpers
    // ─────────────────────────────────────────────

    /**
     * Create a minimal Tier for testing.
     */
    protected function createTier(): Tier
    {
        return Tier::on('core')->create([
            'name'            => 'Tier 1',
            'level'           => 1,
            'daily_limit'     => 50000,
            'single_txn_limit' => 20000,
            'cash_out_limit'  => 20000,
        ]);
    }

    /**
     * Create an active Agent for testing.
     */
    protected function createAgent(Tier $tier, string $phone = '08012345678'): Agent
    {
        return Agent::on('core')->create([
            'phone'    => $phone,
            'pin_hash' => Hash::make('1234'),
            'tier_id'  => $tier->id,
            'status'   => 'active',
        ]);
    }

    // ─────────────────────────────────────────────
    // Agent Registration Tests
    // ─────────────────────────────────────────────

    /** @test */
    public function test_agent_can_request_and_verify_otp(): void
    {
        $this->createTier();

        $request = $this->postJson('/api/v1/auth/request-otp', [
            'phone' => '08012345678',
            'purpose' => 'register',
        ]);
        $request->assertStatus(200)
            ->assertJsonStructure(['data' => ['sent', 'ttl_seconds', 'debug_code']]);

        $code = $request->json('data.debug_code');

        $verify = $this->postJson('/api/v1/auth/verify-otp', [
            'phone' => '08012345678',
            'code' => $code,
            'purpose' => 'register',
        ]);

        $verify->assertStatus(200)
            ->assertJsonStructure(['data' => ['verified', 'otp_token']]);
    }

    /** @test */
    public function test_agent_can_register(): void
    {
        Event::fake();
        $tier = $this->createTier();

        // OTP step (testing env returns debug_code)
        $otpResponse = $this->postJson('/api/v1/auth/request-otp', [
            'phone' => '08012345678',
            'purpose' => 'register',
        ]);
        $otpResponse->assertStatus(200);
        $otpCode = $otpResponse->json('data.debug_code');

        $response = $this->postJson('/api/v1/auth/register', [
            'phone'            => '08012345678',
            'otp_code'         => $otpCode,
            'pin'              => '1234',
            'pin_confirmation' => '1234',
            'device_id'        => 'device-fingerprint-abc123',
        ]);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'data' => ['token', 'expires_at', 'agent' => ['id', 'phone', 'status']],
            ]);

        $this->assertDatabaseHas('agents', ['phone' => '08012345678'], 'core');
        $this->assertDatabaseHas('devices', ['device_id' => 'device-fingerprint-abc123'], 'core');

        Event::assertDispatched(\App\Modules\Auth\Events\AgentRegistered::class);
        Event::assertDispatched(\App\Modules\Agent\Events\AgentCreated::class);
    }

    /** @test */
    public function test_duplicate_phone_registration_fails(): void
    {
        $tier = $this->createTier();
        $this->createAgent($tier, '08012345678');

        $otpResponse = $this->postJson('/api/v1/auth/request-otp', [
            'phone' => '08012345678',
            'purpose' => 'register',
        ]);
        $otpCode = $otpResponse->json('data.debug_code');

        $response = $this->postJson('/api/v1/auth/register', [
            'phone'            => '08012345678',
            'otp_code'         => $otpCode,
            'pin'              => '1234',
            'pin_confirmation' => '1234',
            'device_id'        => 'any-device-id-xyz',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['phone']);
    }

    /** @test */
    public function test_invalid_phone_format_fails(): void
    {
        $tier = $this->createTier();

        $response = $this->postJson('/api/v1/auth/register', [
            'phone'            => '1234567890',  // Not Nigerian format
            'otp_code'         => '123456',
            'pin'              => '1234',
            'pin_confirmation' => '1234',
            'device_id'        => 'any-device-id-xyz',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['phone']);
    }

    // ─────────────────────────────────────────────
    // Agent Login Tests
    // ─────────────────────────────────────────────

    /** @test */
    public function test_agent_can_login(): void
    {
        Event::fake();
        $tier  = $this->createTier();
        $agent = $this->createAgent($tier);

        $response = $this->postJson('/api/v1/auth/login', [
            'phone'     => '08012345678',
            'pin'       => '1234',
            'device_id' => 'test-device-001',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => ['token', 'expires_at', 'agent' => ['id', 'phone', 'status']],
            ]);

        Event::assertDispatched(\App\Modules\Auth\Events\AgentLoggedIn::class);
    }

    /** @test */
    public function test_agent_cannot_login_with_wrong_pin(): void
    {
        $tier = $this->createTier();
        $this->createAgent($tier);

        $response = $this->postJson('/api/v1/auth/login', [
            'phone'     => '08012345678',
            'pin'       => '9999',
            'device_id' => 'test-device-001',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['phone']);
    }

    /** @test */
    public function test_inactive_agent_cannot_login(): void
    {
        $tier  = $this->createTier();
        Agent::on('core')->create([
            'phone'    => '08012345678',
            'pin_hash' => Hash::make('1234'),
            'tier_id'  => $tier->id,
            'status'   => 'suspended',
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'phone'     => '08012345678',
            'pin'       => '1234',
            'device_id' => 'test-device-001',
        ]);

        $response->assertStatus(422);
    }

    // ─────────────────────────────────────────────
    // Token Lifecycle Tests
    // ─────────────────────────────────────────────

    /** @test */
    public function test_agent_can_refresh_token(): void
    {
        $tier  = $this->createTier();
        $agent = $this->createAgent($tier);

        $loginResponse = $this->postJson('/api/v1/auth/login', [
            'phone'     => '08012345678',
            'pin'       => '1234',
            'device_id' => 'test-device-001',
        ]);

        $token = $loginResponse->json('data.token');

        $refreshResponse = $this->withToken($token)
            ->postJson('/api/v1/auth/refresh');

        $refreshResponse->assertStatus(200)
            ->assertJsonStructure(['data' => ['token', 'expires_at']]);

        // Old token was deleted during refresh; only the new token remains
        $this->assertEquals(
            1,
            \App\Models\PersonalAccessToken::where('tokenable_id', $agent->id)->count(),
            'After refresh, only one token should exist'
        );
    }

    /** @test */
    public function test_agent_can_logout(): void
    {
        Event::fake();
        $tier  = $this->createTier();
        $agent = $this->createAgent($tier);

        $loginResponse = $this->postJson('/api/v1/auth/login', [
            'phone'     => '08012345678',
            'pin'       => '1234',
            'device_id' => 'test-device-001',
        ]);

        $token = $loginResponse->json('data.token');

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertStatus(204);

        // Token should be deleted from the database
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $agent->id,
            'name'         => 'device:test-device-001',
        ], 'core');

        Event::assertDispatched(\App\Modules\Auth\Events\AgentLoggedOut::class);
    }

    /** @test */
    public function test_agent_can_change_pin(): void
    {
        $tier  = $this->createTier();
        $agent = $this->createAgent($tier);

        $loginResponse = $this->postJson('/api/v1/auth/login', [
            'phone'     => $agent->phone,
            'pin'       => '1234',
            'device_id' => 'test-device-001',
        ]);

        $token = $loginResponse->json('data.token');

        $this->withToken($token)->postJson('/api/v1/auth/change-pin', [
            'old_pin' => '1234',
            'new_pin' => '4321',
            'new_pin_confirmation' => '4321',
        ])->assertStatus(204);

        $this->assertTrue(Hash::check('4321', $agent->fresh()->pin_hash));
    }

    // ─────────────────────────────────────────────
    // Quick Login (PIN-only) Tests
    // ─────────────────────────────────────────────

    /** @test */
    public function test_returning_agent_can_quick_login_with_pin_only(): void
    {
        Event::fake();
        $tier  = $this->createTier();
        $agent = $this->createAgent($tier);

        // First: do a full login to bind the device
        $this->postJson('/api/v1/auth/login', [
            'phone'     => '08012345678',
            'pin'       => '1234',
            'device_id' => 'known-device-xyz',
        ]);

        // Next time (session expired): quick login — phone not needed
        $response = $this->postJson('/api/v1/auth/quick-login', [
            'device_id' => 'known-device-xyz',
            'pin'       => '1234',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => ['token', 'expires_at', 'agent' => ['id', 'phone', 'status']],
            ]);

        Event::assertDispatched(\App\Modules\Auth\Events\AgentLoggedIn::class);
    }

    /** @test */
    public function test_quick_login_fails_for_unknown_device(): void
    {
        $response = $this->postJson('/api/v1/auth/quick-login', [
            'device_id' => 'device-never-registered',
            'pin'       => '1234',
        ]);

        // 422 tells the app to fall back to the full login flow
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['device_id']);
    }

    /** @test */
    public function test_quick_login_fails_with_wrong_pin_on_known_device(): void
    {
        $tier  = $this->createTier();
        $agent = $this->createAgent($tier);

        // Bind the device via full login first
        $this->postJson('/api/v1/auth/login', [
            'phone'     => '08012345678',
            'pin'       => '1234',
            'device_id' => 'known-device-abc',
        ]);

        $response = $this->postJson('/api/v1/auth/quick-login', [
            'device_id' => 'known-device-abc',
            'pin'       => '9999',  // Wrong PIN
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['pin']);
    }

    // ─────────────────────────────────────────────
    // Admin Authentication Tests
    // ─────────────────────────────────────────────

    /** @test */
    public function test_admin_can_login_without_2fa(): void
    {
        AdminUser::on('admin')->create([
            'name'               => 'Super Admin',
            'email'              => 'admin@blocpoint.com',
            'password'           => Hash::make('securepassword'),
            'role'               => 'super_admin',
            'two_factor_enabled' => false,
        ]);

        $response = $this->postJson('/api/v1/admin/auth/login', [
            'email'    => 'admin@blocpoint.com',
            'password' => 'securepassword',
        ]);

        $response->assertStatus(200)
            ->assertJson(['data' => ['two_factor_required' => false]])
            ->assertJsonStructure(['data' => ['admin' => ['id', 'name', 'email', 'role']]]);
    }

    /** @test */
    public function test_admin_login_prompts_2fa_when_enabled(): void
    {
        AdminUser::on('admin')->create([
            'name'               => 'KYC Reviewer',
            'email'              => 'kyc@blocpoint.com',
            'password'           => Hash::make('securepassword'),
            'role'               => 'kyc_reviewer',
            'two_factor_enabled' => true,
            'two_factor_secret'  => encrypt('JBSWY3DPEHPK3PXP'),
        ]);

        $response = $this->postJson('/api/v1/admin/auth/login', [
            'email'    => 'kyc@blocpoint.com',
            'password' => 'securepassword',
        ]);

        $response->assertStatus(200)
            ->assertJson(['data' => ['two_factor_required' => true]]);
    }

    /** @test */
    public function test_admin_login_fails_with_ip_not_on_allowlist(): void
    {
        AdminUser::on('admin')->create([
            'name'               => 'Restricted Admin',
            'email'              => 'restricted@blocpoint.com',
            'password'           => Hash::make('securepassword'),
            'role'               => 'support',
            'two_factor_enabled' => false,
            'allowed_ips'        => ['192.168.1.100'],
        ]);

        // Test requests originate from 127.0.0.1 which is not on the allowlist
        $response = $this->postJson('/api/v1/admin/auth/login', [
            'email'    => 'restricted@blocpoint.com',
            'password' => 'securepassword',
        ]);

        $response->assertStatus(401);
    }
}
