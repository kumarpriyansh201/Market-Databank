<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\AiConfigController;
use App\Http\Controllers\Admin\MarketProviderController;
use App\Http\Controllers\AiAssistantController;
use App\Http\Controllers\AiPrivacyConsentController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DatasetReviewController;
use App\Http\Controllers\AgricultureMandiController;
use App\Http\Controllers\MarketController;
use App\Http\Controllers\MarketDataController;
use App\Http\Controllers\MarketDataImportController;
use App\Http\Controllers\MarketNewsController;
use App\Http\Controllers\PriceAlertController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\WatchlistController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

// ── Public Pages ──
Route::get('/', function () {
    // Keep the landing page available even when tables are not migrated yet (e.g., fresh test DB).
    $stats = [
        'products' => Schema::hasTable('products') ? \App\Models\Product::count() : 0,
        'data_points' => Schema::hasTable('market_data') ? \App\Models\MarketData::approved()->count() : 0,
        'real_data_points' => Schema::hasTable('market_data') ? \App\Models\MarketData::approved()->excludingDemonstration()->count() : 0,
        'demo_data_points' => Schema::hasTable('market_data') ? \App\Models\MarketData::approved()->demonstration()->count() : 0,
        'mandi_records' => Schema::hasTable('mandi_prices') ? \App\Models\MandiPrice::count() : 0,
        'locations' => Schema::hasTable('locations') ? \App\Models\Location::count() : 0,
        'users' => Schema::hasTable('users') ? \App\Models\User::count() : 0,
    ];

    $tickerQuotes = Schema::hasTable('market_assets') && Schema::hasTable('external_market_quotes')
        ? \App\Models\MarketAsset::query()
            ->where('is_active', true)
            ->where('is_benchmark', true)
            ->with('latestQuote')
            ->get()
            ->filter(fn ($a) => $a->latestQuote && $a->latestQuote->price !== null && $a->canViewQuoteForUser(auth()->user(), $a->latestQuote))
            ->take(6)
            ->values()
        : collect();

    return view('welcome', compact('stats', 'tickerQuotes'));
})->name('home');

Route::get('/about', function () {
    $stats = [
        'products' => Schema::hasTable('products') ? \App\Models\Product::count() : 0,
        'data_points' => Schema::hasTable('market_data') ? \App\Models\MarketData::approved()->count() : 0,
        'real_data_points' => Schema::hasTable('market_data') ? \App\Models\MarketData::approved()->excludingDemonstration()->count() : 0,
        'demo_data_points' => Schema::hasTable('market_data') ? \App\Models\MarketData::approved()->demonstration()->count() : 0,
        'mandi_records' => Schema::hasTable('mandi_prices') ? \App\Models\MandiPrice::count() : 0,
        'locations' => Schema::hasTable('locations') ? \App\Models\Location::count() : 0,
        'users' => Schema::hasTable('users') ? \App\Models\User::count() : 0,
    ];

    return view('about', compact('stats'));
})->name('about');

Route::view('/privacy', 'legal.privacy')->name('privacy');
Route::view('/terms', 'legal.terms')->name('terms');

// ── Public Live Markets & Market News (Anonymous + Authenticated) ──
Route::get('/markets', [MarketController::class, 'index'])->name('markets.index');
Route::get('/markets/agriculture', [AgricultureMandiController::class, 'index'])->name('markets.agriculture');
Route::get('/markets/agriculture/history', [AgricultureMandiController::class, 'historyJson'])->name('markets.agriculture.history');
Route::get('/markets/ticker-data', [MarketController::class, 'tickerData'])->name('markets.ticker-data');
Route::get('/markets/compare-data', [MarketController::class, 'compareData'])->name('markets.compare-data');
Route::get('/markets/{symbol}/history', [MarketController::class, 'historyJson'])->name('markets.history');
Route::get('/markets/{symbol}', [MarketController::class, 'show'])->name('markets.show');
Route::get('/news', [MarketNewsController::class, 'index'])->name('news.index');

// ── Auth ──
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth-login');
    Route::get('/admin/login', [AuthController::class, 'showAdminLogin'])->name('admin.login');
    Route::post('/admin/login', [AuthController::class, 'adminLogin'])->name('admin.login.submit')->middleware('throttle:auth-login');
    Route::get('/auth/google/redirect', [AuthController::class, 'redirectToGoogle'])
        ->middleware('throttle:auth-oauth')
        ->name('auth.google.redirect');
    Route::get('/auth/google/callback', [AuthController::class, 'handleGoogleCallback'])
        ->middleware('throttle:auth-oauth')
        ->name('auth.google.callback');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware(['throttle:auth-register', 'hosted-demo-feature:email_enabled']);

    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])
        ->name('password.email')->middleware(['throttle:auth-password', 'hosted-demo-feature:email_enabled']);
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])
        ->name('password.update')->middleware(['throttle:auth-password', 'hosted-demo-feature:email_enabled']);
});

