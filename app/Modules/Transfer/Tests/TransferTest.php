<?php

namespace App\Modules\Transfer\Tests;

use App\Modules\Agent\Models\Agent;
use App\Modules\Agent\Models\Tier;
use App\Modules\Ledger\Models\Account;
use App\Modules\Transaction\Models\Transaction;
use App\Modules\Transfer\Events\BeneficiaryAdded;
use App\Modules\Transfer\Events\InternalTransferCompleted;
use App\Modules\Transfer\Events\TransferCompleted;
use App\Modules\Transfer\Events\TransferInitiated;
use App\Modules\Transfer\Models\Beneficiary;
use App\Modules\Transfer\Services\BeneficiaryService;
use App\Modules\Transfer\Services\NipService;
use App\Modules\Transfer\Services\TransferService;
use App\Modules\Wallet\Exceptions\InsufficientBalanceException;
use App\Modules\Wallet\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Feature tests for the Transfer module.
 * Covers NIP external transfers, internal P2P, beneficiary CRUD, and edge cases.
 */
class TransferTest extends TestCase
{
    use RefreshDatabase;

    private TransferService $transferService;
    private BeneficiaryService $beneficiaryService;
    private WalletService $walletService;
    private Agent $sender;
    private Agent $recipient;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.nip.url' => '']);

        Schema::connection('core')->dropAllTables();

        Artisan::call('migrate', [
            '--database' => 'core',
            '--path'     => [
                'database/migrations',
                'app/Modules/Agent/Database/Migrations',
                'app/Modules/Wallet/Database/Migrations',
                'app/Modules/Ledger/Database/Migrations',
                'app/Modules/Transaction/Database/Migrations',
                'app/Modules/Risk/Database/Migrations',
                'app/Modules/Transfer/Database/Migrations',
            ],
            '--force' => true,
        ]);

        $this->seedAccounts();

        $tier = Tier::create([
            'name' => 'Tier 1', 'level' => 1,
            'daily_limit' => 500000, 'single_txn_limit' => 100000, 'cash_out_limit' => 100000,
        ]);

        $this->sender = Agent::create([
            'phone' => '08012345678', 'pin_hash' => Hash::make('1234'),
            'tier_id' => $tier->id, 'status' => 'active',
        ]);

        $this->recipient = Agent::create([
            'phone' => '08087654321', 'pin_hash' => Hash::make('5678'),
            'tier_id' => $tier->id, 'status' => 'active',
        ]);

        $this->walletService     = app(WalletService::class);
        $this->transferService   = app(TransferService::class);
        $this->beneficiaryService = app(BeneficiaryService::class);

        // Create wallets and fund sender
        $senderWallet = $this->walletService->getOrCreateWallet($this->sender->id);
        $this->walletService->getOrCreateWallet($this->recipient->id);
        $this->walletService->credit($senderWallet->id, 100000.00, 'seed');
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

    // ─── NIP External Transfer ──────────────────

    /** @test */
    public function it_initiates_a_nip_transfer(): void
    {
        Event::fake([TransferInitiated::class, TransferCompleted::class]);

        $senderWallet = $this->walletService->getWallet($this->sender->id);

        $transfer = $this->transferService->initiateNipTransfer($this->sender->id, $senderWallet->id, [
            'bank_code'      => '058',
            'bank_name'      => 'GTBank',
            'account_number' => '0123456789',
            'account_name'   => 'John Doe',
            'amount'         => 5000.00,
            'fee'            => 50.00,
            'narration'      => 'Test transfer',
        ]);

        $this->assertNotNull($transfer->id);
        $this->assertEquals('058', $transfer->bank_code);
        $this->assertEquals('0123456789', $transfer->account_number);
        $this->assertNotNull($transfer->session_id);

        // Verify wallet was debited
        $senderWallet->refresh();
        $this->assertEquals(94950.00, (float) $senderWallet->available_balance);

        Event::assertDispatched(TransferInitiated::class);
        Event::assertDispatched(TransferCompleted::class);
    }

    /** @test */
    public function it_saves_beneficiary_on_nip_transfer(): void
    {
        Event::fake();
        $senderWallet = $this->walletService->getWallet($this->sender->id);

        $transfer = $this->transferService->initiateNipTransfer($this->sender->id, $senderWallet->id, [
            'bank_code'        => '058',
            'bank_name'        => 'GTBank',
            'account_number'   => '0123456789',
            'account_name'     => 'John Doe',
            'amount'           => 1000.00,
            'fee'              => 0,
            'save_beneficiary' => true,
        ]);

        $this->assertNotNull($transfer->beneficiary_id);
        $this->assertDatabaseHas('beneficiaries', [
            'agent_id'       => $this->sender->id,
            'account_number' => '0123456789',
        ], 'core');
    }

    /** @test */
    public function it_resolves_bank_account_via_nip(): void
    {
        $result = $this->transferService->resolveAccount('058', '0123456789');

        $this->assertArrayHasKey('account_name', $result);
        $this->assertArrayHasKey('bank_name', $result);
        $this->assertEquals('0123456789', $result['account_number']);
    }

    /** @test */
    public function it_fails_nip_transfer_on_insufficient_balance(): void
    {
        Event::fake();
        $senderWallet = $this->walletService->getWallet($this->sender->id);

        $this->expectException(\Exception::class);

        $this->transferService->initiateNipTransfer($this->sender->id, $senderWallet->id, [
            'bank_code'      => '058',
            'bank_name'      => 'GTBank',
            'account_number' => '0123456789',
            'account_name'   => 'John Doe',
            'amount'         => 200000.00,
            'fee'            => 100.00,
        ]);
    }

