<?php

namespace App\Notifications;

use App\Models\ExternalMarketQuote;
use App\Models\MarketAsset;
use App\Models\PriceAlert;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PriceAlertEmailNotification extends Notification
{
    public function __construct(
        private MarketAsset $asset,
        private PriceAlert $alert,
        private ExternalMarketQuote $quote,
    ) {
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $conditionLabel = $this->alert->condition === 'above' ? 'Rose above' : 'Dropped below';

        return (new MailMessage())
            ->subject("Price Alert Triggered: {$this->asset->symbol} — Market Databank")
            ->view('emails.price-alert', [
                'userName' => $notifiable->name ?? 'User',
                'recipientEmail' => $notifiable->email,
                'assetSymbol' => $this->asset->symbol,
                'assetName' => $this->asset->name,
                'conditionLabel' => $conditionLabel,
                'targetFormatted' => $this->asset->formatPrice($this->alert->target_price),
                'observedFormatted' => $this->asset->formatPrice((float) $this->quote->price),
                'freshnessLabel' => $this->quote->freshnessLabel(),
                'sourceName' => $this->quote->source_name,
                'observedAt' => ($this->quote->provider_timestamp ?? $this->quote->retrieved_at ?? now())->format('M d, Y H:i T'),
                'cooldownMinutes' => $this->alert->cooldown_minutes,
                'actionUrl' => route('markets.show', $this->asset->symbol),
            ]);
    }
}