// Email Verification Routes
Route::middleware('auth')->group(function () {
    Route::get('/email/verify', [AuthController::class, 'showVerificationNotice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');
    Route::post('/email/verification-notification', [AuthController::class, 'resendVerificationEmail'])
        ->middleware('throttle:6,1')
        ->middleware('hosted-demo-feature:email_enabled')
        ->name('verification.send');

    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
});

// ── Authenticated & Verified Routes ──
Route::middleware(['auth', 'verified'])->group(function () {
    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Market Data (view/search/download/export for all verified authenticated roles)
    Route::get('/market-data', [MarketDataController::class, 'index'])->name('market-data.index');
    Route::get('/market-data/export/{format}', [MarketDataController::class, 'export'])
        ->whereIn('format', ['csv', 'xlsx'])
        ->name('market-data.export');
    Route::get('/market-data/{marketData}', [MarketDataController::class, 'show'])->whereNumber('marketData')->name('market-data.show');
    Route::get('/market-data/{marketData}/download', [MarketDataController::class, 'download'])->whereNumber('marketData')->name('market-data.download');

    // Viewer routes
    Route::middleware('isUser')->group(function () {
        Route::get('/saved-datasets', [MarketDataController::class, 'saved'])->name('saved-datasets.index');
        Route::post('/market-data/{marketData}/save', [MarketDataController::class, 'toggleSave'])->whereNumber('marketData')->name('market-data.save');
    });

    // Contributor routes
    Route::middleware('isContributor')->group(function () {
        Route::get('/my-datasets', [MarketDataController::class, 'mine'])->name('market-data.mine');

        Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics');
        Route::get('/analytics/chart-data', [AnalyticsController::class, 'chartData'])->name('analytics.chart-data');
    });

    // Dataset management & bulk import routes (admin + contributor)
    Route::middleware('role:admin,contributor')->group(function () {
        Route::get('/market-data/create', [MarketDataController::class, 'create'])->name('market-data.create');
        Route::post('/market-data', [MarketDataController::class, 'store'])->name('market-data.store');
        Route::get('/market-data/{marketData}/edit', [MarketDataController::class, 'edit'])->whereNumber('marketData')->name('market-data.edit');
        Route::put('/market-data/{marketData}', [MarketDataController::class, 'update'])->whereNumber('marketData')->name('market-data.update');
        Route::post('/market-data/{marketData}/submit', [MarketDataController::class, 'submit'])->whereNumber('marketData')->name('market-data.submit');
        Route::delete('/market-data/{marketData}', [MarketDataController::class, 'destroy'])->whereNumber('marketData')->name('market-data.destroy');

        // Bulk CSV/XLSX import
        Route::middleware('hosted-demo-feature:uploads_enabled')->group(function () {
            Route::get('/market-data/import', [MarketDataImportController::class, 'create'])->name('market-data.import');
            Route::get('/market-data/import/template', [MarketDataImportController::class, 'downloadTemplate'])->name('market-data.import.template');
            Route::post('/market-data/import/preview', [MarketDataImportController::class, 'preview'])->name('market-data.import.preview');
            Route::post('/market-data/import/{batch}/remap', [MarketDataImportController::class, 'remapPreview'])->whereNumber('batch')->name('market-data.import.remap');
            Route::post('/market-data/import/{batch}/confirm', [MarketDataImportController::class, 'confirm'])->whereNumber('batch')->name('market-data.import.confirm');
        });
    });

    // Reports
    Route::get('/reports/export/csv', [ReportController::class, 'exportCsv'])->name('reports.export.csv');
    Route::get('/reports/export/pdf', [ReportController::class, 'exportPdf'])->name('reports.export.pdf');
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/{report}/view', [ReportController::class, 'view'])->whereNumber('report')->name('reports.view');
    Route::get('/reports/{report}/download', [ReportController::class, 'download'])->whereNumber('report')->name('reports.download');

    Route::middleware('role:admin,contributor')->group(function () {
        Route::get('/reports/create', [ReportController::class, 'create'])->name('reports.create');
        Route::post('/reports', [ReportController::class, 'store'])->name('reports.store');
        Route::delete('/reports/{report}', [ReportController::class, 'destroy'])->whereNumber('report')->name('reports.destroy');

        // Report file uploads
        Route::middleware('hosted-demo-feature:uploads_enabled')->group(function () {
            Route::get('/reports/upload/create', [ReportController::class, 'createUpload'])->name('reports.upload.create');
            Route::post('/reports/upload', [ReportController::class, 'storeUpload'])->name('reports.upload.store');
            Route::get('/reports/my-uploads', [ReportController::class, 'myUploads'])->name('reports.myUploads');
            Route::get('/reports/upload/{report}/download', [ReportController::class, 'downloadUpload'])->whereNumber('report')->name('reports.upload.download');
            Route::delete('/reports/upload/{report}', [ReportController::class, 'destroyUpload'])->whereNumber('report')->name('reports.upload.destroy');
        });
    });

    // Admin report approval routes
    Route::middleware('role:admin')->group(function () {
        Route::get('/reports/pending', [ReportController::class, 'pending'])->name('reports.pending');
        Route::post('/reports/{report}/approve', [ReportController::class, 'approve'])->whereNumber('report')->name('reports.approve');
        Route::post('/reports/{report}/reject', [ReportController::class, 'reject'])->whereNumber('report')->name('reports.reject');
    });

    // Profile
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
    Route::post('/profile/password-setup/request', [ProfileController::class, 'requestPasswordSetup'])
        ->middleware('throttle:auth-password')
        ->middleware('hosted-demo-feature:email_enabled')
        ->name('profile.password-setup.request');
    Route::get('/profile/password-setup/{token}', [ProfileController::class, 'showPasswordSetup'])
        ->name('profile.password-setup.show');
    Route::post('/profile/password-setup', [ProfileController::class, 'storePasswordSetup'])
        ->middleware('throttle:auth-password')
        ->middleware('hosted-demo-feature:email_enabled')
        ->name('profile.password-setup.store');

    // Notifications
    Route::get('/notifications', [ProfileController::class, 'notifications'])->name('notifications');
    Route::post('/notifications/{notification}/read', [ProfileController::class, 'markNotificationRead'])->whereNumber('notification')->name('notifications.read');
    Route::post('/notifications/mark-all-read', [ProfileController::class, 'markAllRead'])->name('notifications.mark-all-read');

    // Comments & Dataset Reviews
    Route::post('/market-data/{marketData}/comments', [CommentController::class, 'store'])->whereNumber('marketData')->name('comments.store');
    Route::delete('/comments/{comment}', [CommentController::class, 'destroy'])->whereNumber('comment')->name('comments.destroy');

    Route::post('/market-data/{marketData}/reviews', [DatasetReviewController::class, 'store'])->whereNumber('marketData')->name('reviews.store');
    Route::put('/reviews/{review}', [DatasetReviewController::class, 'update'])->whereNumber('review')->name('reviews.update');
    Route::delete('/reviews/{review}', [DatasetReviewController::class, 'destroy'])->whereNumber('review')->name('reviews.destroy');
    Route::post('/reviews/{review}/moderate', [DatasetReviewController::class, 'moderate'])
        ->middleware('role:admin')
        ->whereNumber('review')
        ->name('reviews.moderate');

    // Market Dataset Generation & Licensing-Gated Exports
    Route::get('/markets/agriculture/export/{format}', [AgricultureMandiController::class, 'export'])
        ->whereIn('format', ['csv', 'xlsx'])
        ->name('markets.agriculture.export');
    Route::post('/markets/agriculture/save-dataset', [AgricultureMandiController::class, 'saveDataset'])
        ->middleware('role:admin,contributor')
        ->name('markets.agriculture.save-dataset');
    Route::get('/markets/{symbol}/export/{format}', [MarketController::class, 'exportDataset'])
        ->whereIn('format', ['csv', 'xlsx'])
        ->name('markets.export');
    Route::post('/markets/{symbol}/save-dataset', [MarketController::class, 'saveToDatabank'])
        ->middleware('role:admin,contributor')
        ->name('markets.save-dataset');

    // Personal Watchlist
    Route::get('/watchlist', [WatchlistController::class, 'index'])->name('watchlist.index');
    Route::post('/watchlist', [WatchlistController::class, 'store'])->name('watchlist.store');
    Route::post('/watchlist/{asset}/toggle', [WatchlistController::class, 'toggle'])->whereNumber('asset')->name('watchlist.toggle');
    Route::delete('/watchlist/{watchlist}', [WatchlistController::class, 'destroy'])->whereNumber('watchlist')->name('watchlist.destroy');

    // Price Alerts
    Route::get('/alerts', [PriceAlertController::class, 'index'])->name('alerts.index');
    Route::post('/alerts', [PriceAlertController::class, 'store'])->name('alerts.store');
    Route::patch('/alerts/{alert}/toggle', [PriceAlertController::class, 'toggle'])->whereNumber('alert')->name('alerts.toggle');
    Route::delete('/alerts/{alert}', [PriceAlertController::class, 'destroy'])->whereNumber('alert')->name('alerts.destroy');

    // Market AI Assistant
    Route::post('/ai-assistant/privacy-consent', [AiPrivacyConsentController::class, 'store'])->name('ai.consent.store');
    Route::delete('/ai-assistant/privacy-consent', [AiPrivacyConsentController::class, 'destroy'])->name('ai.consent.destroy');
    Route::get('/ai-assistant', [AiAssistantController::class, 'index'])->name('ai.index');
    Route::post('/ai-assistant/conversations', [AiAssistantController::class, 'storeConversation'])->name('ai.conversations.store');
    Route::get('/ai-assistant/conversations/{conversation}', [AiAssistantController::class, 'showConversation'])->whereNumber('conversation')->name('ai.conversations.show');
    Route::patch('/ai-assistant/conversations/{conversation}', [AiAssistantController::class, 'renameConversation'])->whereNumber('conversation')->name('ai.conversations.rename');
    Route::delete('/ai-assistant/conversations/{conversation}', [AiAssistantController::class, 'destroyConversation'])->whereNumber('conversation')->name('ai.conversations.destroy');
    Route::post('/ai-assistant/conversations/{conversation}/messages', [AiAssistantController::class, 'sendMessage'])
        ->middleware('throttle:ai-chat')
        ->whereNumber('conversation')
        ->name('ai.messages.store');
    Route::post('/ai-assistant/conversations/{conversation}/regenerate', [AiAssistantController::class, 'regenerate'])
        ->middleware('throttle:ai-chat')
        ->whereNumber('conversation')
        ->name('ai.messages.regenerate');
    Route::post('/ai-assistant/analyze-dataset', [AiAssistantController::class, 'analyzeDataset'])->name('ai.analyze-dataset');
});

// ── Admin Routes ──
Route::middleware(['auth', 'verified', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/users', [AdminController::class, 'users'])->name('users');
    Route::get('/users/{user}/edit', [AdminController::class, 'editUser'])->whereNumber('user')->name('users.edit');
    Route::put('/users/{user}', [AdminController::class, 'updateUser'])->whereNumber('user')->name('users.update');
    Route::delete('/users/{user}', [AdminController::class, 'deleteUser'])->whereNumber('user')->name('users.delete');

    Route::get('/approvals', [AdminController::class, 'approvals'])->name('approvals');
    Route::post('/approvals/{marketData}/approve', [AdminController::class, 'approve'])->whereNumber('marketData')->name('approvals.approve');
    Route::post('/approvals/{marketData}/reject', [AdminController::class, 'reject'])->whereNumber('marketData')->name('approvals.reject');

    Route::get('/categories', [AdminController::class, 'categories'])->name('categories');
    Route::post('/categories', [AdminController::class, 'storeCategory'])->name('categories.store');
    Route::put('/categories/{category}', [AdminController::class, 'updateCategory'])->whereNumber('category')->name('categories.update');
    Route::delete('/categories/{category}', [AdminController::class, 'deleteCategory'])->whereNumber('category')->name('categories.delete');

    Route::get('/products', [AdminController::class, 'products'])->name('products');
    Route::post('/products', [AdminController::class, 'storeProduct'])->name('products.store');
    Route::put('/products/{product}', [AdminController::class, 'updateProduct'])->whereNumber('product')->name('products.update');
    Route::delete('/products/{product}', [AdminController::class, 'deleteProduct'])->whereNumber('product')->name('products.delete');

    Route::get('/locations', [AdminController::class, 'locations'])->name('locations');
    Route::post('/locations', [AdminController::class, 'storeLocation'])->name('locations.store');
    Route::put('/locations/{location}', [AdminController::class, 'updateLocation'])->whereNumber('location')->name('locations.update');
    Route::delete('/locations/{location}', [AdminController::class, 'deleteLocation'])->whereNumber('location')->name('locations.delete');

    Route::get('/audit-logs', [AdminController::class, 'auditLogs'])->name('audit-logs');

    Route::get('/providers', [MarketProviderController::class, 'index'])->name('providers');
    Route::post('/providers/{provider}/toggle', [MarketProviderController::class, 'toggle'])->whereNumber('provider')->name('providers.toggle');
    Route::post('/providers/{provider}/sync', [MarketProviderController::class, 'sync'])
        ->middleware('throttle:market-sync')
        ->whereNumber('provider')
        ->name('providers.sync');

    Route::get('/ai', [AiConfigController::class, 'index'])->name('ai');
    Route::post('/ai/{providerStatus}/toggle', [AiConfigController::class, 'toggle'])->whereNumber('providerStatus')->name('ai.toggle');
});
