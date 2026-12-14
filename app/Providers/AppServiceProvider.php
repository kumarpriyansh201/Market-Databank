<?php

namespace App\Providers;

use App\Models\AiConversation;
use App\Models\Comment;
use App\Models\DatasetReview;
use App\Models\MarketData;
use App\Models\MarketWatchlist;
use App\Models\PriceAlert;
use App\Models\Report;
use App\Policies\AiConversationPolicy;
use App\Policies\CommentPolicy;
use App\Policies\DatasetReviewPolicy;
use App\Policies\MarketDataPolicy;
use App\Policies\MarketWatchlistPolicy;
use App\Policies\PriceAlertPolicy;
use App\Policies\ReportPolicy;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(
            \App\Contracts\MarketIntelligenceContextInterface::class,
            \App\Services\Markets\MarketIntelligenceContextService::class
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        Blade::directive('cspNonce', function () {
            return "<?php echo e(\\Illuminate\\Support\\Facades\\Vite::cspNonce() ?? ''); ?>";
        });

        Gate::policy(MarketData::class, MarketDataPolicy::class);
        Gate::policy(Report::class, ReportPolicy::class);
        Gate::policy(Comment::class, CommentPolicy::class);
        Gate::policy(DatasetReview::class, DatasetReviewPolicy::class);
        Gate::policy(MarketWatchlist::class, MarketWatchlistPolicy::class);
        Gate::policy(PriceAlert::class, PriceAlertPolicy::class);
        Gate::policy(AiConversation::class, AiConversationPolicy::class);

        VerifyEmail::toMailUsing(function (object $notifiable, string $verificationUrl) {
            $expireMinutes = (int) config('auth.verification.expire', 60);

            return (new MailMessage())
                ->subject('Verify Your Email Address — Market Databank')
                ->view('emails.verify-email', [
                    'userName' => $notifiable->name ?? 'User',
                    'recipientEmail' => method_exists($notifiable, 'getEmailForVerification') ? $notifiable->getEmailForVerification() : ($notifiable->email ?? ''),
                    'actionUrl' => $verificationUrl,
                    'expireMinutes' => $expireMinutes,
                ]);
        });

        ResetPassword::toMailUsing(function (object $notifiable, string $token) {
            $email = method_exists($notifiable, 'getEmailForPasswordReset')
                ? $notifiable->getEmailForPasswordReset()
                : ($notifiable->email ?? '');
            $resetUrl = url(route('password.reset', [
                'token' => $token,
                'email' => $email,
            ], false));
            $expireMinutes = (int) config('auth.passwords.' . config('auth.defaults.passwords', 'users') . '.expire', 60);

            return (new MailMessage())
                ->subject('Reset Your Password — Market Databank')
                ->view('emails.reset-password', [
                    'userName' => $notifiable->name ?? 'User',
                    'recipientEmail' => $email,
                    'actionUrl' => $resetUrl,
                    'expireMinutes' => $expireMinutes,
                ]);
        });

        RateLimiter::for('auth-login', function (Request $request) {
            $email = Str::lower((string) $request->input('email', ''));

            return Limit::perMinute(5)->by($email . '|' . $request->ip());
        });

        RateLimiter::for('auth-register', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        RateLimiter::for('auth-oauth', function (Request $request) {
            return Limit::perMinute(20)->by($request->ip());
        });

        RateLimiter::for('auth-password', function (Request $request) {
            $email = Str::lower((string) $request->input('email', ''));

            return Limit::perMinute(5)->by($email . '|' . $request->ip());
        });

        RateLimiter::for('market-sync', function (Request $request) {
            return Limit::perMinute(6)->by('admin-sync|' . ($request->user()?->id ?? $request->ip()));
        });

        RateLimiter::for('ai-chat', function (Request $request) {
            $max = max(1, (int) config('ai.rate_limit_per_minute', 10));

            return Limit::perMinute($max)->by('ai-chat|' . ($request->user()?->id ?? $request->ip()));
        });
    }
}
