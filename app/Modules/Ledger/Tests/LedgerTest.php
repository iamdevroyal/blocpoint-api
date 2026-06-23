<?php

namespace App\Modules\Ledger\Tests;

use App\Modules\Ledger\Events\BalanceMismatchDetected;
use App\Modules\Ledger\Events\LedgerEntryPosted;
use App\Modules\Ledger\Exceptions\LedgerImbalanceException;
use App\Modules\Ledger\Models\Account;
use App\Modules\Ledger\Models\LedgerEntry;
use App\Modules\Ledger\Services\LedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Feature tests for the Ledger module.
 *
 * Verifies the core invariant of double-entry bookkeeping:
 * every balanced entry is persisted, every imbalanced entry is rejected.
 */
class LedgerTest extends TestCase
{
    use RefreshDatabase;

    private LedgerService $ledgerService;

    protected function setUp(): void
    {
        parent::setUp();

        // Drop + migrate the core connection (RefreshDatabase only handles the default connection)
        Schema::connection('core')->dropAllTables();

        Artisan::call('migrate', [
            '--database' => 'core',
            '--path'     => [
                'app/Modules/Ledger/Database/Migrations',
            ],
            '--force' => true,
        ]);

        // Seed the chart of accounts inline
        $this->seedAccounts();

        $this->ledgerService = app(LedgerService::class);
    }

    /**
     * Seed the minimum chart of accounts needed for tests.
     */
    private function seedAccounts(): void
    {
        $codes = [
            ['account_code' => Account::CODE_AGENT_WALLET,       'name' => 'Agent Wallets',          'type' => 'asset'],
            ['account_code' => Account::CODE_SYSTEM_LIABILITIES, 'name' => 'System Liabilities',     'type' => 'liability'],
            ['account_code' => Account::CODE_REVENUE,            'name' => 'Revenue',                 'type' => 'revenue'],
            ['account_code' => Account::CODE_FEE_INCOME,         'name' => 'Fee Income',              'type' => 'revenue'],
            ['account_code' => Account::CODE_COMMISSION_EXPENSE, 'name' => 'Commission Expense',      'type' => 'expense'],
            ['account_code' => Account::CODE_TRANSFER_IN,        'name' => 'Transfer In Clearing',   'type' => 'asset'],
            ['account_code' => Account::CODE_TRANSFER_OUT,       'name' => 'Transfer Out Clearing',  'type' => 'liability'],
            ['account_code' => Account::CODE_STABLECOIN_WALLET,  'name' => 'Stablecoin Custody',     'type' => 'asset'],
        ];

        foreach ($codes as $code) {
            Account::on('core')->create($code + ['parent_code' => null, 'is_active' => true]);
        }
    }

    /** @test */
    public function it_posts_a_balanced_entry_successfully(): void
    {
        Event::fake([LedgerEntryPosted::class]);

        $correlationId = (string) Str::uuid();

        $entry = $this->ledgerService->postEntry(
            entryType:     'test',
            correlationId: $correlationId,
            lines: [
                ['account_code' => Account::CODE_AGENT_WALLET,  'wallet_id' => null, 'dr_cr' => 'debit',  'amount' => 1000.00],
                ['account_code' => Account::CODE_TRANSFER_OUT,  'wallet_id' => null, 'dr_cr' => 'credit', 'amount' => 1000.00],
            ],
            description: 'Test balanced entry'
        );

        $this->assertInstanceOf(LedgerEntry::class, $entry);
        $this->assertEquals('posted', $entry->status);
        $this->assertCount(2, $entry->lines);

        $this->assertDatabaseHas('ledger_entries', [
            'correlation_id' => $correlationId,
            'entry_type'     => 'test',
            'status'         => 'posted',
        ], 'core');

        Event::assertDispatched(LedgerEntryPosted::class);
    }

    /** @test */
    public function it_rejects_imbalanced_entries_and_fires_event(): void
    {
        Event::fake([BalanceMismatchDetected::class]);

        $this->expectException(LedgerImbalanceException::class);

        $this->ledgerService->postEntry(
            entryType:     'bad_entry',
            correlationId: (string) Str::uuid(),
            lines: [
                ['account_code' => Account::CODE_AGENT_WALLET, 'wallet_id' => null, 'dr_cr' => 'debit',  'amount' => 500.00],
                ['account_code' => Account::CODE_TRANSFER_OUT, 'wallet_id' => null, 'dr_cr' => 'credit', 'amount' => 700.00],
            ],
        );

        Event::assertDispatched(BalanceMismatchDetected::class);
    }

