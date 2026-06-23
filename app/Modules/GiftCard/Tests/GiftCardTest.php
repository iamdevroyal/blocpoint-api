<?php

namespace App\Modules\GiftCard\Tests;

use App\Modules\Agent\Models\Agent;
use App\Modules\Agent\Models\Tier;
use App\Modules\GiftCard\Models\GiftCard;
use App\Modules\GiftCard\Models\GiftCardInventory;
use App\Modules\GiftCard\Models\GiftCardOrder;
use App\Modules\Wallet\Models\Wallet;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * GiftCard module feature tests.
 *
 * Covers: catalog listing, purchase flow, out-of-stock errors,
 *         inventory deduction, and wallet balance verification.
 */
class GiftCardTest extends TestCase
{
    // ── Setup ────────────────────────────────────────────────────────────────

    protected function setUp(): void
    {
        parent::setUp();

        // Use SQLite in-memory for the 'core' connection during tests
        config(['database.default'                       => 'sqlite']);
        config(['database.connections.core.driver'       => 'sqlite']);
        config(['database.connections.core.database'     => ':memory:']);
        config(['database.connections.core.foreign_key_constraints' => true]);

        Schema::connection('core')->dropAllTables();

        Artisan::call('migrate', [
            '--database' => 'core',
            '--path'     => [
                'database/migrations',               // base migrations (e.g. personal_access_tokens)
                'app/Modules/Agent/Database/Migrations',
                'app/Modules/Wallet/Database/Migrations',
                'app/Modules/Ledger/Database/Migrations',
                'app/Modules/Transaction/Database/Migrations',
                'app/Modules/Risk/Database/Migrations',
                'app/Modules/GiftCard/Database/Migrations',
            ],
            '--force'    => true,
        ]);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Create a Tier + Agent + wallet in the in-memory DB.
     */
    private function makeAgentWithWallet(float $balance = 100000, string $phonePrefix = '07000'): array
    {
        $tier = Tier::create([
            'id'              => Str::uuid(),
            'name'            => 'Tier 1',
            'level'           => 1,
            'daily_limit'     => 1000000,
            'single_txn_limit'=> 1000000,
            'cash_out_limit'  => 1000000,
        ]);

        $agent = Agent::create([
            'id'       => Str::uuid(),
            'tier_id'  => $tier->id,
            'phone'    => $phonePrefix . Str::random(4),
            'bvn'      => Str::random(11),
            'email'    => Str::random(6) . '@test.com',
            'pin_hash' => bcrypt('1234'),
        ]);

        $wallet = Wallet::create([
            'agent_id'          => $agent->id,
            'currency'          => 'NGN',
            'available_balance' => $balance,
            'pending_balance'   => 0,
            'version'           => 0,
        ]);

        return [$agent, $wallet];
    }

    /**
     * Create a GiftCard product.
     */
    private function makeGiftCard(array $overrides = []): GiftCard
    {
        return GiftCard::create(array_merge([
            'id'              => Str::uuid(),
            'name'            => 'Steam $50',
            'category'        => 'Gaming',
            'fixed_amount'    => 50000,
            'rate_multiplier' => 1.05,
            'is_active'       => true,
        ], $overrides));
    }

    /**
     * Add an inventory item to a gift card.
     */
    private function addInventory(string $cardId, string $code = 'STEAM-0001', ?string $pin = '9999'): GiftCardInventory
    {
        return GiftCardInventory::create([
            'id'          => Str::uuid(),
            'gift_card_id'=> $cardId,
            'card_code'   => $code,
            'pin'         => $pin,
            'status'      => 'available',
        ]);
    }

    // ── Tests ─────────────────────────────────────────────────────────────────

    /**
     * Authenticated agents can view the active gift card catalog.
     */
    public function test_agent_can_view_active_catalog(): void
    {
        [$agent] = $this->makeAgentWithWallet();

        $card = $this->makeGiftCard(['name' => 'Netflix 1 Month']);
        $this->addInventory($card->id, 'NETFLIX-ABCD');

        $response = $this->actingAs($agent, 'sanctum')
            ->getJson('/api/v1/gift-cards');

        $response->assertStatus(200)
                 ->assertJsonPath('status', 'success')
                 ->assertJsonPath('data.0.name', 'Netflix 1 Month')
                 ->assertJsonPath('data.0.available_count', 1);
    }

    /**
     * Inactive cards do not appear in the catalog.
     */
    public function test_inactive_cards_not_in_catalog(): void
    {
        [$agent] = $this->makeAgentWithWallet();

        $this->makeGiftCard(['name' => 'Active Card',   'is_active' => true]);
        $this->makeGiftCard(['name' => 'Inactive Card', 'is_active' => false]);

        $response = $this->actingAs($agent, 'sanctum')
            ->getJson('/api/v1/gift-cards');

        $response->assertStatus(200);

        $names = collect($response->json('data'))->pluck('name');
        $this->assertContains('Active Card', $names);
        $this->assertNotContains('Inactive Card', $names);
    }

    /**
     * Purchasing a gift card debits the wallet and returns the card code.
     */
    public function test_purchase_debits_wallet_and_returns_codes(): void
    {
        // 50000 * 1.05 = 52500 deducted from 100000 → 47500 remaining
        [$agent, $wallet] = $this->makeAgentWithWallet(100000);
        $card = $this->makeGiftCard(['fixed_amount' => 50000, 'rate_multiplier' => 1.05]);
        $this->addInventory($card->id, 'STEAM-XYZ-1234', '5678');

        $response = $this->actingAs($agent, 'sanctum')
            ->postJson('/api/v1/gift-cards/purchase', [
                'gift_card_id' => $card->id,
                'quantity'     => 1,
            ], ['Idempotency-Key' => Str::uuid()->toString()]);

        $response->assertStatus(201)
                 ->assertJsonPath('status', 'success')
                 ->assertJsonPath('data.codes.0.code', 'STEAM-XYZ-1234')
                 ->assertJsonPath('data.codes.0.pin', '5678');

        // Wallet should be debited 52,500
        $this->assertDatabaseHas('wallets', [
            'id'                => $wallet->id,
            'available_balance' => 47500,
        ], 'core');

        // Inventory should be marked as sold
        $this->assertDatabaseHas('gift_card_inventories', [
            'card_code' => 'STEAM-XYZ-1234',
            'status'    => 'sold',
        ], 'core');

        // An order record should exist
        $this->assertDatabaseHas('gift_card_orders', [
            'agent_id'    => $agent->id,
            'gift_card_id'=> $card->id,
            'quantity'    => 1,
            'status'      => 'completed',
        ], 'core');
    }

    /**
     * Purchasing multiple units allocates the correct number of codes.
     */
    public function test_purchase_multiple_codes(): void
    {
        [$agent, $wallet] = $this->makeAgentWithWallet(200000);
        $card = $this->makeGiftCard(['fixed_amount' => 10000, 'rate_multiplier' => 1.0]);

        foreach (['CODE-A', 'CODE-B', 'CODE-C'] as $code) {
            $this->addInventory($card->id, $code);
        }

        $response = $this->actingAs($agent, 'sanctum')
            ->postJson('/api/v1/gift-cards/purchase', [
                'gift_card_id' => $card->id,
                'quantity'     => 3,
            ], ['Idempotency-Key' => Str::uuid()->toString()]);

        $response->assertStatus(201);
        $this->assertCount(3, $response->json('data.codes'));
    }

    /**
     * Out-of-stock gift cards return a 422 error and leave the wallet unchanged.
     */
    public function test_purchase_fails_when_out_of_stock(): void
    {
        [$agent, $wallet] = $this->makeAgentWithWallet(100000);
        $card = $this->makeGiftCard(); // No inventory added

        $response = $this->actingAs($agent, 'sanctum')
            ->postJson('/api/v1/gift-cards/purchase', [
                'gift_card_id' => $card->id,
                'quantity'     => 1,
            ], ['Idempotency-Key' => Str::uuid()->toString()]);

        $response->assertStatus(422)
                 ->assertJsonPath('status', 'error')
                 ->assertJsonPath('error', 'Not enough inventory available for this gift card.');

        // Wallet balance must be unchanged
        $this->assertDatabaseHas('wallets', [
            'id'                => $wallet->id,
            'available_balance' => 100000,
        ], 'core');
    }

    /**
     * Purchasing more than available quantity returns 422.
     */
    public function test_purchase_fails_when_quantity_exceeds_stock(): void
    {
        [$agent] = $this->makeAgentWithWallet(500000);
        $card = $this->makeGiftCard(['fixed_amount' => 1000, 'rate_multiplier' => 1.0]);
        $this->addInventory($card->id, 'ONLY-ONE'); // Only 1 in stock

        $response = $this->actingAs($agent, 'sanctum')
            ->postJson('/api/v1/gift-cards/purchase', [
                'gift_card_id' => $card->id,
                'quantity'     => 2,  // Request 2, but only 1 available
            ], ['Idempotency-Key' => Str::uuid()->toString()]);

        $response->assertStatus(422);
    }

    /**
     * An agent with insufficient wallet balance cannot purchase.
     */
    public function test_purchase_fails_on_insufficient_balance(): void
    {
        [$agent, $wallet] = $this->makeAgentWithWallet(1000); // Very low balance
        $card = $this->makeGiftCard(['fixed_amount' => 50000, 'rate_multiplier' => 1.05]); // Costs 52500
        $this->addInventory($card->id, 'STEAM-XYZ-0002');

        $response = $this->actingAs($agent, 'sanctum')
            ->postJson('/api/v1/gift-cards/purchase', [
                'gift_card_id' => $card->id,
                'quantity'     => 1,
            ], ['Idempotency-Key' => Str::uuid()->toString()]);

        $response->assertStatus(422);

        // Wallet balance must NOT change
        $this->assertDatabaseHas('wallets', [
            'id'                => $wallet->id,
            'available_balance' => 1000,
        ], 'core');
    }

    /**
     * An agent can view their own order history.
     */
    public function test_agent_can_view_own_orders(): void
    {
        [$agent] = $this->makeAgentWithWallet(200000);
        $card = $this->makeGiftCard(['name' => 'iTunes $25']);
        $this->addInventory($card->id, 'ITUNES-001');

        // Create one purchase first
        $this->actingAs($agent, 'sanctum')
            ->postJson('/api/v1/gift-cards/purchase', [
                'gift_card_id' => $card->id,
                'quantity'     => 1,
            ], ['Idempotency-Key' => Str::uuid()->toString()]);

        $response = $this->actingAs($agent, 'sanctum')
            ->getJson('/api/v1/gift-cards/orders');

        $response->assertStatus(200)
                 ->assertJsonPath('status', 'success');

        $this->assertGreaterThanOrEqual(1, count($response->json('data')));
    }

    /**
     * Unauthenticated requests are rejected with 401.
     */
    public function test_unauthenticated_request_returns_401(): void
    {
        $this->getJson('/api/v1/gift-cards')
             ->assertStatus(401);
    }
}
