<?php

namespace Tests\Feature;

use App\Mail\SmtpTestMail;
use App\Models\ExternalMarketQuote;
use App\Models\MarketAsset;
use App\Models\PriceAlert;
use App\Models\User;
use App\Notifications\PriceAlertEmailNotification;
use App\Services\Markets\PriceAlertEvaluatorService;
use Database\Seeders\MarketCatalogueSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailSmtpAndNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_branded_verification_and_reset_templates_render_with_security_notices(): void
    {
        $user = User::factory()->create([
            'name' => 'Template Checker',
            'email' => 'checker@example.com',
        ]);

        $verifyHtml = (string) (new VerifyEmail())->toMail($user)->render();
        $this->assertStringContainsString('Market Databank', $verifyHtml);
        $this->assertStringContainsString('Verify Email Address', $verifyHtml);
        $this->assertStringContainsString('60 minutes', $verifyHtml);
        $this->assertStringContainsString('Security Notice:', $verifyHtml);

        $resetHtml = (string) (new ResetPassword('sample-token-123'))->toMail($user)->render();
        $this->assertStringContainsString('Market Databank', $resetHtml);
        $this->assertStringContainsString('Reset Password', $resetHtml);
        $this->assertStringContainsString('single-use', $resetHtml);
        $this->assertStringContainsString('Security Notice:', $resetHtml);

        $smtpHtml = (new SmtpTestMail('checker@example.com', 'smtp.gmail.com', 587, now()->toIso8601String()))->render();
        $this->assertStringContainsString('Gmail SMTP Delivery Verified', $smtpHtml);
        $this->assertStringContainsString('smtp.gmail.com:587', $smtpHtml);
    }

    public function test_forgot_password_prevents_email_enumeration_and_rejects_invalid_or_expired_tokens(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'email' => 'realuser@example.com',
            'password' => Hash::make('original-pass-123'),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        // Uniform response for both registered and non-existent email prevents enumeration
        $expectedStatus = 'If an account matches that email address, a password reset link has been sent.';
        $this->post('/forgot-password', ['email' => 'realuser@example.com'])
            ->assertSessionHas('status', $expectedStatus);
        $this->post('/forgot-password', ['email' => 'nobody@example.com'])
            ->assertSessionHas('status', $expectedStatus);

        Notification::assertSentToTimes($user, ResetPassword::class, 1);

        // Invalid token must fail cleanly without changing password
        $this->post('/reset-password', [
            'token' => 'invalid-reset-token',
            'email' => 'realuser@example.com',
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('original-pass-123', $user->fresh()->password));

        // Expired token (>60m) must fail
        $expiredToken = Password::createToken($user);
        DB::table('password_reset_tokens')->where('email', $user->email)->update([
            'created_at' => now()->subMinutes(65),
        ]);

        $this->post('/reset-password', [
            'token' => $expiredToken,
            'email' => $user->email,
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('original-pass-123', $user->fresh()->password));
    }

    public function test_smtp_failures_handle_gracefully_and_google_verified_users_skip_verify_gate(): void
    {
        // Google-authenticated user already verified bypasses verification notice
        $googleUser = User::factory()->create([
            'role' => 'viewer',
            'is_active' => true,
            'google_id' => 'goog-999',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($googleUser)
            ->get(route('verification.notice'))
            ->assertRedirect(route('dashboard'));

        auth()->logout();

        // Simulate mailer/notification transport failure cleanly on guest forgot-password
        $dispatcher = \Mockery::mock(\Illuminate\Contracts\Notifications\Dispatcher::class);
        $dispatcher->shouldReceive('send')->once()->andThrow(new \RuntimeException('SMTP connection refused'));
        $this->app->instance(\Illuminate\Contracts\Notifications\Dispatcher::class, $dispatcher);

        $res = $this->post('/forgot-password', ['email' => $googleUser->email]);
        $res->assertSessionHasErrors('email');
        $this->assertStringNotContainsString('SMTP connection refused', session('errors')->first('email'));

        // Expired signed verification URL rejects cleanly
        $unverified = User::factory()->create(['email_verified_at' => null, 'is_active' => true]);
        $expiredVerify = URL::temporarySignedRoute(
            'verification.verify',
            now()->subMinutes(5),
            ['id' => $unverified->id, 'hash' => sha1($unverified->email)]
        );
        $this->actingAs($unverified)
            ->get($expiredVerify)
            ->assertRedirect(route('verification.notice'))
            ->assertSessionHasErrors('verification');
        $this->assertFalse($unverified->fresh()->hasVerifiedEmail());
    }

    public function test_price_alert_email_sends_only_with_explicit_verified_opt_in_and_respects_cooldown(): void
    {
        Notification::fake();
        (new MarketCatalogueSeeder())->run();

        $asset = MarketAsset::where('symbol', 'BTC-USD')->firstOrFail();
        $verified = User::factory()->create(['role' => 'viewer', 'is_active' => true, 'email_verified_at' => now()]);
        $unverified = User::factory()->create(['role' => 'viewer', 'is_active' => true, 'email_verified_at' => null]);

        // Unverified user is blocked by verified middleware before reaching alerts.store
        $this->actingAs($unverified)
            ->post(route('alerts.store'), [
                'market_asset_id' => $asset->id,
                'condition' => 'above',
                'target_price' => 50000,
                'notify_email' => '1',
            ])
            ->assertRedirect(route('verification.notice'));

        // Evaluator never emails unverified users even if an alert row had notify_email=true
        $unverifiedAlert = PriceAlert::create([
            'user_id' => $unverified->id,
            'market_asset_id' => $asset->id,
            'condition' => 'above',
            'target_price' => 50000,
            'cooldown_minutes' => 60,
            'is_active' => true,
            'notify_email' => true,
        ]);

        // Default alert (notify_email omitted) stores false -> sends in-app only
        $this->actingAs($verified)->post(route('alerts.store'), [
            'market_asset_id' => $asset->id,
            'condition' => 'above',
            'target_price' => 50000,
        ])->assertRedirect();

        $inAppOnly = PriceAlert::where('user_id', $verified->id)->firstOrFail();
        $this->assertFalse($inAppOnly->notify_email);

        $freshQuote = ExternalMarketQuote::create([
            'market_asset_id' => $asset->id,
            'provider_key' => 'binance_public',
            'price' => 95000,
            'currency' => 'USD',
            'source_name' => 'Binance Public',
            'freshness_status' => 'real_time',
            'provider_timestamp' => now(),
            'retrieved_at' => now(),
            'is_latest' => true,
        ]);

        app(PriceAlertEvaluatorService::class)->evaluateForQuote($asset, $freshQuote);
        Notification::assertNothingSent();

        $unverifiedAlert->delete();

        // Explicit opt-in alert sends branded email once and suppresses spam during cooldown
        $this->actingAs($verified)->post(route('alerts.store'), [
            'market_asset_id' => $asset->id,
            'condition' => 'above',
            'target_price' => 60000,
            'notify_email' => '1',
            'cooldown_minutes' => 60,
        ])->assertRedirect();

        $evaluator = app(PriceAlertEvaluatorService::class);
        $evaluator->evaluateForQuote($asset, $freshQuote);
        Notification::assertSentToTimes($verified, PriceAlertEmailNotification::class, 1);

        // Second evaluation within cooldown must not spam another email
        $evaluator->evaluateForQuote($asset, $freshQuote);
        Notification::assertSentToTimes($verified, PriceAlertEmailNotification::class, 1);
    }

    public function test_verification_resend_and_password_reset_enforce_rate_limits(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email_verified_at' => null, 'is_active' => true]);

        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($user)->post(route('verification.send'))->assertRedirect();
        }
        $this->actingAs($user)->post(route('verification.send'))->assertStatus(429);

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('password.email'), ['email' => 'ratecheck@example.com'])->assertRedirect();
        }
        $this->post(route('password.email'), ['email' => 'ratecheck@example.com'])->assertStatus(429);
    }
}