    /** @test */
    public function it_does_not_persist_imbalanced_entry(): void
    {
        Event::fake();

        try {
            $this->ledgerService->postEntry(
                'bad_entry',
                (string) Str::uuid(),
                [
                    ['account_code' => Account::CODE_AGENT_WALLET, 'wallet_id' => null, 'dr_cr' => 'debit',  'amount' => 300.00],
                    ['account_code' => Account::CODE_TRANSFER_OUT, 'wallet_id' => null, 'dr_cr' => 'credit', 'amount' => 200.00],
                ]
            );
        } catch (LedgerImbalanceException) {
            // expected
        }

        $this->assertDatabaseCount('ledger_entries', 0, 'core');
        $this->assertDatabaseCount('ledger_lines', 0, 'core');
    }

    /** @test */
    public function it_retrieves_entries_by_correlation_id(): void
    {
        Event::fake();
        $correlationId = (string) Str::uuid();

        // Post two entries with the same correlation ID
        $this->ledgerService->postEntry('test', $correlationId, [
            ['account_code' => Account::CODE_AGENT_WALLET, 'wallet_id' => null, 'dr_cr' => 'debit',  'amount' => 100],
            ['account_code' => Account::CODE_TRANSFER_OUT, 'wallet_id' => null, 'dr_cr' => 'credit', 'amount' => 100],
        ]);
        $this->ledgerService->postEntry('fee', $correlationId, [
            ['account_code' => Account::CODE_AGENT_WALLET, 'wallet_id' => null, 'dr_cr' => 'debit',  'amount' => 10],
            ['account_code' => Account::CODE_FEE_INCOME,   'wallet_id' => null, 'dr_cr' => 'credit', 'amount' => 10],
        ]);

        $entries = $this->ledgerService->forCorrelation($correlationId);

        $this->assertCount(2, $entries);
    }

    /** @test */
    public function it_posts_internal_transfer_entry_correctly(): void
    {
        Event::fake();

        $correlationId    = (string) Str::uuid();
        $senderWalletId   = (string) Str::uuid();
        $recipientWalletId = (string) Str::uuid();
        $txnId            = (string) Str::uuid();

        $entry = $this->ledgerService->postInternalTransferEntry(
            $correlationId,
            $senderWalletId,
            $recipientWalletId,
            5000.00,
            $txnId
        );

        $this->assertEquals('internal_transfer', $entry->entry_type);
        $this->assertCount(2, $entry->lines);

        $debitLine  = $entry->lines->firstWhere('dr_cr', 'debit');
        $creditLine = $entry->lines->firstWhere('dr_cr', 'credit');

        $this->assertEquals($senderWalletId,    $debitLine->wallet_id);
        $this->assertEquals($recipientWalletId, $creditLine->wallet_id);
        $this->assertEquals(5000.00, (float) $debitLine->amount);
        $this->assertEquals(5000.00, (float) $creditLine->amount);
    }

    /** @test */
    public function it_posts_transfer_entry_with_zero_fee(): void
    {
        Event::fake();

        $entry = $this->ledgerService->postTransferEntry(
            correlationId:  (string) Str::uuid(),
            senderWalletId: (string) Str::uuid(),
            amount:         2000.00,
            fee:            0.00,
            txnId:          (string) Str::uuid(),
        );

        $this->assertEquals('transfer', $entry->entry_type);
        $this->assertCount(2, $entry->lines);
    }

    /** @test */
    public function it_posts_transfer_entry_with_fee(): void
    {
        Event::fake();

        $entry = $this->ledgerService->postTransferEntry(
            correlationId:  (string) Str::uuid(),
            senderWalletId: (string) Str::uuid(),
            amount:         5000.00,
            fee:            50.00,
            txnId:          (string) Str::uuid(),
        );

        $this->assertCount(3, $entry->lines);
        $totalDebits  = $entry->lines->where('dr_cr', 'debit')->sum('amount');
        $totalCredits = $entry->lines->where('dr_cr', 'credit')->sum('amount');
        $this->assertEquals(round($totalDebits, 4), round($totalCredits, 4));
    }

    /** @test */
    public function it_posts_refund_entry(): void
    {
        Event::fake();

        $entry = $this->ledgerService->postRefundEntry(
            (string) Str::uuid(),
            (string) Str::uuid(),
            3000.00,
            (string) Str::uuid(),
        );

        $this->assertEquals('refund', $entry->entry_type);
        $creditLine = $entry->lines->firstWhere('dr_cr', 'credit');
        $this->assertEquals(3000.00, (float) $creditLine->amount);
    }
}
