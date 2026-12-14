<?php

namespace App\Services\Markets;

use App\Models\ExternalMarketQuote;
use App\Models\MarketAsset;
use App\Models\PriceAlert;
use App\Models\UserNotification;
use App\Notifications\PriceAlertEmailNotification;
use Illuminate\Support\Facades\Log;

class PriceAlertEvaluatorService
{
    public function evaluateForQuote(MarketAsset $asset, ExternalMarketQuote $quote): int
    {
        if (!$quote->isSufficientlyFreshForAlerts() || $quote->price === null) {
            return 0;
        }

        $price = (float) $quote->price;
        $alerts = PriceAlert::query()
            ->where('market_asset_id', $asset->id)
            ->where('is_active', true)
            ->with('user')
            ->get();

        $triggered = 0;

        foreach ($alerts as $alert) {
            if (!$alert->user || !$alert->user->is_active || !$asset->canViewQuoteForUser($alert->user, $quote)) {
                continue;
            }

            if (!$alert->matchesQuote($price) || $alert->isInCooldown()) {
                continue;
            }

            $directionText = $alert->condition === 'above' ? 'rose above' : 'dropped below';
            $formattedPrice = $asset->formatPrice($price);
            $formattedTarget = $asset->formatPrice($alert->target_price);
            $tickerLabel = $asset->shortTickerSymbol();
            $displayLabel = $asset->displayTickerLabel();

            UserNotification::create([
                'user_id' => $alert->user_id,
                'title' => "Price Alert: {$tickerLabel}",
                'message' => "{$displayLabel} {$directionText} your target {$formattedTarget} — latest price {$formattedPrice} ({$quote->freshnessLabel()} via {$quote->source_name}).",
                'type' => 'price_alert',
                'link' => route('markets.show', $asset->symbol, false),
                'is_read' => false,
            ]);

            // Optional email alert only with explicit user opt-in and verified mailbox.
            if ($alert->notify_email && $alert->user->hasVerifiedEmail()) {
                try {
                    $alert->user->notify(new PriceAlertEmailNotification($asset, $alert, $quote));
                } catch (\Throwable $e) {
                    Log::warning('Price alert email delivery failed safely.', [
                        'alert_id' => $alert->id,
                        'exception' => class_basename($e),
                    ]);
                }
            }

            $alert->forceFill([
                'last_triggered_at' => now(),
                'trigger_count' => $alert->trigger_count + 1,
            ])->save();

            $triggered++;
        }

        return $triggered;
    }
}
