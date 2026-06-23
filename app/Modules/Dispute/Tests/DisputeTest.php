<?php

namespace App\Modules\Dispute\Tests;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Agent\Models\Agent;
use App\Modules\Agent\Models\Tier;
use App\Modules\Dispute\Events\DisputeClosed;
use App\Modules\Dispute\Events\DisputeOpened;
use App\Modules\Dispute\Events\DisputeResolved;
use App\Modules\Dispute\Models\Dispute;
use App\Modules\Ledger\Models\Account;
use App\Modules\Wallet\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class DisputeTest extends TestCase
{
    use RefreshDatabase;

    private Agent $agent;
    private Agent $otherAgent;
    private AdminUser $admin;
    private string $transactionId;
    private string $otherTransactionId;
    protected static bool $migrated = false;

    protected function setUp(): void
    {
        parent::setUp();

        // Explicitly drop all tables to avoid "table already exists" in SQLite :memory:
        \Illuminate\Support\Facades\Schema::connection('core')->dropAllTables();
        \Illuminate\Support\Facades\Schema::connection('admin')->dropAllTables();

        // Migrate core connection tables for dependencies
        \Illuminate\Support\Facades\Artisan::call('migrate', [
            '--database' => 'core',
            '--path'     => [
                'database/migrations',
                'app/Modules/Agent/Database/Migrations',
                'app/Modules/Wallet/Database/Migrations',
                'app/Modules/Ledger/Database/Migrations',
                'app/Modules/Transaction/Database/Migrations',
                'app/Modules/Risk/Database/Migrations',
                'app/Modules/Dispute/Database/Migrations',
            ],
            '--force'    => true,
        ]);

        // Migrate admin connection tables
        \Illuminate\Support\Facades\Artisan::call('migrate', [
            '--database' => 'admin',
            '--path'     => [
                'database/migrations',
                'app/Modules/Admin/Database/Migrations',
            ],
            '--force'    => true,
        ]);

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

        $this->otherAgent = Agent::create([
            'phone'    => '08087654321',
            'pin_hash' => Hash::make('1234'),
            'tier_id'  => $tier->id,
            'status'   => 'active',
        ]);

        $this->admin = AdminUser::create([
            'email'    => 'admin@blocpoint.com',
            'password' => Hash::make('secret'),
            'name'     => 'Super Admin',
            'role'     => 'super_admin',
        ]);

        $this->transactionId      = Str::uuid()->toString();
        $this->otherTransactionId = Str::uuid()->toString();

        $wallet1 = Wallet::create([
            'agent_id'          => $this->agent->id,
            'currency'          => 'NGN',
            'available_balance' => 0,
        ]);

        $wallet2 = Wallet::create([
            'agent_id'          => $this->otherAgent->id,
            'currency'          => 'NGN',
            'available_balance' => 0,
        ]);

        DB::connection('core')->table('transactions')->insert([
            'id'              => $this->transactionId,
            'agent_id'        => $this->agent->id,
            'wallet_id'       => $wallet1->id,
            'reference'       => 'TXN1-' . Str::uuid()->toString(),
            'type'            => 'transfer',
            'direction'       => 'debit',
            'amount'          => 5000.00,
            'total_amount'    => 5000.00,
            'status'          => 'completed',
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        DB::connection('core')->table('transactions')->insert([
            'id'              => $this->otherTransactionId,
            'agent_id'        => $this->otherAgent->id,
            'wallet_id'       => $wallet2->id,
            'reference'       => 'TXN2-' . Str::uuid()->toString(),
            'type'            => 'transfer',
            'direction'       => 'debit',
            'amount'          => 2000.00,
            'total_amount'    => 2000.00,
            'status'          => 'completed',
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);
    }

    private function seedAccounts(): void
    {
        foreach ([
            ['account_code' => Account::CODE_AGENT_WALLET,       'name' => 'Agent Wallets',  'type' => 'asset'],
            ['account_code' => Account::CODE_SYSTEM_LIABILITIES, 'name' => 'System Liab',    'type' => 'liability'],
            ['account_code' => Account::CODE_REVENUE,            'name' => 'Revenue',         'type' => 'revenue'],
            ['account_code' => Account::CODE_FEE_INCOME,         'name' => 'Fee Income',     'type' => 'revenue'],
            ['account_code' => Account::CODE_COMMISSION_EXPENSE, 'name' => 'Commission',     'type' => 'expense'],
            ['account_code' => Account::CODE_TRANSFER_IN,        'name' => 'Transfer In',    'type' => 'asset'],
            ['account_code' => Account::CODE_TRANSFER_OUT,       'name' => 'Transfer Out',   'type' => 'liability'],
            ['account_code' => Account::CODE_STABLECOIN_WALLET,  'name' => 'Stablecoin',     'type' => 'asset'],
        ] as $code) {
            Account::on('core')->create($code + ['parent_code' => null, 'is_active' => true]);
        }
    }

    public function test_agent_can_open_dispute()
    {
        Event::fake([DisputeOpened::class]);

        $response = $this->actingAs($this->agent, 'sanctum')->postJson('/api/v1/disputes', [
            'transaction_id' => $this->transactionId,
            'dispute_type'   => 'wrong_amount',
            'description'    => 'The transaction amount was wrong. I was charged 5000 instead of 500.',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.dispute_type', 'wrong_amount')
            ->assertJsonPath('data.status', 'open');

        $this->assertDatabaseHas('disputes', [
            'transaction_id' => $this->transactionId,
            'agent_id'       => $this->agent->id,
            'status'         => 'open',
        ], 'core');

        $this->assertDatabaseHas('dispute_messages', [
            'sender_id' => $this->agent->id,
            'body'      => 'The transaction amount was wrong. I was charged 5000 instead of 500.',
        ], 'core');

        Event::assertDispatched(DisputeOpened::class);
    }

    public function test_agent_cannot_dispute_another_agents_transaction()
    {
        $response = $this->actingAs($this->agent, 'sanctum')->postJson('/api/v1/disputes', [
            'transaction_id' => $this->otherTransactionId,
            'dispute_type'   => 'unauthorized',
            'description'    => 'This is not my transaction at all.',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['transaction_id']);
    }

    public function test_duplicate_open_dispute_rejected()
    {
        Dispute::create([
            'transaction_id' => $this->transactionId,
            'agent_id'       => $this->agent->id,
            'dispute_type'   => 'failed_delivery',
            'description'    => 'Initial dispute.',
            'status'         => 'open',
        ]);

        $response = $this->actingAs($this->agent, 'sanctum')->postJson('/api/v1/disputes', [
            'transaction_id' => $this->transactionId,
            'dispute_type'   => 'other',
            'description'    => 'Second dispute for same transaction.',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['transaction_id']);
    }

    public function test_agent_can_list_own_disputes()
    {
        Dispute::create([
            'transaction_id' => $this->transactionId,
            'agent_id'       => $this->agent->id,
            'dispute_type'   => 'wrong_amount',
            'description'    => 'Test.',
            'status'         => 'open',
        ]);

        Dispute::create([
            'transaction_id' => $this->otherTransactionId,
            'agent_id'       => $this->otherAgent->id,
            'dispute_type'   => 'wrong_amount',
            'description'    => 'Test 2.',
            'status'         => 'open',
        ]);

        $response = $this->actingAs($this->agent, 'sanctum')->getJson('/api/v1/disputes');

        $response->assertStatus(200)
                 ->assertJsonCount(1, 'data')
                 ->assertJsonPath('data.0.transaction_id', $this->transactionId);
    }

    public function test_agent_can_add_message()
    {
        $dispute = Dispute::create([
            'transaction_id' => $this->transactionId,
            'agent_id'       => $this->agent->id,
            'dispute_type'   => 'wrong_amount',
            'description'    => 'Test.',
            'status'         => 'open',
        ]);

        $response = $this->actingAs($this->agent, 'sanctum')->postJson("/api/v1/disputes/{$dispute->id}/messages", [
            'body' => 'Here is some more information.',
        ]);

        $response->assertStatus(201)
                 ->assertJsonPath('data.body', 'Here is some more information.');

        $this->assertDatabaseHas('dispute_messages', [
            'dispute_id' => $dispute->id,
            'body'       => 'Here is some more information.',
        ], 'core');
    }

    public function test_admin_can_assign_dispute()
    {
        $dispute = Dispute::create([
            'transaction_id' => $this->transactionId,
            'agent_id'       => $this->agent->id,
            'dispute_type'   => 'wrong_amount',
            'description'    => 'Test.',
            'status'         => 'open',
        ]);

        $response = $this->actingAs($this->admin, 'admin')->postJson("/api/v1/admin/disputes/{$dispute->id}/assign", [
            'admin_user_id' => $this->admin->id,
        ]);

        $response->assertStatus(200)
                 ->assertJsonPath('data.status', 'under_review')
                 ->assertJsonPath('data.assigned_to', $this->admin->id);
    }

    public function test_admin_can_resolve_dispute_with_refund()
    {
        Event::fake([DisputeResolved::class]);

        $wallet = Wallet::where('agent_id', $this->agent->id)->first();

        $dispute = Dispute::create([
            'transaction_id' => $this->transactionId,
            'agent_id'       => $this->agent->id,
            'dispute_type'   => 'wrong_amount',
            'description'    => 'Test.',
            'status'         => 'under_review',
            'assigned_to'    => $this->admin->id,
        ]);

        $response = $this->actingAs($this->admin, 'admin')->postJson("/api/v1/admin/disputes/{$dispute->id}/resolve", [
            'resolution'       => 'refunded',
            'resolution_notes' => 'Agent is right, refunding 5000.',
        ]);

        $response->assertStatus(200)
                 ->assertJsonPath('data.status', 'resolved')
                 ->assertJsonPath('data.resolution', 'refunded');

        // Verify refund was applied through WalletService/Repository
        $this->assertDatabaseHas('wallets', [
            'id'                => $wallet->id,
            'available_balance' => 5000.00,
        ], 'core');

        Event::assertDispatched(DisputeResolved::class);
    }

    public function test_admin_can_close_dispute()
    {
        Event::fake([DisputeClosed::class]);

        $dispute = Dispute::create([
            'transaction_id' => $this->transactionId,
            'agent_id'       => $this->agent->id,
            'dispute_type'   => 'wrong_amount',
            'description'    => 'Test.',
            'status'         => 'resolved',
            'assigned_to'    => $this->admin->id,
        ]);

        $response = $this->actingAs($this->admin, 'admin')->postJson("/api/v1/admin/disputes/{$dispute->id}/close");

        $response->assertStatus(200)
                 ->assertJsonPath('data.status', 'closed');

        Event::assertDispatched(DisputeClosed::class);
    }
}
