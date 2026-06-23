<?php

namespace App\Modules\Agent\Tests;

use App\Modules\Agent\Database\Seeders\TierSeeder;
use App\Modules\Agent\Events\KycApproved;
use App\Modules\Agent\Events\KycRejected;
use App\Modules\Agent\Events\KycSubmitted;
use App\Modules\Agent\Events\TierUpgraded;
use App\Modules\Agent\Models\Agent;
use App\Modules\Agent\Models\KycCase;
use App\Modules\Agent\Models\Tier;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Agent Module Feature Tests
 *
 * Covers: profile CRUD, tier view, KYC submission lifecycle,
 * event dispatching, and ownership guards.
 *
 * Multi-connection note: We manually migrate the core connection for
 * Agent module tables in setUp() since RefreshDatabase only handles
 * the default connection.
 */
class AgentTest extends TestCase
{
    use WithFaker;

    /** @var Tier */
    private Tier $tier1;
    /** @var Tier */
    private Tier $tier2;

    protected function setUp(): void
    {
        parent::setUp();

        // Migrate core connection tables (tiers, agents, agent_profiles, kyc_cases, kyc_documents)
        Artisan::call('migrate', [
            '--path'     => 'app/Modules/Agent/Database/Migrations',
            '--database' => 'core',
            '--force'    => true,
        ]);

        // Seed tiers
        Artisan::call('db:seed', [
            '--class' => TierSeeder::class,
        ]);

        $this->tier1 = Tier::where('level', 1)->first();
        $this->tier2 = Tier::where('level', 2)->first();
    }

