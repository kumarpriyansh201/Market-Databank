<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Location;
use App\Models\MarketData;
use App\Models\Product;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReportsAndAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_upload_stores_on_private_disk_and_rejects_invalid_files(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $contributor = User::create([
            'name' => 'Contributor',
            'email' => 'contrib-rep@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'contributor',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        // Invalid extension (.php / .exe) must be rejected
        $badFile = UploadedFile::fake()->create('malicious.php', 10, 'text/x-php');
        $this->actingAs($contributor)
            ->post('/reports/upload', [
                'title' => 'Bad Report',
                'file' => $badFile,
            ])
            ->assertSessionHasErrors('file');

        // Valid CSV upload succeeds and is stored on protected local disk (not public)
        $csvFile = UploadedFile::fake()->create('market-q1.csv', 50, 'text/csv');
        $this->actingAs($contributor)
            ->post('/reports/upload', [
                'title' => 'Q1 CSV Report',
                'description' => 'Quarterly data',
                'file' => $csvFile,
            ])
            ->assertRedirect(route('reports.myUploads'));

        $report = Report::firstOrFail();
        $this->assertSame('pending', $report->status);
        $this->assertTrue(Storage::disk('local')->exists($report->file_path));
        $this->assertFalse(Storage::disk('public')->exists($report->file_path));
    }

    public function test_pending_reports_render_non_pdf_uploads_and_enforce_access_control(): void
    {
        Storage::fake('local');

        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin-rep@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $contributor = User::create([
            'name' => 'Contributor',
            'email' => 'contrib-rep2@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'contributor',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $viewer = User::create([
            'name' => 'Viewer',
            'email' => 'viewer-rep@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'viewer',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $xlsx = UploadedFile::fake()->create(
            'dataset.xlsx',
            64,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );
        $path = $xlsx->storeAs('reports', 'test_report.xlsx', 'local');

        $report = Report::create([
            'user_id' => $contributor->id,
            'title' => 'Excel Pending Report',
            'file_path' => $path,
            'original_filename' => 'dataset.xlsx',
            'file_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'file_size' => 1024,
            'type' => 'custom',
            'status' => 'pending',
        ]);

        // Pending reports page must render .xlsx upload cleanly (regression for PHP 8 str_ends_with TypeError)
        $this->actingAs($admin)
            ->get('/reports/pending')
            ->assertOk()
            ->assertSee('Excel Pending Report');

        // Viewer cannot view or download a pending report
        $this->actingAs($viewer)->get("/reports/{$report->id}/view")->assertForbidden();
        $this->actingAs($viewer)->get("/reports/{$report->id}/download")->assertForbidden();

        // Owner contributor and admin can download pending upload
        $this->actingAs($contributor)->get("/reports/upload/{$report->id}/download")->assertOk();
        $this->actingAs($admin)->get("/reports/upload/{$report->id}/download")->assertOk();

        // Admin approves report -> viewer can now download
        $this->actingAs($admin)->post("/reports/{$report->id}/approve")->assertRedirect();
        $this->assertDatabaseHas('reports', ['id' => $report->id, 'status' => 'approved']);
        $this->actingAs($viewer)->get("/reports/{$report->id}/download")->assertOk();

        // Rejection deletes file and marks rejected
        $pending2 = Report::create([
            'user_id' => $contributor->id,
            'title' => 'Rejectable Report',
            'file_path' => $xlsx->storeAs('reports', 'reject_me.xlsx', 'local'),
            'original_filename' => 'reject_me.xlsx',
            'file_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'file_size' => 1024,
            'type' => 'custom',
            'status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->post("/reports/{$pending2->id}/reject", ['rejection_reason' => 'Incomplete figures'])
            ->assertRedirect();

        $this->assertDatabaseHas('reports', [
            'id' => $pending2->id,
            'status' => 'rejected',
            'rejection_reason' => 'Incomplete figures',
        ]);
        $this->assertFalse(Storage::disk('local')->exists($pending2->file_path));
    }

    public function test_analytics_handles_historical_fallback_and_empty_filters(): void
    {
        $contributor = User::create([
            'name' => 'Analyst',
            'email' => 'analyst@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'contributor',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $category = Category::create(['name' => 'Tech', 'slug' => 'tech', 'is_active' => true]);
        $product = Product::create(['name' => 'Cloud', 'slug' => 'cloud', 'category_id' => $category->id, 'unit' => 'percent', 'is_active' => true]);
        $location = Location::create(['name' => 'Delhi', 'state' => 'Delhi', 'country' => 'India', 'slug' => 'delhi']);

        // Historical data older than 90 days
        MarketData::create([
            'user_id' => $contributor->id,
            'product_id' => $product->id,
            'category_id' => $category->id,
            'location_id' => $location->id,
            'price' => 500,
            'demand_level' => 4,
            'supply_level' => 3,
            'data_date' => now()->subDays(200)->format('Y-m-d'),
            'status' => 'approved',
        ]);

        $this->actingAs($contributor)
            ->get('/analytics/chart-data?type=price_trend&range=auto')
            ->assertOk()
            ->assertJson([
                'is_fallback' => true,
            ])
            ->assertJsonCount(1, 'labels');

        // Explicit 30-day window returns empty arrays cleanly
        $this->actingAs($contributor)
            ->get('/analytics/chart-data?type=price_trend&range=30')
            ->assertOk()
            ->assertJson([
                'labels' => [],
                'data' => [],
            ]);
    }
}
