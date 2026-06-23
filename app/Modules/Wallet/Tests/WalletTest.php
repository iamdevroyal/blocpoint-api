<?php

namespace App\Modules\Wallet\Tests;

use App\Modules\Agent\Models\Agent;
use App\Modules\Agent\Models\Tier;
use App\Modules\Wallet\Events\HoldPlaced;
use App\Modules\Wallet\Events\HoldReleased;
use App\Modules\Wallet\Events\WalletCredited;
use App\Modules\Wallet\Events\WalletDebited;
use App\Modules\Wallet\Exceptions\InsufficientBalanceException;
use App\Modules\Wallet\Models\Wallet;
use App\Modules\Wallet\Models\WalletHold;
use App\Modules\Wallet\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Feature tests for the Wallet module.
 *
 * Verifies wallet creation, credit/debit atomicity, insufficient balance
 * handling, and the full hold lifecycle (place → release / place → convert).
 */
class WalletTest extends TestCase
{
    use RefreshDatabase;

    private WalletService $walletService;
    private Agent $agent;

    protected function setUp(): void
    {
        parent::setUp();

        // Drop + migrate the core connection
        Schema::connection('core')->dropAllTables();

        Artisan::call('migrate', [
            '--database' => 'core',
            '--path'     => [
                'app/Modules/Agent/Database/Migrations',
                'app/Modules/Wallet/Database/Migrations',
                'app/Modules/Ledger/Database/Migrations',
                'app/Modules/Transaction/Database/Migrations',
                'app/Modules/Risk/Database/Migrations',
            ],
            '--force' => true,
        ]);

        // Create a tier and agent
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
    }

    /** @test */
    public function it_creates_a_wallet_on_demand(): void
    {
        $wallet = $this->walletService->getOrCreateWallet($this->agent->id, 'NGN');

        $this->assertInstanceOf(Wallet::class, $wallet);
        $this->assertEquals(0, (float) $wallet->available_balance);
        $this->assertEquals('active', $wallet->status);

        $this->assertDatabaseHas('wallets', [
            'agent_id' => $this->agent->id,
            'currency' => 'NGN',
        ], 'core');
    }

    /** @test */
    public function it_returns_existing_wallet_instead_of_creating_duplicate(): void
    {
        $wallet1 = $this->walletService->getOrCreateWallet($this->agent->id, 'NGN');
        $wallet2 = $this->walletService->getOrCreateWallet($this->agent->id, 'NGN');

        $this->assertEquals($wallet1->id, $wallet2->id);
    }

    /** @test */
    public function it_credits_wallet_and_fires_event(): void
    {
        Event::fake([WalletCredited::class]);

        $wallet = $this->walletService->getOrCreateWallet($this->agent->id);

        $this->walletService->credit($wallet->id, 5000.00, 'deposit');

        $wallet->refresh();
        $this->assertEquals(5000.00, (float) $wallet->available_balance);

        Event::assertDispatched(WalletCredited::class, function ($event) {
            return (float) $event->amount === 5000.00;
        });
    }

    /** @test */
    public function it_debits_wallet_and_fires_event(): void
    {
        Event::fake([WalletDebited::class, WalletCredited::class]);

        $wallet = $this->walletService->getOrCreateWallet($this->agent->id);
        $this->walletService->credit($wallet->id, 10000.00, 'deposit');
        $this->walletService->debit($wallet->id, 3000.00, 'transfer');

        $wallet->refresh();
        $this->assertEquals(7000.00, (float) $wallet->available_balance);

        Event::assertDispatched(WalletDebited::class, function ($event) {
            return (float) $event->amount === 3000.00;
        });
    }

    /** @test */
    public function it_throws_on_insufficient_balance(): void
    {
        Event::fake();

        $wallet = $this->walletService->getOrCreateWallet($this->agent->id);
        $this->walletService->credit($wallet->id, 1000.00, 'deposit');

        $this->expectException(InsufficientBalanceException::class);
        $this->walletService->debit($wallet->id, 5000.00, 'too much');
    }

    /** @test */
    public function it_does_not_debit_on_insufficient_balance(): void
    {
        Event::fake();

        $wallet = $this->walletService->getOrCreateWallet($this->agent->id);
        $this->walletService->credit($wallet->id, 1000.00, 'deposit');

        try {
            $this->walletService->debit($wallet->id, 5000.00, 'too much');
        } catch (InsufficientBalanceException) {
            // expected
        }

        $wallet->refresh();
        $this->assertEquals(1000.00, (float) $wallet->available_balance);
    }

    /** @test */
    public function it_places_a_hold_and_moves_to_pending(): void
    {
        Event::fake([HoldPlaced::class, WalletCredited::class]);

        $wallet = $this->walletService->getOrCreateWallet($this->agent->id);
        $this->walletService->credit($wallet->id, 10000.00, 'deposit');

        $hold = $this->walletService->placeHold($wallet->id, 3000.00, 'transfer', 'ref-123');

        $wallet->refresh();
        $this->assertEquals(7000.00, (float) $wallet->available_balance);
        $this->assertEquals(3000.00, (float) $wallet->pending_balance);
        $this->assertEquals(WalletHold::STATUS_ACTIVE, $hold->status);

        Event::assertDispatched(HoldPlaced::class);
    }

    /** @test */
    public function it_releases_hold_back_to_available(): void
    {
        Event::fake([HoldReleased::class, HoldPlaced::class, WalletCredited::class]);

        $wallet = $this->walletService->getOrCreateWallet($this->agent->id);
        $this->walletService->credit($wallet->id, 10000.00, 'deposit');
        $hold = $this->walletService->placeHold($wallet->id, 3000.00, 'transfer');

        $this->walletService->releaseHold($hold->id);

        $wallet->refresh();
        $this->assertEquals(10000.00, (float) $wallet->available_balance);
        $this->assertEquals(0, (float) $wallet->pending_balance);

        $hold->refresh();
        $this->assertEquals(WalletHold::STATUS_RELEASED, $hold->status);

        Event::assertDispatched(HoldReleased::class);
    }

    /** @test */
    public function it_converts_hold_to_debit(): void
    {
        Event::fake([WalletDebited::class, HoldPlaced::class, WalletCredited::class]);

        $wallet = $this->walletService->getOrCreateWallet($this->agent->id);
        $this->walletService->credit($wallet->id, 10000.00, 'deposit');
        $hold = $this->walletService->placeHold($wallet->id, 3000.00, 'transfer');

        $this->walletService->convertHoldToDebit($hold->id);

        $wallet->refresh();
        $this->assertEquals(7000.00, (float) $wallet->available_balance);
        $this->assertEquals(0, (float) $wallet->pending_balance);

        $hold->refresh();
        $this->assertEquals(WalletHold::STATUS_CONVERTED, $hold->status);

        Event::assertDispatched(WalletDebited::class);
    }

    /** @test */
    public function it_returns_balance_with_holds(): void
    {
        Event::fake();

        $wallet = $this->walletService->getOrCreateWallet($this->agent->id);
        $this->walletService->credit($wallet->id, 10000.00, 'deposit');
        $this->walletService->placeHold($wallet->id, 2000.00, 'hold-1');
        $this->walletService->placeHold($wallet->id, 1500.00, 'hold-2');

        $balance = $this->walletService->getBalance($wallet->id);

        $this->assertEquals(6500.00, $balance['available_balance']);
        $this->assertEquals(3500.00, $balance['pending_balance']);
        $this->assertEquals(3500.00, $balance['total_holds']);
    }
}
