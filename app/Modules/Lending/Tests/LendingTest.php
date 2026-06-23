<?php

namespace App\Modules\Lending\Tests;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Agent\Models\Agent;
use App\Modules\Agent\Models\Tier;
use App\Modules\Ledger\Models\Account;
use App\Modules\Lending\Events\LoanRequested;
use App\Modules\Lending\Models\Loan;
use App\Modules\Lending\Services\LendingService;
use App\Modules\Wallet\Models\Wallet;
use App\Modules\Wallet\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LendingTest extends TestCase
{
    use RefreshDatabase;

    private LendingService $lendingService;
    private WalletService $walletService;
    private Agent $agentTier1;
    private Agent $agentTier2;
    private Agent $agentTier3;
    private AdminUser $admin;
    private Wallet $walletTier3;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::connection('core')->dropAllTables();
        Schema::connection('admin')->dropAllTables();
        
        // Migrate Core across all required modules
        Artisan::call('migrate', [
            '--database' => 'core',
            '--path'     => [
                'app/Modules/Agent/Database/Migrations',
                'app/Modules/Wallet/Database/Migrations',
                'app/Modules/Ledger/Database/Migrations',
                'app/Modules/Transaction/Database/Migrations',
                'app/Modules/Risk/Database/Migrations',
                'app/Modules/Lending/Database/Migrations',
                'app/Modules/Notification/Database/Migrations',
            ],
            '--force' => true,
        ]);
        
        // Migrate Admin
        Artisan::call('migrate', [
            '--database' => 'admin',
            '--path'     => 'app/Modules/Admin/Database/Migrations',
            '--force' => true,
        ]);

        $this->seedAccounts();

        $tier1 = Tier::create(['name' => 'Tier 1', 'level' => 1, 'daily_limit' => 250000, 'single_txn_limit' => 100000, 'cash_out_limit' => 100000]);
        $tier2 = Tier::create(['name' => 'Tier 2', 'level' => 2, 'daily_limit' => 2000000, 'single_txn_limit' => 500000, 'cash_out_limit' => 500000]);
        $tier3 = Tier::create(['name' => 'Tier 3', 'level' => 3, 'daily_limit' => 5000000, 'single_txn_limit' => 1000000, 'cash_out_limit' => 1000000]);

        $this->agentTier1 = Agent::create(['phone' => '111', 'tier_id' => $tier1->id, 'status' => 'active', 'pin_hash' => 'hash']);
        $this->agentTier2 = Agent::create(['phone' => '222', 'tier_id' => $tier2->id, 'status' => 'active', 'pin_hash' => 'hash']);
        $this->agentTier3 = Agent::create(['phone' => '333', 'tier_id' => $tier3->id, 'status' => 'active', 'pin_hash' => 'hash']);
        
        $this->admin = AdminUser::create(['name' => 'Admin', 'email' => 'admin@admin.com', 'password' => 'pass']);

        $this->walletService  = app(WalletService::class);
        $this->lendingService = app(LendingService::class);
        
        $this->walletTier3 = $this->walletService->getOrCreateWallet($this->agentTier3->id);
    }

    private function seedAccounts(): void
    {
        $codes = [
            ['account_code' => Account::CODE_AGENT_WALLET, 'name' => 'Agent Wallets', 'type' => 'asset'],
            ['account_code' => Account::CODE_SYSTEM_LIABILITIES, 'name' => 'System Liabilities', 'type' => 'liability'],
            ['account_code' => 'LOAN_RECEIVABLE', 'name' => 'Loan Receivables', 'type' => 'asset'],
            ['account_code' => Account::CODE_COMMISSION_EXPENSE, 'name' => 'Commission Expense', 'type' => 'expense'],
            ['account_code' => Account::CODE_REVENUE, 'name' => 'Revenue', 'type' => 'revenue']
        ];

        foreach ($codes as $code) {
            Account::on('core')->create($code + ['parent_code' => null, 'is_active' => true]);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Service Logic Tests
    |--------------------------------------------------------------------------
    */

    public function test_tier_1_agent_is_ineligible_for_loan()
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Requires Tier 2 or higher to access Micro-Lending.');

        $this->lendingService->applyForLoan($this->agentTier1, 20000, 30);
    }

    public function test_suspended_agent_is_blocked_from_applying()
    {
        $this->agentTier2->update(['status' => 'suspended']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Agent account is suspended.');

        $this->lendingService->applyForLoan($this->agentTier2, 20000, 30);
    }

    public function test_tier_2_agent_fails_limit_cap()
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Requested amount exceeds the maximum allowable limit of ₦50000');

        $this->lendingService->applyForLoan($this->agentTier2, 60000, 14);
    }

    public function test_tier_3_agent_succeeds_with_high_amount()
    {
        Event::fake([LoanRequested::class]);

        $amount = 100000;
        $tenure = 30;
        
        $loan = $this->lendingService->applyForLoan($this->agentTier3, $amount, $tenure);
        
        $this->assertInstanceOf(Loan::class, $loan);
        $this->assertEquals('pending', $loan->status);
        $this->assertEquals(105000.00, $loan->total_repayable); // Flat 5% interest
        $this->assertEquals($tenure, $loan->tenure_days);

        Event::assertDispatched(LoanRequested::class);
    }

    public function test_agent_cannot_stack_loans()
    {
        $this->lendingService->applyForLoan($this->agentTier2, 20000, 30);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Agent already has an active or pending loan.');

        $this->lendingService->applyForLoan($this->agentTier2, 10000, 15);
    }

    /*
    |--------------------------------------------------------------------------
    | Event & Transaction Integrations Tests
    |--------------------------------------------------------------------------
    */

    public function test_approving_a_loan_disburses_funds_to_agent_wallet()
    {
        $this->assertEquals(0.00, $this->walletTier3->fresh()->available_balance);

        $loan = $this->lendingService->applyForLoan($this->agentTier3, 50000, 30);
        $this->lendingService->approveLoan($loan);

        $this->assertEquals('active', $loan->fresh()->status);
        $this->assertNotNull($loan->fresh()->due_date);

        // Wallet should now have the principal disbursed
        $this->assertEquals(50000.00, $this->walletTier3->fresh()->available_balance);

        $this->assertDatabaseHas('transactions', [
            'agent_id'  => $this->agentTier3->id,
            'amount'    => 50000,
            'direction' => 'credit',
            'type'      => 'loan_disbursement'
        ], 'core');
    }

    public function test_repaying_a_loan_deducts_funds_and_reconciles_status()
    {
        $loan = $this->lendingService->applyForLoan($this->agentTier3, 50000, 30);
        $this->lendingService->approveLoan($loan);
        
        // Balance is 50k. Total repayable is 52.5k. Top up via seed:
        $this->walletService->credit($this->walletTier3->id, 5000, 'top_up');
        $this->assertEquals(55000.00, $this->walletTier3->fresh()->available_balance);

        // Repay full amount
        $this->lendingService->initiateRepayment($loan, 52500.00);

        $this->assertEquals('repaid', $loan->fresh()->status);
        $this->assertEquals(2500.00, $this->walletTier3->fresh()->available_balance);

        $this->assertDatabaseHas('loan_repayments', [
            'loan_id' => $loan->id,
            'amount'  => 52500.00,
            'status'  => 'completed'
        ], 'core');
        
        $this->assertDatabaseHas('transactions', [
            'agent_id'  => $this->agentTier3->id,
            'amount'    => 52500,
            'direction' => 'debit',
            'type'      => 'loan_repayment'
        ], 'core');
    }

    /*
    |--------------------------------------------------------------------------
    | HTTP API Endpoint Tests
    |--------------------------------------------------------------------------
    */

    public function test_agent_can_check_tier_eligibility()
    {
        Sanctum::actingAs($this->agentTier3, ['*']);

        $response = $this->getJson('/api/v1/lending/eligibility');

        $response->assertStatus(200)
                 ->assertJson([
                     'data' => [
                         'is_eligible' => true,
                         'max_amount'  => 500000,
                     ]
                 ]);
    }

    public function test_agent_can_submit_loan_application()
    {
        Sanctum::actingAs($this->agentTier3, ['*']);

        $response = $this->postJson('/api/v1/lending/apply', [
            'amount' => 150000,
            'tenure_days' => 45,
        ]);

        $response->assertStatus(201)
                 ->assertJsonPath('data.amount', 150000)
                 ->assertJsonPath('data.status', 'pending');
    }

    public function test_admin_can_approve_loan()
    {
        $loan = Loan::create([
            'agent_id' => $this->agentTier3->id,
            'amount' => 50000,
            'interest_rate' => 5,
            'total_repayable' => 52500,
            'tenure_days' => 30,
            'due_date' => now()->addDays(30),
            'status' => 'pending'
        ]);

        $this->actingAs($this->admin, 'admin');

        $response = $this->postJson("/api/v1/admin/lending/{$loan->id}/approve");

        $response->assertStatus(200)
                 ->assertJsonPath('data.status', 'active');
        
        $this->assertEquals('active', $loan->fresh()->status);
    }
}
