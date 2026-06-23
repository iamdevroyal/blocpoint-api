<?php

namespace App\Modules\Compliance\Tests;

use App\Modules\Agent\Database\Seeders\TierSeeder;
use App\Modules\Agent\Models\Agent;
use App\Modules\Agent\Models\Tier;
use App\Modules\Compliance\Events\IncomeRecorded;
use App\Modules\Compliance\Events\TaxCalculated;
use App\Modules\Compliance\Events\TaxSubmittedToFIRS;
use App\Modules\Compliance\Listeners\RecordCommissionIncomeListener;
use App\Modules\Compliance\Listeners\RecordGiftCardMarginListener;
use App\Modules\Compliance\Models\FIRSSubmission;
use App\Modules\Compliance\Models\TaxRecord;
use App\Modules\Compliance\Models\TaxSummary;
use App\Modules\Compliance\Services\TaxReportService;
use App\Modules\Compliance\Services\TaxTrackingService;
use App\Modules\GiftCard\Models\GiftCard;
use App\Modules\GiftCard\Models\GiftCardOrder;
use App\Modules\GiftCard\Events\GiftCardOrdered;
use App\Modules\Transaction\Events\TransactionCompleted;
use App\Modules\Transaction\Models\Transaction;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * ComplianceTest — Feature tests for the Tax/Compliance module.
 *
 * Covers: dashboard metrics, income tracking, summary aggregation,
 * FIRS remittance workflow, settings management, and authorization.
 *
 * Multi-connection note: Both Agent and Compliance tables live on the
 * 'core' connection. We migrate both manually in setUp/tearDown.
 */
class ComplianceTest extends TestCase
{
    use WithFaker;

    /** @var Tier */
    private Tier $tier;

    /** @var Agent */
    private Agent $agent;

    protected function setUp(): void
    {
        parent::setUp();

        // Migrate Agent module tables (agents, tiers, etc.)
        Artisan::call('migrate', [
            '--path'     => 'app/Modules/Agent/Database/Migrations',
            '--database' => 'core',
            '--force'    => true,
        ]);

        // Migrate Compliance module tables
        Artisan::call('migrate', [
            '--path'     => 'app/Modules/Compliance/Database/Migrations',
            '--database' => 'core',
            '--force'    => true,
        ]);

        // Migrate Transaction module tables (required for commission listener wiring)
        Artisan::call('migrate', [
            '--path'     => 'app/Modules/Transaction/Database/Migrations',
            '--database' => 'core',
            '--force'    => true,
        ]);

        // Migrate GiftCard module tables (required for gift card margin listener wiring)
        Artisan::call('migrate', [
            '--path'     => 'app/Modules/GiftCard/Database/Migrations',
            '--database' => 'core',
            '--force'    => true,
        ]);

        // Seed tiers
        Artisan::call('db:seed', ['--class' => TierSeeder::class]);

        $this->tier  = Tier::where('level', 1)->first();
        $this->agent = Agent::create([
            'phone'    => '+2348099999999',
            'pin_hash' => Hash::make('1234'),
            'tier_id'  => $this->tier->id,
            'status'   => 'active',
        ]);
    }

    protected function tearDown(): void
    {
        Artisan::call('migrate:rollback', [
            '--path'     => 'app/Modules/GiftCard/Database/Migrations',
            '--database' => 'core',
            '--force'    => true,
        ]);

        Artisan::call('migrate:rollback', [
            '--path'     => 'app/Modules/Transaction/Database/Migrations',
            '--database' => 'core',
            '--force'    => true,
        ]);

        Artisan::call('migrate:rollback', [
            '--path'     => 'app/Modules/Compliance/Database/Migrations',
            '--database' => 'core',
            '--force'    => true,
        ]);

        Artisan::call('migrate:rollback', [
            '--path'     => 'app/Modules/Agent/Database/Migrations',
            '--database' => 'core',
            '--force'    => true,
        ]);

        parent::tearDown();
    }

    // ─── Dashboard ─────────────────────────────────────────────────────────────

