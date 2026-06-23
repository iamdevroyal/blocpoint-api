<?php

namespace App\Modules\Admin\Tests;

use App\Modules\Admin\Models\Waitlist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WaitlistTest extends TestCase
{

    protected function setUp(): void
    {
        parent::setUp();

        // RefreshDatabase handles the default (core) connection.
        // Manually migrate the admin connection for Admin module tables.
        \Illuminate\Support\Facades\Artisan::call('migrate', [
            '--path'     => 'app/Modules/Admin/Database/Migrations',
            '--database' => 'admin',
            '--force'    => true,
        ]);
    }

    protected function tearDown(): void
    {
        // Roll back admin connection tables to keep each test isolated
        \Illuminate\Support\Facades\Artisan::call('migrate:rollback', [
            '--path'     => 'app/Modules/Admin/Database/Migrations',
            '--database' => 'admin',
            '--force'    => true,
        ]);

        parent::tearDown();
    }

    /**
     * Test a user can join the waitlist.
     */
    public function test_user_can_join_waitlist(): void
    {
        $email = 'test-' . uniqid() . '@example.com';
        
        $response = $this->postJson(route('waitlist.join'), [
            'email'     => $email,
            'full_name' => 'Test User',
            'platform'  => 'web',
            'role'      => 'user',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.email', $email)
            ->assertJsonStructure(['data', 'message']);

        $this->assertDatabaseHas('waitlist', [
            'email' => $email,
        ], 'admin');
    }

    /**
     * Test duplicate email cannot join twice.
     */
    public function test_duplicate_email_cannot_join_twice(): void
    {
        $email = 'duplicate@example.com';
        
        // Ensure the record exists
        Waitlist::updateOrCreate(['email' => $email], [
            'full_name' => 'Existing User',
            'platform'  => 'web',
            'role'      => 'user',
        ]);

        $response = $this->postJson(route('waitlist.join'), [
            'email'     => $email,
            'full_name' => 'New Name',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }
}
