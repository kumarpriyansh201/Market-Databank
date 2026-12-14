<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ExternalMarketQuote;
use App\Models\ImportBatch;
use App\Models\Location;
use App\Models\MarketAsset;
use App\Models\MarketData;
use App\Models\MarketProvider;
use App\Models\PriceAlert;
use App\Models\Product;
use App\Models\User;
use App\Models\UserNotification;
use App\Notifications\OAuthPasswordSetupNotification;
use App\Services\Ai\AiToolExecutor;
use App\Services\Markets\PriceAlertEvaluatorService;
use Database\Seeders\MarketCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class SprintARemediationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        (new MarketCatalogueSeeder())->run();
    }

    public function test_iss_p1_02_http_security_headers_and_nonce_csp(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $this->assertFalse($response->headers->has('Strict-Transport-Security'));

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("script-src 'self' 'nonce-", $csp);
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $csp);
        $this->assertStringNotContainsString("'unsafe-eval'", $csp);

        // Verified production HTTPS emits HSTS cleanly
        $this->app->detectEnvironment(fn () => 'production');
        $httpsResponse = $this->get('https://localhost/');
        $httpsResponse->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_iss_p1_03_email_change_requires_reauth_resets_verification_and_guards_oauth(): void
    {
        Notification::fake();

        $contributor = User::create([
            'name' => 'Contrib Verify',
            'email' => 'contrib-original@example.com',
            'password' => Hash::make('secret123'),
            'has_local_password' => true,
            'role' => 'contributor',
            'is_active' => true,
            'email_verified_at' => now(),
            'google_id' => 'g-user-999',
        ]);

        // Unchanged email (name/bio update) preserves email_verified_at without requiring password
        $this->actingAs($contributor)
            ->put(route('profile.update'), [
                'name' => 'Contrib Renamed',
                'email' => 'contrib-original@example.com',
                'bio' => 'Updated bio',
            ])
            ->assertRedirect();

        $contributor->refresh();
        $this->assertNotNull($contributor->email_verified_at);
        $this->assertSame('Contrib Renamed', $contributor->name);

        // Changing email with wrong password is rejected and leaves verified email intact
        $this->actingAs($contributor)
            ->put(route('profile.update'), [
                'name' => 'Contrib Renamed',
                'email' => 'contrib-new@example.com',
                'current_password' => 'wrong-password',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertSame('contrib-original@example.com', $contributor->fresh()->email);
        $this->assertNotNull($contributor->fresh()->email_verified_at);

        // Changing email with valid password resets email_verified_at, preserves role, sends verification & blocks verified routes
        $this->actingAs($contributor)
            ->put(route('profile.update'), [
                'name' => 'Contrib Renamed',
                'email' => 'Contrib-New@example.com',
                'current_password' => 'secret123',
            ])
            ->assertRedirect(route('verification.notice'));

        $contributor->refresh();
        $this->assertSame('contrib-new@example.com', $contributor->email);
        $this->assertNull($contributor->email_verified_at);
        $this->assertSame('contributor', $contributor->role);
        Notification::assertSentTimes(\Illuminate\Auth\Notifications\VerifyEmail::class, 1);

        $this->actingAs($contributor)->get('/dashboard')->assertRedirect(route('verification.notice'));

        // Signing in via linked Google account whose email differs MUST NOT auto-verify the unverified new email
        $socialUser = Mockery::mock(SocialiteUser::class);
        $socialUser->shouldReceive('getId')->andReturn('g-user-999');
        $socialUser->shouldReceive('getEmail')->andReturn('contrib-original@example.com');
        $socialUser->shouldReceive('getName')->andReturn('Contrib Renamed');
        $socialUser->user = ['email_verified' => true];

        $providerMock = Mockery::mock(\Laravel\Socialite\Contracts\Provider::class);
        $providerMock->shouldReceive('user')->andReturn($socialUser);
        Socialite::shouldReceive('driver')->with('google')->andReturn($providerMock);

        $this->get(route('auth.google.callback'))->assertRedirect(route('dashboard'));
        $this->assertNull($contributor->fresh()->email_verified_at);
    }

    public function test_iss_p2_03_oauth_only_password_setup_uses_single_use_email_token_without_bypass(): void
    {
        Notification::fake();

        $oauthUser = User::create([
            'name' => 'OAuth User',
            'email' => 'oauth-only@example.com',
            'password' => Hash::make(Str::password(32)),
            'has_local_password' => false,
            'role' => 'viewer',
            'is_active' => true,
            'email_verified_at' => now(),
            'google_id' => 'google-sub-123',
        ]);

        // Direct password update endpoint NEVER bypasses current_password when has_local_password is false
        $this->actingAs($oauthUser)
            ->put(route('profile.password'), [
                'current_password' => 'anything',
                'password' => 'newpass123',
                'password_confirmation' => 'newpass123',
            ])
            ->assertForbidden();

        // Request single-use setup link
        $this->actingAs($oauthUser)
            ->post(route('profile.password-setup.request'))
            ->assertRedirect();

        $capturedUrl = null;
        Notification::assertSentTo($oauthUser, OAuthPasswordSetupNotification::class, function ($notification) use ($oauthUser, &$capturedUrl) {
            $mail = $notification->toMail($oauthUser);
            $capturedUrl = $mail->viewData['actionUrl'] ?? null;

            return filled($capturedUrl);
        });

        $token = basename((string) parse_url((string) $capturedUrl, PHP_URL_PATH));
        $this->actingAs($oauthUser)->get(route('profile.password-setup.show', $token))->assertOk();

        // Complete single-use setup
        $this->actingAs($oauthUser)
            ->post(route('profile.password-setup.store'), [
                'token' => $token,
                'password' => 'LocalPass#2026',
                'password_confirmation' => 'LocalPass#2026',
            ])
            ->assertRedirect(route('profile'));

        $oauthUser->refresh();
        $this->assertTrue($oauthUser->has_local_password);
        $this->assertSame('google-sub-123', $oauthUser->google_id);
        $this->assertTrue(Hash::check('LocalPass#2026', $oauthUser->password));

        // Token cannot be reused
        $this->actingAs($oauthUser)
            ->get(route('profile.password-setup.show', $token))
            ->assertRedirect(route('profile'));
    }

    public function test_iss_p2_01_provenance_units_and_analytics_demo_exclusion(): void
    {
        $contrib = User::factory()->create(['role' => 'contributor', 'is_active' => true, 'email_verified_at' => now()]);
        $cat = Category::create(['name' => 'Economy', 'slug' => 'economy', 'is_active' => true]);
        $pctProduct = Product::create(['name' => 'GDP Growth Rate', 'slug' => 'gdp-growth-rate', 'category_id' => $cat->id, 'unit' => 'percent', 'is_active' => true]);
        $loc = Location::create(['name' => 'Mumbai', 'state' => 'Maharashtra', 'country' => 'India', 'slug' => 'mumbai']);

        $demo = MarketData::create([
            'user_id' => $contrib->id,
            'title' => 'Seeded Demo Macro',
            'product_id' => $pctProduct->id,
            'category_id' => $cat->id,
            'location_id' => $loc->id,
            'price' => 950.00,
            'demand_level' => 3,
            'supply_level' => 3,
            'data_date' => '2026-03-31',
            'status' => 'approved',
            'provenance_type' => 'demonstration',
        ]);

        $real = MarketData::create([
            'user_id' => $contrib->id,
            'title' => 'Real Macro Entry',
            'product_id' => $pctProduct->id,
            'category_id' => $cat->id,
            'location_id' => $loc->id,
            'price' => 7.20,
            'demand_level' => 4,
            'supply_level' => 3,
            'data_date' => '2026-12-10',
            'status' => 'approved',
            'provenance_type' => 'manual',
        ]);

        // Percentage unit renders '%' instead of '₹', and missing source renders honestly
        $this->assertSame('7.20%', $real->formatMeasurement($real->price));
        $this->assertSame('Source Unknown / Unspecified', $real->resolvedSourceLabel());

        $this->actingAs($contrib)
            ->get(route('market-data.show', $real))
            ->assertOk()
            ->assertSee('7.20%')
            ->assertSee('Manual / Contributor Entry')
            ->assertDontSee('₹7.20');

        // Analytics excludes demonstration rows by default unless include_demo=1
        $this->actingAs($contrib)
            ->get('/analytics/chart-data?type=price_trend&range=all')
            ->assertOk()
            ->assertJson(['data' => [7.20]]);

        $this->actingAs($contrib)
            ->get('/analytics/chart-data?type=price_trend&range=all&include_demo=1')
            ->assertOk()
            ->assertJsonCount(2, 'labels');

        // AI Tool excludes demonstration records by default
        $executor = app(AiToolExecutor::class);
        $structured = [];
        $aiSearch = $executor->execute('search_authorized_datasets', ['search' => 'Macro'], $contrib, $structured);
        $this->assertSame(1, $aiSearch['total_authorized_matches']);
        $this->assertSame($real->id, $aiSearch['datasets'][0]['id']);
        $this->assertSame('7.20%', $aiSearch['datasets'][0]['formatted_value']);
    }

    public function test_iss_p2_02_infosys_exchange_isolation_and_alert_labels(): void
    {
        $infyNse = MarketAsset::where('symbol', 'INFY.NSE')->firstOrFail();
        $infyBse = MarketAsset::where('symbol', 'INFY.BSE')->firstOrFail();
        $spx = MarketAsset::where('symbol', 'SPX')->firstOrFail();

        $this->assertSame('NSE', $infyNse->exchange);
        $this->assertSame('twelve_data', $infyNse->primary_provider);
        $this->assertNull($infyNse->fallback_provider);

        $this->assertSame('BSE', $infyBse->exchange);
        $this->assertSame('alpha_vantage', $infyBse->primary_provider);
        $this->assertNull($infyBse->fallback_provider);

        $user = User::factory()->create(['role' => 'viewer', 'is_active' => true, 'email_verified_at' => now()]);
        PriceAlert::create([
            'user_id' => $user->id,
            'market_asset_id' => $spx->id,
            'condition' => 'above',
            'target_price' => 500.00,
            'is_active' => true,
        ]);

        $quote = ExternalMarketQuote::create([
            'market_asset_id' => $spx->id,
            'provider_key' => 'twelve_data',
            'source_name' => 'Twelve Data',
            'price' => 706.86,
            'currency' => 'USD',
            'freshness_status' => 'delayed',
            'provider_timestamp' => now(),
            'retrieved_at' => now(),
            'is_latest' => true,
        ]);

        app(PriceAlertEvaluatorService::class)->evaluateForQuote($spx, $quote);

        $notif = UserNotification::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('Price Alert: SPY (S&P ETF Proxy)', $notif->title);
        $this->assertStringContainsString('SPY ETF Proxy', $notif->message);
    }

    public function test_iss_p2_04_and_p2_05_import_status_cascade_protection_xss_and_prod_licensing(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email_verified_at' => now()]);
        $contrib = User::factory()->create(['role' => 'contributor', 'is_active' => true, 'email_verified_at' => now()]);

        $cat = Category::create(['name' => 'Tech</script><script>alert(1)</script>', 'slug' => 'tech-xss', 'is_active' => true]);
        $prod = Product::create(['name' => 'Cloud Adoption', 'slug' => 'cloud-adoption', 'category_id' => $cat->id, 'unit' => 'percent', 'is_active' => true]);
        $loc = Location::create(['name' => 'Delhi', 'state' => 'Delhi', 'country' => 'India', 'slug' => 'delhi']);

        $dataset = MarketData::create([
            'user_id' => $contrib->id,
            'title' => 'Cloud Dataset',
            'product_id' => $prod->id,
            'category_id' => $cat->id,
            'location_id' => $loc->id,
            'price' => 45.50,
            'demand_level' => 3,
            'supply_level' => 3,
            'data_date' => '2026-12-01',
            'status' => 'approved',
        ]);

        // Contributor cannot submit target_status=approved on import
        $csv = UploadedFile::fake()->createWithContent('ok.csv', "product,location,price,demand_level,supply_level,data_date\nCloud Adoption,Delhi,50,3,3,2026-12-02\n");
        $this->actingAs($contrib)
            ->post('/market-data/import/preview', ['file' => $csv, 'target_status' => 'approved'])
            ->assertSessionHasErrors('target_status');

        $batch = ImportBatch::create([
            'user_id' => $contrib->id,
            'original_filename' => 'ok.csv',
            'file_path' => 'imports/ok.csv',
            'file_type' => 'csv',
            'total_rows' => 1,
            'status' => 'preview',
        ]);
        Storage::disk('local')->put('imports/ok.csv', "product,location,price,demand_level,supply_level,data_date\nCloud Adoption,Delhi,50,3,3,2026-12-02\n");

        $this->actingAs($contrib)
            ->post("/market-data/import/{$batch->id}/confirm", [
                'mapping' => ['product' => 0, 'location' => 1, 'price' => 2, 'demand_level' => 3, 'supply_level' => 4, 'data_date' => 5],
                'target_status' => 'approved',
            ])
            ->assertSessionHasErrors('target_status');

        // Admin delete blocked when linked datasets/products exist (never silently cascade-wipes records)
        $this->actingAs($admin)->delete(route('admin.categories.delete', $cat))->assertSessionHas('error');
        $this->actingAs($admin)->delete(route('admin.products.delete', $prod))->assertSessionHas('error');
        $this->actingAs($admin)->delete(route('admin.locations.delete', $loc))->assertSessionHas('error');
        $this->assertDatabaseHas('market_data', ['id' => $dataset->id]);

        // XSS payload inside category name is safely hex-encoded in analytics script context
        $analyticsRes = $this->actingAs($contrib)->get(route('analytics'));
        $analyticsRes->assertOk();
        $analyticsRes->assertDontSee('Tech</script><script>alert(1)</script>', false);

        // Production environment enforces fail-closed licensing on uncertain commercial feeds like CoinGecko
        $btc = MarketAsset::where('symbol', 'BTC-USD')->firstOrFail();
        $cgProvider = MarketProvider::where('provider_key', 'coingecko')->firstOrFail();
        $this->app->detectEnvironment(fn () => 'production');
        Config::set('markets.commercial_licenses_verified', false);
        Config::set('markets.production_allow_non_commercial_coingecko', false);

        $cgQuote = ExternalMarketQuote::create([
            'market_asset_id' => $btc->id,
            'provider_key' => 'coingecko',
            'price' => 99500.00,
            'currency' => 'USD',
            'source_name' => 'CoinGecko',
            'freshness_status' => 'delayed',
            'provider_timestamp' => now(),
            'retrieved_at' => now(),
            'is_latest' => true,
        ]);

        $this->assertFalse($cgProvider->allowsPublicDisplay());
        $this->assertFalse($cgProvider->allowsAiTransmission());
        $this->assertFalse($btc->canViewQuoteForUser($admin, $cgQuote));
    }
}
