<?php

namespace App\Modules\Transaction\Tests;

use App\Modules\Agent\Models\Agent;
use App\Modules\Agent\Models\Tier;
use App\Modules\Ledger\Models\Account;
use App\Modules\Transaction\Events\TransactionCompleted;
use App\Modules\Transaction\Events\TransactionCreated;
use App\Modules\Transaction\Events\TransactionFailed;
use App\Modules\Transaction\Models\Transaction;
use App\Modules\Transaction\Services\TransactionService;
use App\Modules\Wallet\Models\Wallet;
use App\Modules\Wallet\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Feature tests for the Transaction module.
 * Verifies the full orchestration lifecycle: create → hold → process → finalize.
 */
class TransactionTest extends TestCase
{
    use RefreshDatabase;

    private TransactionService $transactionService;
    private WalletService $walletService;
    private Agent $agent;
    private Wallet $wallet;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::connection('core')->dropAllTables();

        Artisan::call('migrate', [
            '--database' => 'core',
            '--path'     => [
                'database/migrations',
                'app/Modules/Agent/Database/Migrations',
                'app/Modules/Agent/Database/Migrations',
                'app/Modules/Wallet/Database/Migrations',
                'app/Modules/Ledger/Database/Migrations',
                'app/Modules/Transaction/Database/Migrations',
                'app/Modules/Risk/Database/Migrations',
            ],
            '--force' => true,
        ]);

        // Seed accounts
        $this->seedAccounts();

        $tier = Tier::create([
            'name'             => 'Tier 1',
            'level'            => 1,
            'daily_limit'      => 500000,
            'single_txn_limit' => 100000,
            'cash_out_limit'   => 100000,
        ]);

        $this->agent = Agent::create([
            'phone'    => '08012345678',
            'pin_hash' => Hash::make('1234'),
            'tier_id'  => $tier->id,
            'status'   => 'active',
        ]);

        $this->walletService = app(WalletService::class);
        $this->wallet = $this->walletService->getOrCreateWallet($this->agent->id);

        // Fund the wallet
        $this->walletService->credit($this->wallet->id, 50000.00, 'seed');