    protected function tearDown(): void
    {
        Artisan::call('migrate:rollback', [
            '--path'     => 'app/Modules/Agent/Database/Migrations',
            '--database' => 'core',
            '--force'    => true,
        ]);

        parent::tearDown();
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Create an active agent at Tier 1.
     */
    private function createAgent(array $overrides = []): Agent
    {
        return Agent::create(array_merge([
            'phone'    => '+2348012345678',
            'pin_hash' => Hash::make('1234'),
            'tier_id'  => $this->tier1->id,
            'status'   => 'active',
        ], $overrides));
    }

    // ─── Profile Tests ────────────────────────────────────────────────────────

    #[\PHPUnit\Framework\Attributes\Test]
    public function agent_can_view_their_own_profile(): void
    {
        $agent = $this->createAgent();
        $this->actingAs($agent, 'sanctum');

        $response = $this->getJson('/api/v1/agents/me');

        $response->assertStatus(200)
            ->assertJsonStructure(['data' => ['id', 'phone', 'status', 'tier']]);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function agent_can_update_their_profile(): void
    {
        $agent = $this->createAgent();
        $this->actingAs($agent, 'sanctum');

        $response = $this->putJson('/api/v1/agents/profile', [
            'first_name'    => 'Emeka',
            'last_name'     => 'Okafor',
            'email'         => 'emeka@example.com',
            'business_name' => 'Emeka Ventures',
            'state'         => 'Lagos',
            'lga'           => 'Ikeja',
        ]);

        $response->assertStatus(200);

        $this->assertDatabaseHas('agent_profiles', [
            'agent_id'   => $agent->id,
            'first_name' => 'Emeka',
            'last_name'  => 'Okafor',
        ], 'core');
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function profile_update_rejects_invalid_email(): void
    {
        $agent = $this->createAgent();
        $this->actingAs($agent, 'sanctum');

        $response = $this->putJson('/api/v1/agents/profile', [
            'email' => 'not-an-email',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    // ─── Tier Tests ───────────────────────────────────────────────────────────

    #[\PHPUnit\Framework\Attributes\Test]
    public function agent_can_view_their_tier_limits(): void
    {
        $agent = $this->createAgent();
        $this->actingAs($agent, 'sanctum');

        $response = $this->getJson('/api/v1/agents/tier');

        $response->assertStatus(200)
            ->assertJsonStructure(['data' => ['id', 'name', 'level', 'limits']]);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function tier_seeder_creates_three_tiers_with_correct_data(): void
    {
        $this->assertEquals(1, $this->tier1->level);
        $this->assertEquals(250_000.0, $this->tier1->daily_limit);

        $tier3 = Tier::where('level', 3)->first();
        $this->assertNotNull($tier3);
        $this->assertEquals(5_000_000.0, $tier3->daily_limit);
    }

    // ─── KYC Submission Tests ─────────────────────────────────────────────────

    #[\PHPUnit\Framework\Attributes\Test]
    public function agent_can_view_available_tiers_for_upgrade(): void
    {
        $agent = $this->createAgent();
        $this->actingAs($agent, 'sanctum');

        $response = $this->getJson('/api/v1/agents/kyc/tiers');

        $response->assertStatus(200);
        $this->assertCount(3, $response->json('data'));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function agent_can_submit_kyc_case_with_documents(): void
    {
        Event::fake([KycSubmitted::class]);
        Storage::fake('local');

        $agent = $this->createAgent();
        $this->actingAs($agent, 'sanctum');

        $response = $this->postJson('/api/v1/agents/kyc', [
            'target_tier_id' => $this->tier2->id,
            'documents'      => [
                'nin' => UploadedFile::fake()->create('nin.jpg', 500, 'image/jpeg'),
            ],
        ]);

        $response->assertStatus(201)
            ->assertJsonStructure(['data' => ['id', 'status', 'target_tier']]);

        $this->assertDatabaseHas('kyc_cases', [
            'agent_id'       => $agent->id,
            'target_tier_id' => $this->tier2->id,
            'status'         => 'pending',
        ], 'core');

        Event::assertDispatched(KycSubmitted::class);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function duplicate_pending_kyc_case_returns_422(): void
    {
        Storage::fake('local');

        $agent = $this->createAgent();
        $this->actingAs($agent, 'sanctum');

        // First submission
        KycCase::create([
            'agent_id'       => $agent->id,
            'target_tier_id' => $this->tier2->id,
            'status'         => 'pending',
            'submitted_at'   => now(),
        ]);

        // Second submission for same tier
        $response = $this->postJson('/api/v1/agents/kyc', [
            'target_tier_id' => $this->tier2->id,
            'documents'      => [
                'nin' => UploadedFile::fake()->create('nin.jpg', 500, 'image/jpeg'),
            ],
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['target_tier_id']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function kyc_submission_rejects_ineligible_tier_skip(): void
    {
        $tier3 = Tier::where('level', 3)->first();

        $agent = $this->createAgent(); // Tier 1
        $this->actingAs($agent, 'sanctum');

        // Trying to skip directly to Tier 3 from Tier 1 — should not be allowed
        $response = $this->postJson('/api/v1/agents/kyc', [
            'target_tier_id' => $tier3->id,
            'documents'      => [
                'nin' => UploadedFile::fake()->create('nin.jpg', 500, 'image/jpeg'),
            ],
        ]);

        $response->assertStatus(422);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function kyc_submission_rejects_invalid_file_type(): void
    {
        $agent = $this->createAgent();
        $this->actingAs($agent, 'sanctum');

        $response = $this->postJson('/api/v1/agents/kyc', [
            'target_tier_id' => $this->tier2->id,
            'documents'      => [
                'nin' => UploadedFile::fake()->create('virus.exe', 100, 'application/octet-stream'),
            ],
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['documents.nin']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function agent_can_list_their_kyc_cases(): void
    {
        $agent = $this->createAgent();
        KycCase::create([
            'agent_id'       => $agent->id,
            'target_tier_id' => $this->tier2->id,
            'status'         => 'pending',
            'submitted_at'   => now(),
        ]);

        $this->actingAs($agent, 'sanctum');

        $response = $this->getJson('/api/v1/agents/kyc');

        $response->assertStatus(200);
        $this->assertCount(1, $response->json('data'));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function agent_can_view_their_kyc_case_status(): void
    {
        $agent = $this->createAgent();
        $case  = KycCase::create([
            'agent_id'       => $agent->id,
            'target_tier_id' => $this->tier2->id,
            'status'         => 'pending',
            'submitted_at'   => now(),
        ]);

        $this->actingAs($agent, 'sanctum');

        $response = $this->getJson("/api/v1/agents/kyc/{$case->id}");

        $response->assertStatus(200)
            ->assertJsonPath('data.id', $case->id)
            ->assertJsonPath('data.status', 'pending');
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function agent_cannot_view_another_agents_kyc_case(): void
    {
        $agent1 = $this->createAgent(['phone' => '+2348000000001']);
        $agent2 = $this->createAgent(['phone' => '+2348000000002']);

        $case = KycCase::create([
            'agent_id'       => $agent1->id,
            'target_tier_id' => $this->tier2->id,
            'status'         => 'pending',
            'submitted_at'   => now(),
        ]);

        // Agent 2 tries to view Agent 1's KYC case
        $this->actingAs($agent2, 'sanctum');

        $response = $this->getJson("/api/v1/agents/kyc/{$case->id}");

        $response->assertStatus(403);
    }

    // ─── KYC Approval/Rejection Event Tests ───────────────────────────────────

    #[\PHPUnit\Framework\Attributes\Test]
    public function kyc_approval_fires_kyc_approved_and_tier_upgraded_events(): void
    {
        Event::fake([KycApproved::class, TierUpgraded::class]);

        $agent   = $this->createAgent();
        $case    = KycCase::create([
            'agent_id'       => $agent->id,
            'target_tier_id' => $this->tier2->id,
            'status'         => 'pending',
            'submitted_at'   => now(),
        ]);

        $kycService = app(\App\Modules\Agent\Services\KycService::class);
        $kycService->approve($case->load(['agent', 'targetTier']), 'admin-uuid');

        Event::assertDispatched(KycApproved::class);
        Event::assertDispatched(TierUpgraded::class, function (TierUpgraded $event) {
            return $event->newTier->level === 2;
        });
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function kyc_rejection_fires_kyc_rejected_event(): void
    {
        Event::fake([KycRejected::class]);

        $agent = $this->createAgent();
        $case  = KycCase::create([
            'agent_id'       => $agent->id,
            'target_tier_id' => $this->tier2->id,
            'status'         => 'pending',
            'submitted_at'   => now(),
        ]);

        $kycService = app(\App\Modules\Agent\Services\KycService::class);
        $kycService->reject($case->load(['agent', 'targetTier']), 'admin-uuid', 'ID document unclear');

        Event::assertDispatched(KycRejected::class, function (KycRejected $event) {
            return $event->reason === 'ID document unclear';
        });
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function unauthenticated_request_returns_401(): void
    {
        $response = $this->getJson('/api/v1/agents/me');

        $response->assertStatus(401);
    }
}
