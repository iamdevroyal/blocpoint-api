<?php

namespace App\Modules\Risk\Tests;

use App\Modules\Agent\Models\Agent;
use App\Modules\Agent\Models\Tier;
use App\Modules\Risk\Events\AmlAlertCreated;
use App\Modules\Risk\Events\FraudCaseOpened;
use App\Modules\Risk\Events\HighRiskTransactionDetected;
use App\Modules\Risk\Models\AmlAlert;
use App\Modules\Risk\Models\FraudCase;
use App\Modules\Risk\Models\RiskRule;
use App\Modules\Risk\Services\RiskService;
use App\Modules\Risk\Services\AmlService;
use App\Modules\Risk\Services\FraudService;
use App\Modules\Transaction\Events\TransactionCreated;
use App\Modules\Transaction\Models\Transaction;
use App\Modules\Wallet\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;
use Illuminate\Support\Str;

class RiskTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        
        // Use test DB connections
        config(['database.default' => 'sqlite']);
        config(['database.connections.core.database' => ':memory:']);

        \Illuminate\Support\Facades\Schema::connection('core')->dropAllTables();
        
        // Migrate core connection tables for dependencies
        \Illuminate\Support\Facades\Artisan::call('migrate', [
            '--database' => 'core',
            '--path'     => [
                'database/migrations',
                'app/Modules/Agent/Database/Migrations',
                'app/Modules/Wallet/Database/Migrations',
                'app/Modules/Transaction/Database/Migrations',
                'app/Modules/Risk/Database/Migrations',
            ],
            '--force'    => true,
        ]);
    }

    public function test_risk_service_scores_transactions_based_on_rules()
    {
        // 1. Arrange: Create rule
        RiskRule::create([
            'name' => 'High Amount Rule',
            'criteria' => ['max_amount' => 50000],
            'weight' => 50,
        ]);

        RiskRule::create([
            'name' => 'Suspicious IP',
            'criteria' => ['suspicious_ip' => ['192.168.1.100']],
            'weight' => 30,
        ]);

        // Mock Agent
        $agent = new Agent(['id' => Str::uuid()]);
        
        $riskService = app(RiskService::class);

        // 2. Act
        $scoreSafe = $riskService->scoreTransaction($agent, 10000, ['ip_address' => '127.0.0.1']);
        $scoreAmountRsk = $riskService->scoreTransaction($agent, 60000, ['ip_address' => '127.0.0.1']);
        $scoreIpRsk = $riskService->scoreTransaction($agent, 10000, ['ip_address' => '192.168.1.100']);
        $scoreBothRsk = $riskService->scoreTransaction($agent, 60000, ['ip_address' => '192.168.1.100']);

        // 3. Assert
        $this->assertEquals(0, $scoreSafe);
        $this->assertEquals(50, $scoreAmountRsk);
        $this->assertEquals(30, $scoreIpRsk);
        $this->assertEquals(80, $scoreBothRsk);
    }

    public function test_gift_card_velocity_rule_uses_transaction_history()
    {
        // Arrange: create a velocity rule scoped to gift_card transactions
        RiskRule::create([
            'name'     => 'GiftCard Velocity',
            'criteria' => [
                'type'                      => 'gift_card',
                'velocity_window_minutes'   => 60,
                'velocity_max_total_amount' => 100000.00,
            ],
            'weight'   => 40,
        ]);

        $tier = Tier::create([
            'id'               => Str::uuid(),
            'name'             => 'Tier 1',
            'level'            => 1,
            'daily_limit'      => 1000000,
            'single_txn_limit' => 1000000,
            'cash_out_limit'   => 1000000,
        ]);

        $agent = Agent::create([
            'id'       => Str::uuid(),
            'tier_id'  => $tier->id,
            'phone'    => '0700' . Str::random(7),
            'bvn'      => Str::random(11),
            'email'    => Str::random(6) . '@test.com',
            'pin_hash' => bcrypt('1234'),
            'status'   => 'active',
        ]);

        // Seed two recent gift_card transactions in the lookback window
        Transaction::create([
            'id'            => Str::uuid(),
            'agent_id'      => $agent->id,
            'wallet_id'     => Str::uuid(),
            'type'          => 'gift_card',
            'direction'     => 'debit',
            'amount'        => 40000,
            'total_amount'  => 40000,
            'status'        => 'completed',
            'reference'     => Str::random(10),
        ]);

        Transaction::create([
            'id'            => Str::uuid(),
            'agent_id'      => $agent->id,
            'wallet_id'     => Str::uuid(),
            'type'          => 'gift_card',
            'direction'     => 'debit',
            'amount'        => 30000,
            'total_amount'  => 30000,
            'status'        => 'completed',
            'reference'     => Str::random(10),
        ]);

        $riskService = app(RiskService::class);

        // Act: next small purchase should still be under thresholds
        $scoreOk = $riskService->scoreTransaction($agent, 10000, ['type' => 'gift_card']);

        // Act: next large purchase should exceed either count or total limit
        $scoreBlocked = $riskService->scoreTransaction($agent, 50000, ['type' => 'gift_card']);

        // Assert
        $this->assertEquals(0, $scoreOk);
        $this->assertEquals(40, $scoreBlocked);
    }

    public function test_transaction_initiated_triggers_risk_eval_and_events()
    {
        Event::fake([HighRiskTransactionDetected::class]);

        RiskRule::create([
            'name' => 'High Risk Trigger',
            'criteria' => ['max_amount' => 1000],
            'weight' => 70, // Over 60 threshold
        ]);

        $tier = Tier::create(['id' => Str::uuid(), 'name' => 'Tier 1', 'level' => 1, 'daily_limit' => 50000.00, 'single_txn_limit' => 50000.00, 'cash_out_limit' => 50000.00]);
        $agent = Agent::create([
            'id' => Str::uuid(), 
            'tier_id' => $tier->id,
            'bvn' => '12345678901', 
            'email' => 't@t.com', 
            'phone' => '12345', 
            'pin_hash' => 'dummyhash',
            'status' => 'active'
        ]);
        $wallet = Wallet::create(['id' => Str::uuid(), 'agent_id' => $agent->id]);

        $transaction = Transaction::create([
            'id' => Str::uuid(),
            'agent_id' => $agent->id,
            'wallet_id' => $wallet->id,
            'type' => 'transfer',
            'amount' => 5000,
            'total_amount' => 5000,
            'status' => 'pending',
            'direction' => 'debit',
            'reference' => Str::random(10)
        ]);

        // Act
        TransactionCreated::dispatch($transaction);

        // Assert - Score > 60 triggers high risk event
        Event::assertDispatched(HighRiskTransactionDetected::class, function ($e) use ($transaction) {
            return $e->transactionId === $transaction->id && $e->score === 70;
        });
    }

    public function test_aml_service_creates_and_resolves_alerts()
    {
        Event::fake([AmlAlertCreated::class]);

        $tier = Tier::create(['id' => Str::uuid(), 'name' => 'Tier 1', 'level' => 1, 'daily_limit' => 50000.00, 'single_txn_limit' => 50000.00, 'cash_out_limit' => 50000.00]);
        $agent = Agent::create([
            'id' => Str::uuid(), 
            'tier_id' => $tier->id,
            'bvn' => '12345678901', 
            'email' => 't1@t.com', 
            'phone' => '123451', 
            'pin_hash' => 'dummyhash',
            'status' => 'active'
        ]);
        
        $amlService = app(AmlService::class);
        
        // Create
        $alert = $amlService->createAlert($agent, 'Velocity Cap Exceeded', 'high');
        
        $this->assertDatabaseHas('aml_alerts', [
            'id' => $alert->id,
            'alert_type' => 'Velocity Cap Exceeded',
            'status' => 'open'
        ], 'core');

        Event::assertDispatched(AmlAlertCreated::class);

        // Resolve
        $resolved = $amlService->resolveAlert($alert, 'All good, checked KYC', Str::uuid()->toString());

        $this->assertEquals('resolved', $resolved->status);
        $this->assertEquals('All good, checked KYC', $resolved->resolution_notes);
    }

    public function test_fraud_service_escalates_and_suspends_agent()
    {
        Event::fake([FraudCaseOpened::class]);

        $tier = Tier::create(['id' => Str::uuid(), 'name' => 'Tier 1', 'level' => 1, 'daily_limit' => 50000.00, 'single_txn_limit' => 50000.00, 'cash_out_limit' => 50000.00]);
        $agent = Agent::create([
            'id' => Str::uuid(), 
            'tier_id' => $tier->id,
            'bvn' => '12345678901', 
            'email' => 't2@t.com', 
            'phone' => '123452', 
            'pin_hash' => 'dummyhash',
            'status' => 'active' // Starts active
        ]);

        $alert = AmlAlert::create([
            'id' => Str::uuid(),
            'agent_id' => $agent->id,
            'alert_type' => 'Suspicious Transfer',
            'severity' => 'critical',
            'status' => 'open'
        ]);

        $fraudService = app(FraudService::class);

        // Escalate
        $case = $fraudService->escalateAlertToFraud($alert, 'Account Takeover');

        $this->assertDatabaseHas('fraud_cases', [
            'id' => $case->id,
            'fraud_type' => 'Account Takeover',
            'status' => 'open'
        ], 'core');
        
        // Original alert should be escalated
        $this->assertEquals('escalated', $alert->fresh()->status);

        Event::assertDispatched(FraudCaseOpened::class);

        // Confirm status and test Agent suspension side-effect
        $fraudService->updateCaseStatus($case, 'confirmed');

        $this->assertEquals('confirmed', $case->fresh()->status);
        $this->assertEquals('suspended', $agent->fresh()->status);
    }
}