        $this->transactionService = app(TransactionService::class);
    }

    /**
     * Seed the minimum chart of accounts needed for tests.
     */
    private function seedAccounts(): void
    {
        $codes = [
            ['account_code' => Account::CODE_AGENT_WALLET,       'name' => 'Agent Wallets',        'type' => 'asset'],
            ['account_code' => Account::CODE_SYSTEM_LIABILITIES, 'name' => 'System Liabilities',   'type' => 'liability'],
            ['account_code' => Account::CODE_REVENUE,            'name' => 'Revenue',               'type' => 'revenue'],
            ['account_code' => Account::CODE_FEE_INCOME,         'name' => 'Fee Income',            'type' => 'revenue'],
            ['account_code' => Account::CODE_COMMISSION_EXPENSE, 'name' => 'Commission Expense',    'type' => 'expense'],
            ['account_code' => Account::CODE_TRANSFER_IN,        'name' => 'Transfer In Clearing', 'type' => 'asset'],
            ['account_code' => Account::CODE_TRANSFER_OUT,       'name' => 'Transfer Out Clearing','type' => 'liability'],
            ['account_code' => Account::CODE_STABLECOIN_WALLET,  'name' => 'Stablecoin Custody',   'type' => 'asset'],
        ];

        foreach ($codes as $code) {
            Account::on('core')->create($code + ['parent_code' => null, 'is_active' => true]);
        }
    }

    /** @test */
    public function it_orchestrates_a_debit_transaction(): void
    {
        Event::fake([TransactionCreated::class, TransactionCompleted::class]);

        $transaction = $this->transactionService->orchestrate(
            agentId:   $this->agent->id,
            walletId:  $this->wallet->id,
            type:      Transaction::TYPE_TRANSFER,
            direction: Transaction::DIRECTION_DEBIT,
            amount:    5000.00,
            fee:       50.00,
        );

        $this->assertEquals(Transaction::STATUS_COMPLETED, $transaction->status);
        $this->assertEquals(5000.00, (float) $transaction->amount);
        $this->assertEquals(50.00,   (float) $transaction->fee);
        $this->assertEquals(5050.00, (float) $transaction->total_amount);

        // Wallet should be debited
        $this->wallet->refresh();
        $this->assertEquals(44950.00, (float) $this->wallet->available_balance);

        // Ledger entries should exist
        $this->assertDatabaseHas('ledger_entries', [
            'correlation_id' => $transaction->reference,
            'entry_type'     => 'transfer',
        ], 'core');

        // State audit trail should have entries
        $this->assertDatabaseHas('transaction_states', [
            'transaction_id' => $transaction->id,
            'to_status'      => 'completed',
        ], 'core');

        Event::assertDispatched(TransactionCreated::class);
        Event::assertDispatched(TransactionCompleted::class);
    }

    /** @test */
    public function it_orchestrates_a_credit_transaction(): void
    {
        Event::fake([TransactionCreated::class, TransactionCompleted::class]);

        $transaction = $this->transactionService->orchestrate(
            agentId:   $this->agent->id,
            walletId:  $this->wallet->id,
            type:      Transaction::TYPE_CASH_IN,
            direction: Transaction::DIRECTION_CREDIT,
            amount:    10000.00,
            fee:       0,
        );

        $this->assertEquals(Transaction::STATUS_COMPLETED, $transaction->status);

        $this->wallet->refresh();
        $this->assertEquals(60000.00, (float) $this->wallet->available_balance);

        Event::assertDispatched(TransactionCompleted::class);
    }

    /** @test */
    public function it_fails_debit_on_insufficient_balance(): void
    {
        Event::fake();

        $this->expectException(\Exception::class);

        $this->transactionService->orchestrate(
            agentId:   $this->agent->id,
            walletId:  $this->wallet->id,
            type:      Transaction::TYPE_TRANSFER,
            direction: Transaction::DIRECTION_DEBIT,
            amount:    100000.00,
            fee:       100.00,
        );
    }

    /** @test */
    public function it_reverses_wallet_debit_on_processor_failure(): void
    {
        Event::fake([TransactionFailed::class, TransactionCreated::class]);

        try {
            $this->transactionService->orchestrate(
                agentId:   $this->agent->id,
                walletId:  $this->wallet->id,
                type:      Transaction::TYPE_TRANSFER,
                direction: Transaction::DIRECTION_DEBIT,
                amount:    5000.00,
                fee:       0,
                processor: function () {
                    throw new \RuntimeException('NIP gateway timeout');
                },
            );
        } catch (\RuntimeException) {
            // expected
        }

        // Wallet should be restored — debit then reversal credit
        $this->wallet->refresh();
        $this->assertEquals(50000.00, (float) $this->wallet->available_balance);

        Event::assertDispatched(TransactionFailed::class);
    }

    /** @test */
    public function it_records_external_reference_from_processor(): void
    {
        Event::fake();

        $transaction = $this->transactionService->orchestrate(
            agentId:   $this->agent->id,
            walletId:  $this->wallet->id,
            type:      Transaction::TYPE_TRANSFER,
            direction: Transaction::DIRECTION_DEBIT,
            amount:    2000.00,
            fee:       0,
            processor: function () {
                return ['reference' => 'NIP-EXT-123456'];
            },
        );

        $this->assertEquals('NIP-EXT-123456', $transaction->external_reference);
    }

    /** @test */
    public function it_records_state_audit_trail(): void
    {
        Event::fake();

        $transaction = $this->transactionService->orchestrate(
            agentId:   $this->agent->id,
            walletId:  $this->wallet->id,
            type:      Transaction::TYPE_TRANSFER,
            direction: Transaction::DIRECTION_DEBIT,
            amount:    1000.00,
            fee:       10.00,
        );

        $states = $transaction->states;

        $this->assertGreaterThanOrEqual(2, $states->count());
        $this->assertEquals('pending',   $states->first()->to_status);
        $this->assertEquals('completed', $states->last()->to_status);
    }

    /** @test */
    public function it_returns_agent_transaction_history(): void
    {
        Event::fake();

        // Create 3 transactions
        for ($i = 0; $i < 3; $i++) {
            $this->transactionService->orchestrate(
                $this->agent->id,
                $this->wallet->id,
                Transaction::TYPE_TRANSFER,
                Transaction::DIRECTION_DEBIT,
                500.00,
                0,
            );
        }

        $history = $this->transactionService->getAgentHistory($this->agent->id);

        $this->assertEquals(3, $history->total());
    }

    /** @test */
    public function it_blocks_transaction_if_risk_score_is_too_high(): void
    {
        // Add a risk rule that will trigger a score > 80
        \App\Modules\Risk\Models\RiskRule::create([
            'name'     => 'Auto Block Rule',
            'criteria' => ['max_amount' => 10000],
            'weight'   => 100, // Instant block (>= 80)
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Transaction blocked due to high risk score.');

        $this->transactionService->orchestrate(
            agentId:   $this->agent->id,
            walletId:  $this->wallet->id,
            type:      Transaction::TYPE_TRANSFER,
            direction: Transaction::DIRECTION_DEBIT,
            amount:    20000.00, // > 10000
            fee:       0,
        );
    }

    /** @test */
    public function it_blocks_transaction_if_agent_is_suspended(): void
    {
        $this->agent->update(['status' => 'suspended']);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Agent is suspended and cannot perform transactions.');

        $this->transactionService->orchestrate(
            agentId:   $this->agent->id,
            walletId:  $this->wallet->id,
            type:      Transaction::TYPE_TRANSFER,
            direction: Transaction::DIRECTION_DEBIT,
            amount:    1000.00,
            fee:       0,
        );
    }
}
