<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DatasetReview;
use App\Models\ImportBatch;
use App\Models\Location;
use App\Models\MarketData;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Tests\TestCase;

class Phase2DatasetWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function createActorsAndTaxonomy(): array
    {
        $admin = User::create([
            'name' => 'Admin User',
            'email' => 'admin@example.test',
            'password' => Hash::make('password123'),
            'role' => 'admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $contributor = User::create([
            'name' => 'Contrib User',
            'email' => 'contrib@example.test',
            'password' => Hash::make('password123'),
            'role' => 'contributor',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $viewer = User::create([
            'name' => 'Viewer User',
            'email' => 'viewer@example.test',
            'password' => Hash::make('password123'),
            'role' => 'viewer',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $category = Category::create(['name' => 'Economy', 'slug' => 'economy', 'is_active' => true]);
        $product = Product::create(['name' => 'GDP Growth Rate', 'slug' => 'gdp-growth-rate', 'category_id' => $category->id, 'unit' => 'percent', 'is_active' => true]);
        $location = Location::create(['name' => 'Mumbai', 'state' => 'Maharashtra', 'country' => 'India', 'slug' => 'mumbai']);

        return compact('admin', 'contributor', 'viewer', 'category', 'product', 'location');
    }

    public function test_dataset_draft_submission_tags_approval_and_rejection_workflow(): void
    {
        $ctx = $this->createActorsAndTaxonomy();

        // Contributor saves dataset as draft with tags and metadata
        $this->actingAs($ctx['contributor'])
            ->post('/market-data', [
                'title' => 'Mumbai Q1 GDP Draft',
                'description' => 'Draft description',
                'product_id' => $ctx['product']->id,
                'category_id' => $ctx['category']->id,
                'location_id' => $ctx['location']->id,
                'price' => 7.40,
                'min_price' => 7.10,
                'max_price' => 7.80,
                'demand_level' => 4,
                'supply_level' => 3,
                'source' => 'Official Bureau',
                'source_url' => 'https://example.org/bureau',
                'data_date' => '2026-04-01',
                'tags' => 'macro, india, q1',
                'action' => 'draft',
            ])
            ->assertRedirect(route('market-data.mine'));

        $dataset = MarketData::firstOrFail();
        $this->assertSame('draft', $dataset->status);
        $this->assertCount(3, $dataset->tags);

        // Draft is private: admin and viewer cannot view it
        $this->actingAs($ctx['admin'])->get("/market-data/{$dataset->id}")->assertForbidden();
        $this->actingAs($ctx['viewer'])->get("/market-data/{$dataset->id}")->assertForbidden();

        // Contributor submits draft for approval
        $this->actingAs($ctx['contributor'])
            ->post("/market-data/{$dataset->id}/submit")
            ->assertRedirect();

        $this->assertSame('pending', $dataset->fresh()->status);

        // Admin approves dataset -> viewer can discover & filter by tag
        $this->actingAs($ctx['admin'])
            ->post("/admin/approvals/{$dataset->id}/approve")
            ->assertRedirect();

        $this->assertSame('approved', $dataset->fresh()->status);
        $this->actingAs($ctx['viewer'])
            ->get('/market-data?tag=macro&source=Official+Bureau')
            ->assertOk()
            ->assertSee('Mumbai Q1 GDP Draft');

        // Reject workflow records rejection reason & audit log
        $pending = MarketData::create([
            'user_id' => $ctx['contributor']->id,
            'title' => 'Bad Dataset',
            'product_id' => $ctx['product']->id,
            'category_id' => $ctx['category']->id,
            'location_id' => $ctx['location']->id,
            'price' => 10,
            'demand_level' => 2,
            'supply_level' => 2,
            'data_date' => '2026-04-02',
            'status' => 'pending',
        ]);

        $this->actingAs($ctx['admin'])
            ->post("/admin/approvals/{$pending->id}/reject", ['rejection_reason' => 'Unverified figures'])
            ->assertRedirect();

        $this->assertDatabaseHas('market_data', [
            'id' => $pending->id,
            'status' => 'rejected',
            'rejection_reason' => 'Unverified figures',
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'dataset.approved', 'resource_id' => $dataset->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'dataset.rejected', 'resource_id' => $pending->id]);
    }

    public function test_valid_csv_import_with_duplicate_and_invalid_row_handling(): void
    {
        Storage::fake('local');
        $ctx = $this->createActorsAndTaxonomy();

        // Pre-existing row to trigger duplicate detection
        MarketData::create([
            'user_id' => $ctx['contributor']->id,
            'product_id' => $ctx['product']->id,
            'category_id' => $ctx['category']->id,
            'location_id' => $ctx['location']->id,
            'price' => 100.00,
            'demand_level' => 3,
            'supply_level' => 3,
            'data_date' => '2026-05-01',
            'status' => 'approved',
        ]);

        $csvContent = implode("\n", [
            'title,product,category,location,price,min_price,max_price,demand_level,supply_level,data_date,source,tags',
            'Valid Row,GDP Growth Rate,Economy,Mumbai,120.50,110,130,4,3,2026-05-02,Bureau,"macro,may"',
            'Existing Dup,GDP Growth Rate,Economy,Mumbai,100.00,90,110,3,3,2026-05-01,Bureau,dup',
            'Intra-file Dup,GDP Growth Rate,Economy,Mumbai,120.50,110,130,4,3,2026-05-02,Bureau,dup2',
            'Invalid Row,Unknown Product,Economy,Mumbai,-50,10,20,9,3,bad-date,Bureau,err',
        ]);

        $file = UploadedFile::fake()->createWithContent('import.csv', $csvContent);

        $previewResponse = $this->actingAs($ctx['contributor'])
            ->post('/market-data/import/preview', [
                'file' => $file,
                'target_status' => 'pending',
                'default_tags' => 'batch1',
            ]);

        $previewResponse->assertOk()->assertSee('Confirm & Import 1 Valid Rows', false);

        $batch = ImportBatch::firstOrFail();
        $this->assertTrue(Storage::disk('local')->exists($batch->file_path));

        $mapping = [
            'title' => 0,
            'product' => 1,
            'category' => 2,
            'location' => 3,
            'price' => 4,
            'min_price' => 5,
            'max_price' => 6,
            'demand_level' => 7,
            'supply_level' => 8,
            'data_date' => 9,
            'source' => 10,
            'tags' => 11,
        ];

        $this->actingAs($ctx['contributor'])
            ->post("/market-data/import/{$batch->id}/confirm", [
                'mapping' => $mapping,
                'target_status' => 'pending',
                'default_tags' => 'batch1',
            ])
            ->assertRedirect(route('market-data.mine'));

        $batch->refresh();
        $this->assertSame('completed', $batch->status);
        $this->assertSame(1, $batch->imported_rows);
        $this->assertSame(2, $batch->skipped_duplicates);
        $this->assertSame(1, $batch->failed_rows);

        $imported = MarketData::where('import_batch_id', $batch->id)->firstOrFail();
        $this->assertSame('Valid Row', $imported->title);
        $this->assertSame('pending', $imported->status);
        $this->assertTrue($imported->tags->pluck('slug')->contains('batch1'));
        $this->assertTrue($imported->tags->pluck('slug')->contains('macro'));
    }

    public function test_invalid_import_files_and_legacy_xls_are_rejected(): void
    {
        Storage::fake('local');
        $ctx = $this->createActorsAndTaxonomy();

        // Legacy .xls rejected
        $xlsFile = UploadedFile::fake()->create('legacy.xls', 10, 'application/vnd.ms-excel');
        $this->actingAs($ctx['contributor'])
            ->post('/market-data/import/preview', ['file' => $xlsFile])
            ->assertSessionHasErrors('file');

        // Empty CSV rejected
        $emptyCsv = UploadedFile::fake()->createWithContent('empty.csv', '');
        $this->actingAs($ctx['contributor'])
            ->post('/market-data/import/preview', ['file' => $emptyCsv])
            ->assertSessionHasErrors('file');

        // Executable/script extension rejected
        $phpFile = UploadedFile::fake()->create('evil.php', 5, 'text/x-php');
        $this->actingAs($ctx['contributor'])
            ->post('/market-data/import/preview', ['file' => $phpFile])
            ->assertSessionHasErrors('file');
    }

    public function test_valid_xlsx_import_works_end_to_end(): void
    {
        Storage::fake('local');
        $ctx = $this->createActorsAndTaxonomy();

        $tmpXlsx = tempnam(sys_get_temp_dir(), 'test_import_') . '.xlsx';
        $writer = new XlsxWriter();
        $writer->openToFile($tmpXlsx);
        $writer->addRow(Row::fromValues(['title', 'product', 'location', 'price', 'demand_level', 'supply_level', 'data_date']));
        $writer->addRow(Row::fromValues(['XLSX Row 1', 'GDP Growth Rate', 'Mumbai', 210.75, 5, 4, '2026-06-10']));
        $writer->close();

        $uploadedXlsx = new UploadedFile(
            $tmpXlsx,
            'valid.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $this->actingAs($ctx['admin'])
            ->post('/market-data/import/preview', ['file' => $uploadedXlsx])
            ->assertOk()
            ->assertSee('Confirm & Import 1 Valid Rows', false);

        $batch = ImportBatch::firstOrFail();

        $this->actingAs($ctx['admin'])
            ->post("/market-data/import/{$batch->id}/confirm", [
                'mapping' => [
                    'title' => 0,
                    'product' => 1,
                    'location' => 2,
                    'price' => 3,
                    'demand_level' => 4,
                    'supply_level' => 5,
                    'data_date' => 6,
                ],
                'target_status' => 'pending',
            ])
            ->assertRedirect(route('market-data.index'));

        $this->assertDatabaseHas('market_data', [
            'title' => 'XLSX Row 1',
            'price' => 210.75,
            'status' => 'approved',
        ]);

        @unlink($tmpXlsx);
    }

    public function test_preview_exports_formula_injection_protection_download_tracking_bookmarks_and_reviews(): void
    {
        $ctx = $this->createActorsAndTaxonomy();

        $dataset = MarketData::create([
            'user_id' => $ctx['contributor']->id,
            'title' => '=CMD|\'/C calc\'!A0',
            'description' => 'Safe preview dataset',
            'product_id' => $ctx['product']->id,
            'category_id' => $ctx['category']->id,
            'location_id' => $ctx['location']->id,
            'price' => 333.33,
            'demand_level' => 4,
            'supply_level' => 3,
            'source' => '+SUM(1,2)',
            'data_date' => '2026-06-15',
            'status' => 'approved',
        ]);

        // Viewer previews dataset -> increments view count
        $this->actingAs($ctx['viewer'])
            ->get("/market-data/{$dataset->id}")
            ->assertOk()
            ->assertSee('Dataset Preview');

        // Viewer downloads CSV -> formula injection neutralized & download tracked
        $csvResponse = $this->actingAs($ctx['viewer'])
            ->get("/market-data/{$dataset->id}/download?format=csv");
        $csvResponse->assertOk();
        $csvOutput = $csvResponse->streamedContent();
        $this->assertStringContainsString("'=CMD|", $csvOutput);
        $this->assertStringContainsString("'+SUM(1,2)", $csvOutput);

        $this->assertDatabaseHas('dataset_interactions', [
            'market_data_id' => $dataset->id,
            'user_id' => $ctx['viewer']->id,
            'interaction_type' => 'download',
        ]);

        // XLSX export returns valid OOXML response
        $xlsxResponse = $this->actingAs($ctx['viewer'])
            ->get("/market-data/export/xlsx");
        $xlsxResponse->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $xlsxResponse->headers->get('content-type'));

        // Bookmark toggle & saved list
        $this->actingAs($ctx['viewer'])
            ->post("/market-data/{$dataset->id}/save")
            ->assertRedirect();
        $this->actingAs($ctx['viewer'])
            ->get('/saved-datasets')
            ->assertOk()
            ->assertSee('=CMD|');

        // Rating & review + duplicate prevention + owner update + admin moderation
        $this->actingAs($ctx['viewer'])
            ->post("/market-data/{$dataset->id}/reviews", [
                'rating' => 5,
                'review' => 'Accurate benchmark data.',
            ])
            ->assertRedirect();

        $this->actingAs($ctx['viewer'])
            ->post("/market-data/{$dataset->id}/reviews", [
                'rating' => 3,
                'review' => 'Duplicate attempt',
            ])
            ->assertSessionHasErrors('rating');

        $review = DatasetReview::firstOrFail();

        // Contributor cannot update viewer's review
        $this->actingAs($ctx['contributor'])
            ->put("/reviews/{$review->id}", ['rating' => 1])
            ->assertForbidden();

        // Viewer updates own review
        $this->actingAs($ctx['viewer'])
            ->put("/reviews/{$review->id}", ['rating' => 4, 'review' => 'Updated review text.'])
            ->assertRedirect();
        $this->assertSame(4, $review->fresh()->rating);

        // Admin hides review via moderation
        $this->actingAs($ctx['admin'])
            ->post("/reviews/{$review->id}/moderate", ['is_approved' => 0])
            ->assertRedirect();
        $this->assertFalse($review->fresh()->is_approved);
        $this->assertDatabaseHas('audit_logs', ['action' => 'review.moderated', 'resource_id' => $review->id]);
    }
}
