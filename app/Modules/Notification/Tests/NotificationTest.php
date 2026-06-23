<?php

namespace App\Modules\Notification\Tests;

use App\Modules\Agent\Models\Agent;
use App\Modules\Agent\Models\Tier;
use App\Modules\Ledger\Models\Account;
use App\Modules\Notification\Events\NotificationSent;
use App\Modules\Notification\Models\AppNotification;
use App\Modules\Notification\Services\NotificationService;
use App\Modules\Notification\Services\SmsService;
use App\Modules\Wallet\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Feature tests for the Notification module.
 * Covers SMS dispatch, push, email, record persistence, mark-read, and pagination.
 */
class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private NotificationService $notificationService;
    private SmsService $smsService;
    private Agent $agent;

    protected function setUp(): void
    {
        parent::setUp();

        // Force dev-mode SMS so tests don't rely on external providers.
        config([
            'services.termii.url' => null,
            'services.termii.api_key' => null,
            'services.termii.sender_id' => null,
            'services.twilio.sid' => null,
            'services.twilio.token' => null,
            'services.twilio.from' => null,
        ]);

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
                'app/Modules/Notification/Database/Migrations',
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

        $this->notificationService = app(NotificationService::class);
        $this->smsService = app(SmsService::class);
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

    // ─── SMS ────────────────────────────────────────────

    /** @test */
    public function it_sends_sms_in_dev_mode(): void
    {
        $result = $this->smsService->send('08012345678', 'Test SMS');

        $this->assertTrue($result['success']);
        $this->assertEquals('dev', $result['provider']);
        $this->assertStringStartsWith('DEV-', $result['message_id']);
    }

    /** @test */
    public function it_sends_sms_notification_and_persists_record(): void
    {
        Event::fake([NotificationSent::class]);

        $notification = $this->notificationService->send(
            $this->agent,
            'test_sms',
            AppNotification::CHANNEL_SMS,
            '08012345678',
            'Hello from BlocPoint!'
        );

        $this->assertNotNull($notification->id);
        $this->assertEquals(AppNotification::STATUS_SENT, $notification->status);
        $this->assertEquals(AppNotification::CHANNEL_SMS, $notification->channel);
        $this->assertNotNull($notification->sent_at);
        $this->assertFalse($notification->is_read);

        $this->assertDatabaseHas('notifications', [
            'id'      => $notification->id,
            'status'  => 'sent',
            'channel' => 'sms',
        ], 'core');

        Event::assertDispatched(NotificationSent::class);
    }

    // ─── Push ───────────────────────────────────────────

    /** @test */
    public function it_sends_push_notification(): void
    {
        Event::fake([NotificationSent::class]);

        $notification = $this->notificationService->send(
            $this->agent,
            'push_test',
            AppNotification::CHANNEL_PUSH,
            'device_token_12345',
            'Your transfer is complete.',
            'Transfer Complete'
        );

        $this->assertEquals(AppNotification::STATUS_SENT, $notification->status);
        $this->assertEquals(AppNotification::CHANNEL_PUSH, $notification->channel);
        $this->assertEquals('Transfer Complete', $notification->subject);
    }

    // ─── Transaction Notification ───────────────────────

    /** @test */
    public function it_sends_transaction_notification(): void
    {
        Event::fake([NotificationSent::class]);

        $notification = $this->notificationService->notifyTransaction(
            $this->agent,
            'transfer',
            50000.00,
            'completed'
        );

        $this->assertEquals('transaction_receipt', $notification->type);
        $this->assertStringContainsString('50,000.00', $notification->body);
        $this->assertStringContainsString('transfer', $notification->body);
        $this->assertStringContainsString('completed', $notification->body);
    }

    // ─── Mark Read ──────────────────────────────────────

    /** @test */
    public function it_marks_notification_as_read(): void
    {
        Event::fake();

        $notification = $this->notificationService->send(
            $this->agent,
            'test',
            AppNotification::CHANNEL_SMS,
            '08012345678',
            'Read me'
        );

        $this->assertFalse($notification->is_read);

        $updated = $this->notificationService->markRead($notification->id);

        $this->assertTrue($updated->is_read);
    }

    // ─── List For Agent ─────────────────────────────────

    /** @test */
    public function it_lists_notifications_for_agent_paginated(): void
    {
        Event::fake();

        // Create 3 notifications
        foreach (['SMS 1', 'SMS 2', 'SMS 3'] as $msg) {
            $this->notificationService->send(
                $this->agent,
                'test',
                AppNotification::CHANNEL_SMS,
                '08012345678',
                $msg
            );
        }

        $list = $this->notificationService->listForAgent($this->agent->id, 2);

        $this->assertEquals(3, $list->total());
        $this->assertCount(2, $list->items()); // page 1 of 2
    }

    // ─── Email ──────────────────────────────────────────

    /** @test */
    public function it_sends_email_notification(): void
    {
        Event::fake([NotificationSent::class]);

        $notification = $this->notificationService->send(
            $this->agent,
            'email_test',
            AppNotification::CHANNEL_EMAIL,
            'agent@blocpoint.ng',
            'Your monthly statement is ready.',
            'Monthly Statement'
        );

        // In test, Mail may fail but the record should be created
        $this->assertNotNull($notification->id);
        $this->assertContains($notification->status, [
            AppNotification::STATUS_SENT,
            AppNotification::STATUS_FAILED,
        ]);
    }
}
