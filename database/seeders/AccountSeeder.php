<?php

namespace Database\Seeders;

use App\Modules\Ledger\Models\Account;
use Illuminate\Database\Seeder;

/**
 * Seeds the chart of accounts for the BlocPoint double-entry ledger.
 * These accounts are required before any financial entries can be posted.
 */
class AccountSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $accounts = [
            // ── Assets ──────────────────────────────────────────────────────
            ['account_code' => '1000', 'name' => 'Agent Wallets',         'type' => 'asset',     'parent_code' => null],
            ['account_code' => '1001', 'name' => 'NGN Agent Wallets',     'type' => 'asset',     'parent_code' => '1000'],
            ['account_code' => '1002', 'name' => 'Stablecoin Wallets',    'type' => 'asset',     'parent_code' => '1000'],

            // ── Liabilities ──────────────────────────────────────────────────
            ['account_code' => '2000', 'name' => 'System Liabilities',          'type' => 'liability', 'parent_code' => null],
            ['account_code' => '2001', 'name' => 'Refund Payable',              'type' => 'liability', 'parent_code' => '2000'],
            ['account_code' => '2002', 'name' => 'Pending Settlements',         'type' => 'liability', 'parent_code' => '2000'],
            ['account_code' => '2100', 'name' => 'USD Remittance Payable',      'type' => 'liability', 'parent_code' => '2000'],  // USD held for in-flight remittances

            // ── Revenue ───────────────────────────────────────────────────────
            ['account_code' => '3000', 'name' => 'Revenue',                     'type' => 'revenue',   'parent_code' => null],
            ['account_code' => '3100', 'name' => 'Fee Income',                  'type' => 'revenue',   'parent_code' => '3000'],
            ['account_code' => '3101', 'name' => 'Transfer Fee',                'type' => 'revenue',   'parent_code' => '3100'],
            ['account_code' => '3102', 'name' => 'Stablecoin Spread',           'type' => 'revenue',   'parent_code' => '3100'],
            
            // Conversion Fee
            ['account_code' => '3103', 'name' => 'Currency Conversion Fee',    'type' => 'revenue',   'parent_code' => '3100'],

            // ── Expenses ──────────────────────────────────────────────────────
            ['account_code' => '3200', 'name' => 'Commission Expense',          'type' => 'expense',   'parent_code' => null],
            ['account_code' => '3300', 'name' => 'FX Spread',                   'type' => 'expense',   'parent_code' => null],

            // ── Transfer Accounts ──────────────────────────────────────────
            ['account_code' => '4000', 'name' => 'Transfer In Clearing',        'type' => 'asset',     'parent_code' => null],
            ['account_code' => '4100', 'name' => 'Transfer Out Clearing',       'type' => 'liability', 'parent_code' => null],

            // ── Stablecoin / YC ──────────────────────────────────────────────
            ['account_code' => '5000', 'name' => 'Stablecoin Custody',          'type' => 'asset',     'parent_code' => null],
            ['account_code' => '5100', 'name' => 'YC Collection Asset',         'type' => 'asset',     'parent_code' => '5000'], // NGN forwarded to YC pending USD credit

            // ── Savings ───────────────────────────────────────────────────────
            ['account_code' => '6000', 'name' => 'Savings Vault Asset',          'type' => 'asset',     'parent_code' => null],   // DR when agent deposits into savings vault
            ['account_code' => '6100', 'name' => 'Interest Expense',             'type' => 'expense',   'parent_code' => null],   // DR when interest is paid out to agents
        ];

        foreach ($accounts as $account) {
            Account::on('core')->updateOrCreate(
                ['account_code' => $account['account_code']],
                $account
            );
        }
    }
}
