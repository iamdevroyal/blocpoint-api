<?php

namespace App\Modules\Reporting\Tests;

use Tests\TestCase;
use App\Modules\Agent\Models\Agent;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use App\Modules\Reporting\Models\Report;
use App\Modules\Reporting\Services\ReportService;
use App\Modules\Transaction\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Artisan;
use App\Modules\Reporting\Jobs\GenerateReportJob;

class ReportingTest extends TestCase
{
    use RefreshDatabase;

    protected Agent $agent;
    protected $connectionsToTransact = ['core', 'admin', 'analytics'];
    protected static bool $customMigrated = false;

    protected function setUp(): void
    {
        parent::setUp();
        
        // Use a single migrate:fresh on the default connection, and targeted module
        // migrations for core/admin/analytics to avoid duplicate table creation.
        Artisan::call('migrate:fresh', ['--force' => true]);
        Artisan::call('migrate', ['--path' => 'app/Modules/Admin/Database/Migrations', '--database' => 'admin', '--force' => true]);
        Artisan::call('migrate', ['--path' => 'app/Modules/Agent/Database/Migrations', '--database' => 'core', '--force' => true]);
        Artisan::call('migrate', ['--path' => 'app/Modules/Transaction/Database/Migrations', '--database' => 'core', '--force' => true]);
        Artisan::call('migrate', ['--path' => 'app/Modules/Compliance/Database/Migrations', '--database' => 'core', '--force' => true]);
        Artisan::call('migrate', ['--path' => 'app/Modules/Reporting/Database/Migrations', '--database' => 'analytics', '--force' => true]);

        // Create fresh roles for admin module testing compatibility
        Role::firstOrCreate(['name' => 'super_admin']);
        Role::firstOrCreate(['name' => 'finance_admin']);

        $this->agent = Agent::factory()->create();
        
        $this->admin = AdminUser::factory()->create();
        $this->admin->assignRole('super_admin');

        // Create some dummy transactions for the agent
        Transaction::factory()->count(5)->create([
            'agent_id' => $this->agent->id,
            'status' => 'completed',
            'amount' => 1000,
            'fee' => 10,
        ]);
        
        // System wide transaction (different agent)
        Transaction::factory()->count(3)->create([
            'agent_id' => Agent::factory()->create()->id,
            'status' => 'completed',
            'amount' => 5000,
            'fee' => 50,
        ]);
    }

    /**
     * Agent Analytics Test
     */
    public function test_agent_can_fetch_analytics_dashboard()
    {
        $response = $this->actingAs($this->agent, 'agent')
            ->getJson('/api/v1/reporting/analytics');

        $response->assertStatus(200)
            ->assertJsonPath('data.total_count', 5)
            ->assertJsonPath('data.total_volume', 5000)
            ->assertJsonPath('data.total_fees', 50);
    }

    /**
     * Admin Analytics Test
     */
    public function test_admin_can_fetch_system_analytics_dashboard()
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->getJson('/api/v1/admin/reporting/analytics');

        $response->assertStatus(200)
            ->assertJsonPath('data.system_total_count', 8)
            ->assertJsonPath('data.system_total_volume', 20000)
            ->assertJsonPath('data.system_total_revenue', 200);
    }

    /**
     * Agent Report Generation Test
     */
    public function test_agent_can_request_report_generation_which_dispatches_job()
    {
        Queue::fake();

        $response = $this->actingAs($this->agent, 'agent')
            ->postJson('/api/v1/reporting/reports', [
                'type' => 'transactions',
            ]);

        $response->assertStatus(201)
            ->assertJsonStructure(['data' => ['id', 'status']]);

        $reportId = $response->json('data.id');

        $this->assertDatabaseHas('reports', [
            'id' => $reportId,
            'agent_id' => $this->agent->id,
            'status' => 'pending',
            'type' => 'transactions'
        ], 'analytics');

        Queue::assertPushed(GenerateReportJob::class);
    }

    /**
     * Job execution test
     */
    public function test_generate_report_job_creates_csv_and_updates_status()
    {
        Storage::fake('local');
        
        $report = app(ReportService::class)->requestReport(
            ['start_date' => now()->subDay()->toDateString()], 
            $this->agent->id, 
            'transactions'
        );

        // Execute job synchronously
        $job = new GenerateReportJob($report->id);
        
        $job->handle(
            app(\App\Modules\Reporting\Repositories\ReportRepositoryInterface::class),
            app(\App\Modules\Reporting\Services\AnalyticsService::class),
            app(\App\Modules\Reporting\Services\ExportService::class)
        );

        $report->refresh();

        $this->assertEquals('completed', $report->status);
        $this->assertNotNull($report->file_path);
        
        // Assert the file was written
        Storage::disk('local')->assertExists($report->file_path);
    }

    /**
     * Download Test
     */
    public function test_agent_can_download_completed_report()
    {
        Storage::fake('local');
        $dummyPath = 'reports/test_report.csv';
        Storage::disk('local')->put($dummyPath, 'col1,col2\nval1,val2');

        $report = Report::create([
            'agent_id' => $this->agent->id,
            'type' => 'transactions',
            'status' => 'completed',
            'file_path' => $dummyPath
        ]);

        $response = $this->actingAs($this->agent, 'agent')
            ->get("/api/v1/reporting/reports/{$report->id}/download");

        $response->assertStatus(200)
                 ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }
}