    #[Test]
    public function dashboard_returns_correct_structure(): void
    {
        $this->actingAs($this->agent, 'sanctum');

        $this->getJson('/api/v1/tax/dashboard')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'current_month_tax',
                    'current_month_income',
                    'ytd_tax',
                    'ytd_income',
                    'next_filing_date',
                    'compliance_status',
                ],
            ]);
    }

    #[Test]
    public function dashboard_shows_zero_tax_for_new_agent(): void
    {
        $this->actingAs($this->agent, 'sanctum');

        $this->getJson('/api/v1/tax/dashboard')
            ->assertOk()
            ->assertJsonPath('data.current_month_tax', 0)
            ->assertJsonPath('data.compliance_status', 'compliant');
    }

    // ─── Tax Records ──────────────────────────────────────────────────────────

    #[Test]
    public function agent_can_view_their_tax_records(): void
    {
        $this->actingAs($this->agent, 'sanctum');

        // Manually create TaxRecords
        TaxRecord::create([
            'agent_id'       => $this->agent->id,
            'transaction_id' => $this->faker->uuid(),
            'income_type'    => 'commission',
            'income_amount'  => 5_000.00,
            'tax_rate'       => 5.00,
            'tax_amount'     => 250.00,
            'period_month'   => now()->month,
            'period_year'    => now()->year,
        ]);

        $this->getJson('/api/v1/tax/records')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    #[Test]
    public function record_income_creates_tax_record_with_correct_calculation(): void
    {
        /** @var TaxTrackingService $service */
        $service = app(TaxTrackingService::class);

        $service->recordIncome(
            agentId:       $this->agent->id,
            transactionId: $this->faker->uuid(),
            incomeType:    'commission',
            amount:        10_000.00
        );

        $this->assertDatabaseHas('tax_records', [
            'agent_id'      => $this->agent->id,
            'income_type'   => 'commission',
            'income_amount' => '10000.0000',
            'tax_rate'      => '5.00',
            'tax_amount'    => '500.0000',
        ], 'core');
    }

    #[Test]
    public function record_income_dispatches_income_recorded_and_tax_calculated_events(): void
    {
        Event::fake([IncomeRecorded::class, TaxCalculated::class]);

        /** @var TaxTrackingService $service */
        $service = app(TaxTrackingService::class);
        $service->recordIncome($this->agent->id, $this->faker->uuid(), 'commission', 5_000.00);

        Event::assertDispatched(IncomeRecorded::class);
        Event::assertDispatched(TaxCalculated::class);
    }

    #[Test]
    public function transaction_completed_records_commission_income_when_fee_is_present(): void
    {
        $txn = Transaction::create([
            'agent_id'     => $this->agent->id,
            'wallet_id'    => $this->faker->uuid(),
            'reference'    => 'TXN-' . $this->faker->uuid(),
            'type'         => Transaction::TYPE_TRANSFER,
            'direction'    => Transaction::DIRECTION_DEBIT,
            'amount'       => 10_000.00,
            'fee'          => 100.00,
            'total_amount' => 10_100.00,
            'currency'     => 'NGN',
            'status'       => Transaction::STATUS_COMPLETED,
            'metadata'     => [],
        ]);

        // Invoke the listener directly to assert behavior.
        /** @var RecordCommissionIncomeListener $listener */
        $listener = app(RecordCommissionIncomeListener::class);
        $listener->handle(new TransactionCompleted($txn));

        $this->assertDatabaseHas('tax_records', [
            'agent_id'      => $this->agent->id,
            'transaction_id' => $txn->id,
            'income_type'   => 'commission',
            'income_amount' => '100.0000',
        ], 'core');
    }

    #[Test]
    public function gift_card_order_records_margin_income_from_rate_multiplier(): void
    {
        $giftCard = GiftCard::create([
            'name'            => 'Test Card',
            'category'        => 'Test',
            'fixed_amount'    => 1000.00,
            'rate_multiplier' => 1.0500, // 5% margin
            'is_active'       => true,
        ]);

        $txn = Transaction::create([
            'agent_id'     => $this->agent->id,
            'wallet_id'    => $this->faker->uuid(),
            'reference'    => 'GC-' . $this->faker->uuid(),
            'type'         => 'gift_card',
            'direction'    => Transaction::DIRECTION_DEBIT,
            'amount'       => 1050.00,
            'fee'          => 0.00,
            'total_amount' => 1050.00,
            'currency'     => 'NGN',
            'status'       => Transaction::STATUS_COMPLETED,
            'metadata'     => ['gift_card_id' => $giftCard->id],
        ]);

        $order = GiftCardOrder::create([
            'transaction_id' => $txn->id,
            'agent_id'       => $this->agent->id,
            'gift_card_id'   => $giftCard->id,
            'amount'         => 1050.00,
            'quantity'       => 1,
            'status'         => 'completed',
        ]);

        /** @var RecordGiftCardMarginListener $listener */
        $listener = app(RecordGiftCardMarginListener::class);
        $listener->handle(new GiftCardOrdered($order, []));

        // margin = 1050 - (1050 / 1.05) = 50
        $this->assertDatabaseHas('tax_records', [
            'agent_id'       => $this->agent->id,
            'transaction_id' => $txn->id,
            'income_type'    => 'gift_card_margin',
            'income_amount'  => '50.0000',
        ], 'core');
    }

    // ─── Tax Summary ──────────────────────────────────────────────────────────

    #[Test]
    public function generate_summary_aggregates_records_correctly(): void
    {
        // Create 3 tax records for the same period
        for ($i = 0; $i < 3; $i++) {
            TaxRecord::create([
                'agent_id'       => $this->agent->id,
                'transaction_id' => $this->faker->uuid(),
                'income_type'    => 'commission',
                'income_amount'  => 10_000.00,
                'tax_rate'       => 5.00,
                'tax_amount'     => 500.00,
                'period_month'   => 1,
                'period_year'    => 2026,
            ]);
        }

        /** @var TaxReportService $service */
        $service = app(TaxReportService::class);
        $summary = $service->generateSummary($this->agent->id, 'monthly', 2026, 1);

        $this->assertEquals(30_000.0, (float) $summary->total_income);
        $this->assertEquals(1_500.0, (float) $summary->total_tax);
        $this->assertEquals('pending', $summary->payment_status);
    }

    #[Test]
    public function agent_can_view_period_summary(): void
    {
        $this->actingAs($this->agent, 'sanctum');

        $this->getJson('/api/v1/tax/summary/' . now()->format('Y-m'))
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['id', 'period_type', 'total_income', 'total_tax', 'payment_status'],
            ]);
    }

    // ─── FIRS Remittance ──────────────────────────────────────────────────────

    #[Test]
    public function tax_remittance_creates_firs_submission_record(): void
    {
        $this->actingAs($this->agent, 'sanctum');

        $summary = TaxSummary::create([
            'agent_id'       => $this->agent->id,
            'period_type'    => 'monthly',
            'period_month'   => now()->month,
            'period_year'    => now()->year,
            'total_income'   => 10_000.00,
            'total_tax'      => 500.00,
            'payment_status' => 'pending',
        ]);

        $this->postJson('/api/v1/tax/remit', [
            'tax_summary_id' => $summary->id,
            'tin'            => 'TIN1234567890',
        ])->assertCreated()
          ->assertJsonStructure(['data' => ['id', 'status', 'firs_reference']]);

        $this->assertDatabaseHas('firs_submissions', [
            'agent_id'       => $this->agent->id,
            'tax_summary_id' => $summary->id,
        ], 'core');
    }

    #[Test]
    public function tax_remittance_dispatches_tax_submitted_to_firs_event(): void
    {
        Event::fake([TaxSubmittedToFIRS::class]);

        // Create summary directly
        $summary = TaxSummary::create([
            'agent_id'       => $this->agent->id,
            'period_type'    => 'monthly',
            'period_month'   => now()->month,
            'period_year'    => now()->year,
            'total_income'   => 10_000.00,
            'total_tax'      => 500.00,
            'payment_status' => 'pending',
        ]);

        // Call service directly to avoid HTTP layer and Event::fake interaction issues
        /** @var \App\Modules\Compliance\Services\FIRSIntegrationService $firsService */
        $firsService = app(\App\Modules\Compliance\Services\FIRSIntegrationService::class);
        $firsService->submitRemittance($summary, 'TIN1234567890');

        Event::assertDispatched(TaxSubmittedToFIRS::class);
    }

    // ─── Submissions ──────────────────────────────────────────────────────────

    #[Test]
    public function agent_can_view_firs_submissions(): void
    {
        $this->actingAs($this->agent, 'sanctum');

        $summary = TaxSummary::create([
            'agent_id'       => $this->agent->id,
            'period_type'    => 'monthly',
            'period_month'   => now()->month,
            'period_year'    => now()->year,
            'total_income'   => 5_000.00,
            'total_tax'      => 250.00,
            'payment_status' => 'pending',
        ]);

        FIRSSubmission::create([
            'agent_id'       => $this->agent->id,
            'tax_summary_id' => $summary->id,
            'tin'            => 'TIN0000000001',
            'period_month'   => now()->month,
            'period_year'    => now()->year,
            'income_amount'  => 5_000.00,
            'tax_amount'     => 250.00,
            'firs_reference' => 'FIRS-TEST-001',
            'status'         => 'submitted',
            'submitted_at'   => now(),
        ]);

        $this->getJson('/api/v1/tax/submissions')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    // ─── Settings ─────────────────────────────────────────────────────────────

    #[Test]
    public function agent_can_update_tax_settings(): void
    {
        $this->actingAs($this->agent, 'sanctum');

        $this->putJson('/api/v1/tax/settings', [
            'tin'              => 'TIN1234567890',
            'filing_frequency' => 'quarterly',
            'auto_remittance'  => true,
        ])->assertOk()
          ->assertJsonPath('data.filing_frequency', 'quarterly');

        $this->assertDatabaseHas('tax_configurations', [
            'agent_id'         => $this->agent->id,
            'filing_frequency' => 'quarterly',
            'auto_remittance'  => true,
        ], 'core');
    }

    #[Test]
    public function settings_update_rejects_invalid_filing_frequency(): void
    {
        $this->actingAs($this->agent, 'sanctum');

        $this->putJson('/api/v1/tax/settings', [
            'filing_frequency' => 'weekly',
        ])->assertUnprocessable()
          ->assertJsonValidationErrors(['filing_frequency']);
    }

    // ─── Authorization ────────────────────────────────────────────────────────

    #[Test]
    public function unauthenticated_request_returns_401(): void
    {
        $this->getJson('/api/v1/tax/dashboard')
            ->assertUnauthorized();
    }
}
