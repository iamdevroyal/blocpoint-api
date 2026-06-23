<?php

namespace App\Modules\Payment\Tests;

use App\Modules\Agent\Models\Agent;
use App\Modules\Agent\Models\Tier;
use App\Modules\Ledger\Models\Account;
use App\Modules\Payment\Events\PaymentCompleted;
use App\Modules\Payment\Events\PaymentFailed;
use App\Modules\Payment\Events\PaymentIntentCreated;
use App\Modules\Payment\Models\Payment;
use App\Modules\Payment\Services\PaymentService;
use App\Modules\Transaction\Models\Transaction;
use App\Modules\Wallet\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Feature tests for the Payment (SoftPOS) module.
 * Covers intent lifecycle, wallet credits, cancellation, and event dispatch.
 */
class PaymentTest extends TestCase
{
    use RefreshDatabase;

    private PaymentService $paymentService;
    private WalletService $walletService;
    private Agent $agent;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.softpos.url' => '']);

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
                'app/Modules/Payment/Database/Migrations',
            ],
            '--force' => true,
        ]);

        $this->seedAccounts();

        $tier = Tier::create([
            'name' => 'Tier 1', 'level' => 1,
            'daily_limit' => 500000, 'single_txn_limit' => 100000, 'cash_out_limit' => 100000,
        ]);

        $this->agent = Agent::create([
            'phone' => '08012345678', 'pin_hash' => Hash::make('1234'),
            'tier_id' => $tier->id, 'status' => 'active',
        ]);

        $this->walletService  = app(WalletService::class);
        $this->paymentService = app(PaymentService::class);

        $this->walletService->getOrCreateWallet($this->agent->id);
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

    /** @test */
    public function it_creates_a_payment_intent(): void
    {
        Event::fake([PaymentIntentCreated::class]);

        $payment = $this->paymentService->createIntent($this->agent, 15000.00);

        $this->assertNotNull($payment->id);
        $this->assertStringStartsWith('INTENT-', $payment->intent_id);
        $this->assertEquals(Payment::STATUS_PENDING, $payment->status);
        $this->assertNotNull($payment->transaction_id);

        // Transaction should be pending
        $this->assertEquals(Transaction::STATUS_PENDING, $payment->transaction->status);
        $this->assertEquals(Transaction::TYPE_PAYMENT, $payment->transaction->type);

        Event::assertDispatched(PaymentIntentCreated::class);
    }

    /** @test */
    public function it_confirms_payment_and_credits_wallet(): void
    {
        Event::fake([PaymentIntentCreated::class, PaymentCompleted::class]);

        $payment = $this->paymentService->createIntent($this->agent, 20000.00);

        $confirmed = $this->paymentService->confirm($payment, [
            'card_scheme' => 'visa',
            'last_four'   => '4242',
            'auth_code'   => 'AUTH123',
            'rrn'         => 'RRN789',
            'stan'        => '123456',
        ]);

        $this->assertEquals(Payment::STATUS_CONFIRMED, $confirmed->status);
        $this->assertEquals('visa', $confirmed->card_scheme);
        $this->assertEquals('4242', $confirmed->last_four);
        $this->assertEquals('AUTH123', $confirmed->auth_code);

        // Transaction should be completed
        $confirmed->refresh();
        $this->assertEquals(Transaction::STATUS_COMPLETED, $confirmed->transaction->status);

        // Wallet should be credited
        $wallet = $this->walletService->getWallet($this->agent->id);
        $this->assertEquals(20000.00, (float) $wallet->available_balance);

        Event::assertDispatched(PaymentCompleted::class);
    }

    /** @test */
    public function it_cancels_a_pending_payment(): void
    {
        Event::fake([PaymentIntentCreated::class, PaymentFailed::class]);

        $payment = $this->paymentService->createIntent($this->agent, 5000.00);

        $cancelled = $this->paymentService->cancel($payment);

        $this->assertEquals(Payment::STATUS_CANCELLED, $cancelled->status);
        $this->assertEquals(Transaction::STATUS_FAILED, $cancelled->transaction->status);

        // Wallet should NOT be credited
        $wallet = $this->walletService->getWallet($this->agent->id);
        $this->assertEquals(0.00, (float) $wallet->available_balance);

        Event::assertDispatched(PaymentFailed::class);
    }

    /** @test */
    public function it_retrieves_payment_by_intent_id(): void
    {
        Event::fake();

        $payment = $this->paymentService->createIntent($this->agent, 8000.00);

        $found = $this->paymentService->getStatus($payment->intent_id);

        $this->assertNotNull($found);
        $this->assertEquals($payment->id, $found->id);
    }

    /** @test */
    public function it_stores_acquirer_response(): void
    {
        Event::fake();

        $payment = $this->paymentService->createIntent($this->agent, 12000.00);

        $this->paymentService->confirm($payment, [
            'card_scheme'        => 'mastercard',
            'last_four'          => '5555',
            'auth_code'          => 'MC456',
            'rrn'                => 'RRN456',
            'stan'               => '654321',
            'acquirer_response'  => ['response_code' => '00', 'message' => 'Approved'],
        ]);

        $payment->refresh();
        $this->assertIsArray($payment->acquirer_response);
        $this->assertEquals('00', $payment->acquirer_response['response_code']);
    }
}