    /** @test */
    public function it_blocks_nip_transfer_when_daily_limit_is_exceeded(): void
    {
        Event::fake();

        // Tighten tier daily limit for this test.
        $this->sender->tier->update(['daily_limit' => 8000]);

        $senderWallet = $this->walletService->getWallet($this->sender->id);

        // First transfer: 5,000 + 50 fee = 5,050 (allowed)
        $this->transferService->initiateNipTransfer($this->sender->id, $senderWallet->id, [
            'bank_code'      => '058',
            'bank_name'      => 'GTBank',
            'account_number' => '0123456789',
            'account_name'   => 'John Doe',
            'amount'         => 5000.00,
            'fee'            => 50.00,
            'narration'      => 'Daily cap test',
        ]);

        // Second transfer would exceed 8,000 daily cap (5,050 + 5,050 > 8,000)
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('daily limit');

        $this->transferService->initiateNipTransfer($this->sender->id, $senderWallet->id, [
            'bank_code'      => '058',
            'bank_name'      => 'GTBank',
            'account_number' => '0123456789',
            'account_name'   => 'John Doe',
            'amount'         => 5000.00,
            'fee'            => 50.00,
            'narration'      => 'Daily cap test 2',
        ]);
    }

    // ─── Internal P2P Transfer ──────────────────

    /** @test */
    public function it_initiates_internal_p2p_transfer(): void
    {
        Event::fake([InternalTransferCompleted::class]);

        $senderWallet    = $this->walletService->getWallet($this->sender->id);
        $recipientWallet = $this->walletService->getWallet($this->recipient->id);

        $transaction = $this->transferService->initiateInternal(
            $this->sender->id,
            $senderWallet->id,
            $recipientWallet->id,
            10000.00,
            'Lunch money'
        );

        $this->assertEquals(Transaction::TYPE_INTERNAL_TRANSFER, $transaction->type);
        $this->assertEquals(Transaction::STATUS_COMPLETED, $transaction->status);

        $senderWallet->refresh();
        $recipientWallet->refresh();
        $this->assertEquals(90000.00, (float) $senderWallet->available_balance);
        $this->assertEquals(10000.00, (float) $recipientWallet->available_balance);

        $this->assertDatabaseHas('ledger_entries', [
            'entry_type' => 'internal_transfer',
        ], 'core');

        Event::assertDispatched(InternalTransferCompleted::class);
    }

    /** @test */
    public function it_rejects_transfer_to_self(): void
    {
        Event::fake();
        $senderWallet = $this->walletService->getWallet($this->sender->id);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot transfer to self');

        $this->transferService->initiateInternal(
            $this->sender->id,
            $senderWallet->id,
            $senderWallet->id,
            5000.00,
        );
    }

    /** @test */
    public function it_resolves_internal_recipient_by_phone(): void
    {
        $result = $this->transferService->resolveInternalRecipient('08087654321');

        $this->assertNotNull($result);
        $this->assertEquals($this->recipient->id, $result['agent_id']);
        $this->assertArrayHasKey('masked_identifier', $result);
        $this->assertArrayHasKey('wallet_id', $result);
        $this->assertStringContainsString('*', $result['masked_identifier']);
    }

    /** @test */
    public function it_returns_null_for_unknown_recipient(): void
    {
        $result = $this->transferService->resolveInternalRecipient('09099999999');

        $this->assertNull($result);
    }

    // ─── Beneficiary CRUD ──────────────────────

    /** @test */
    public function it_creates_beneficiary_and_fires_event(): void
    {
        Event::fake([BeneficiaryAdded::class]);

        $beneficiary = $this->beneficiaryService->create($this->sender->id, [
            'bank_code'      => '058',
            'bank_name'      => 'GTBank',
            'account_number' => '0123456789',
            'account_name'   => 'John Doe',
            'nickname'       => 'John',
        ]);

        $this->assertEquals('John', $beneficiary->nickname);
        $this->assertFalse($beneficiary->is_favorite);

        Event::assertDispatched(BeneficiaryAdded::class);
    }

    /** @test */
    public function it_toggles_beneficiary_favorite(): void
    {
        $beneficiary = $this->beneficiaryService->create($this->sender->id, [
            'bank_code' => '058', 'bank_name' => 'GTBank',
            'account_number' => '0123456789', 'account_name' => 'John Doe',
        ]);

        $this->assertFalse($beneficiary->is_favorite);

        $updated = $this->beneficiaryService->toggleFavorite($this->sender->id, $beneficiary->id);
        $this->assertTrue($updated->is_favorite);

        $restored = $this->beneficiaryService->toggleFavorite($this->sender->id, $beneficiary->id);
        $this->assertFalse($restored->is_favorite);
    }

    /** @test */
    public function it_lists_beneficiaries_favorites_first(): void
    {
        Event::fake();

        $b1 = $this->beneficiaryService->create($this->sender->id, [
            'bank_code' => '058', 'bank_name' => 'GTBank',
            'account_number' => '1111111111', 'account_name' => 'Alice',
        ]);
        $b2 = $this->beneficiaryService->create($this->sender->id, [
            'bank_code' => '058', 'bank_name' => 'GTBank',
            'account_number' => '2222222222', 'account_name' => 'Bob',
        ]);

        // Make b2 favorite
        $this->beneficiaryService->toggleFavorite($this->sender->id, $b2->id);

        $list = $this->beneficiaryService->listForAgent($this->sender->id);

        $this->assertEquals(2, $list->total());
        // Favorite should be first
        $this->assertTrue($list->first()->is_favorite);
    }
}
