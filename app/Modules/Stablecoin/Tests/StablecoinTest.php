<?php

namespace App\Modules\Stablecoin\Tests;

use App\Modules\Agent\Models\Agent;
use App\Modules\Agent\Models\Tier;
use App\Modules\Ledger\Models\Account;
use App\Modules\Stablecoin\Events\StablecoinOrderCreated;
use App\Modules\Stablecoin\Events\StablecoinOrderCompleted;
use App\Modules\Stablecoin\Events\StablecoinOrderFailed;
use App\Modules\Stablecoin\Models\StablecoinOrder;
use App\Modules\Stablecoin\Services\HmacService;
use App\Modules\Stablecoin\Services\StablecoinService;
use App\Modules\Wallet\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Feature tests for the Stablecoin module.
 * Covers buy/sell, tier limits, webhook processing, and HMAC verification.
 */
class StablecoinTest extends TestCase
{
    use RefreshDatabase;

    private StablecoinService $stablecoinService;
    private WalletService $walletService;
    private HmacService $hmacService;
    private Agent $tier1Agent;
    private Agent $tier2Agent;
    private Tier  $tier1;
    private Tier  $tier2;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.yellowcard.url' => '']);
        config(['services.yellowcard.base_url' => '']);
        config(['services.yellowcard.secret' => 'test_secret_key']);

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
                'app/Modules/Stablecoin/Database/Migrations',
            ],
            '--force' => true,
        ]);

        $this->seedAccounts();

        $this->tier1 = Tier::create([
            'name' => 'Tier 1', 'level' => 1,
            'daily_limit' => 500000, 'single_txn_limit' => 100000, 'cash_out_limit' => 100000,
        ]);

        $this->tier2 = Tier::create([
            'name' => 'Tier 2', 'level' => 2,
            'daily_limit' => 2000000, 'single_txn_limit' => 500000, 'cash_out_limit' => 500000,
        ]);

        $this->tier1Agent = Agent::create([
            'phone' => '08011111111', 'pin_hash' => Hash::make('1234'),
            'tier_id' => $this->tier1->id, 'status' => 'active',
        ]);

        $this->tier2Agent = Agent::create([
            'phone' => '08022222222', 'pin_hash' => Hash::make('5678'),
            'tier_id' => $this->tier2->id, 'status' => 'active',
        ]);

        $this->walletService     = app(WalletService::class);
        $this->stablecoinService = app(StablecoinService::class);
        $this->hmacService       = app(HmacService::class);

        // Fund both agents
        $w1 = $this->walletService->getOrCreateWallet($this->tier1Agent->id);
        $this->walletService->credit($w1->id, 100000.00, 'seed');

        $w2 = $this->walletService->getOrCreateWallet($this->tier2Agent->id);
        $this->walletService->credit($w2->id, 500000.00, 'seed');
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

    // ─── Quote ──────────────────────────────────────────

    /** @test */
    public function it_returns_a_quote(): void
    {
        $quote = $this->stablecoinService->getQuote('USDT', 10000.00);

        $this->assertArrayHasKey('rate', $quote);
        $this->assertArrayHasKey('crypto_amount', $quote);
        $this->assertArrayHasKey('fiat_amount', $quote);
        $this->assertEquals(10000.00, $quote['fiat_amount']);
        $this->assertGreaterThan(0, $quote['rate']);
    }

    // ─── Buy Order ──────────────────────────────────────

    /** @test */
    public function it_places_buy_order_within_tier_1_limit(): void
    {
        Event::fake([StablecoinOrderCreated::class]);

        $order = $this->stablecoinService->placeBuyOrder($this->tier1Agent, [
            'fiat_amount'     => 5000.00,
            'crypto_currency' => 'USDT',
            'rfq_id'          => 'mock-rfq-1',
        ]);

        $this->assertNotNull($order->id);
        $this->assertEquals(StablecoinOrder::ORDER_TYPE_BUY, $order->order_type);
        $this->assertEquals(5000.00, (float) $order->fiat_amount);
        $this->assertEquals(StablecoinOrder::STATUS_PENDING, $order->status);

        // Wallet should be debited
        $wallet = $this->walletService->getWallet($this->tier1Agent->id);
        $this->assertEquals(95000.00, (float) $wallet->available_balance);

        Event::assertDispatched(StablecoinOrderCreated::class);
    }

    /** @test */
    public function it_rejects_buy_over_tier_1_limit(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('exceeds your Tier 1 per-order limit');

        $this->stablecoinService->placeBuyOrder($this->tier1Agent, [
            'fiat_amount'     => 15000.00,
            'crypto_currency' => 'USDT',
        ]);
    }

    /** @test */
    public function it_allows_higher_buy_for_tier_2(): void
    {
        Event::fake();

        $order = $this->stablecoinService->placeBuyOrder($this->tier2Agent, [
            'fiat_amount'     => 50000.00,
            'crypto_currency' => 'USDT',
            'rfq_id'          => 'mock-rfq-2',
        ]);

        $this->assertEquals(50000.00, (float) $order->fiat_amount);
    }

    // ─── Sell Order ─────────────────────────────────────

    /** @test */
    public function it_rejects_sell_for_tier_1(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('cannot sell stablecoins');

        $this->stablecoinService->placeSellOrder($this->tier1Agent, [
            'fiat_amount'     => 5000.00,
            'crypto_currency' => 'USDT',
            'crypto_amount'   => 3.03,
        ]);
    }

    /** @test */
    public function it_places_sell_order_for_tier_2(): void
    {
        Event::fake([StablecoinOrderCreated::class]);

        $order = $this->stablecoinService->placeSellOrder($this->tier2Agent, [
            'fiat_amount'     => 20000.00,
            'crypto_currency' => 'USDT',
            'crypto_amount'   => 12.12,
        ]);

        $this->assertNotNull($order->id);
        $this->assertEquals(StablecoinOrder::ORDER_TYPE_SELL, $order->order_type);
        $this->assertEquals(StablecoinOrder::STATUS_AWAITING_DEPOSIT, $order->status);
        $this->assertNotNull($order->wallet_address);

        Event::assertDispatched(StablecoinOrderCreated::class);
    }

    // ─── Webhook Processing ─────────────────────────────

    /** @test */
    public function it_completes_buy_order_on_collection_webhook(): void
    {
        Event::fake([StablecoinOrderCreated::class, StablecoinOrderCompleted::class]);

        $order = $this->stablecoinService->placeBuyOrder($this->tier1Agent, [
            'fiat_amount'     => 5000.00,
            'crypto_currency' => 'USDT',
            'rfq_id'          => 'mock-rfq-3',
        ]);

        $this->stablecoinService->processWebhook('COLLECTION.COMPLETE', [
            'id' => $order->yellow_card_order_id,
        ]);

        $order->refresh();
        $this->assertEquals(StablecoinOrder::STATUS_COMPLETED, $order->status);
        $this->assertNotNull($order->completed_at);

        Event::assertDispatched(StablecoinOrderCompleted::class);
    }

    /** @test */
    public function it_refunds_buy_order_on_collection_failure(): void
    {
        Event::fake([StablecoinOrderCreated::class, StablecoinOrderFailed::class]);

        $order = $this->stablecoinService->placeBuyOrder($this->tier1Agent, [
            'fiat_amount'     => 5000.00,
            'crypto_currency' => 'USDT',
            'rfq_id'          => 'mock-rfq-4',
        ]);

        // Verify debit happened
        $wallet = $this->walletService->getWallet($this->tier1Agent->id);
        $this->assertEquals(95000.00, (float) $wallet->available_balance);

        // Process failure
        $this->stablecoinService->processWebhook('COLLECTION.FAILED', [
            'id' => $order->yellow_card_order_id,
        ]);

        $order->refresh();
        $this->assertEquals(StablecoinOrder::STATUS_FAILED, $order->status);

        // Refund should have restored balance
        $wallet->refresh();
        $this->assertEquals(100000.00, (float) $wallet->available_balance);

        Event::assertDispatched(StablecoinOrderFailed::class);
    }

    // ─── HMAC Verification ──────────────────────────────

    /** @test */
    public function it_verifies_valid_hmac_signature(): void
    {
        $timestamp = (string) time();
        $body      = '{"event":"COLLECTION.COMPLETE","id":"abc123"}';
        $signature = hash_hmac('sha256', $timestamp . '.' . $body, 'test_secret_key');

        $result = $this->hmacService->verifyYellowCard($timestamp, $body, $signature);

        $this->assertTrue($result);
    }

    /** @test */
    public function it_rejects_invalid_hmac_signature(): void
    {
        $timestamp = (string) time();
        $body      = '{"event":"COLLECTION.COMPLETE","id":"abc123"}';

        $result = $this->hmacService->verifyYellowCard($timestamp, $body, 'bad_signature');

        $this->assertFalse($result);
    }

    /** @test */
    public function it_rejects_expired_hmac_timestamp(): void
    {
        $timestamp = (string) (time() - 600); // 10 minutes ago
        $body      = '{"event":"COLLECTION.COMPLETE"}';
        $signature = hash_hmac('sha256', $timestamp . '.' . $body, 'test_secret_key');

        $result = $this->hmacService->verifyYellowCard($timestamp, $body, $signature);

        $this->assertFalse($result);
    }
}
