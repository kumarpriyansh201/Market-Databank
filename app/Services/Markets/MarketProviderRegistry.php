<?php

namespace App\Services\Markets;

use App\Contracts\MarketFeedProviderInterface;
use App\Services\Markets\Providers\AlphaVantageProvider;
use App\Services\Markets\Providers\BinancePublicProvider;
use App\Services\Markets\Providers\CoinGeckoProvider;
use App\Services\Markets\Providers\DataGovInMandiProvider;
use App\Services\Markets\Providers\EcbReferenceProvider;
use App\Services\Markets\Providers\FinnhubProvider;
use App\Services\Markets\Providers\FrankfurterProvider;
use App\Services\Markets\Providers\GoldApiProvider;
use App\Services\Markets\Providers\TwelveDataProvider;

class MarketProviderRegistry
{
    /** @var array<string, MarketFeedProviderInterface> */
    private array $providers = [];

    public function __construct(
        FrankfurterProvider $frankfurter,
        BinancePublicProvider $binancePublic,
        CoinGeckoProvider $coinGecko,
        GoldApiProvider $goldApi,
        FinnhubProvider $finnhub,
        TwelveDataProvider $twelveData,
        AlphaVantageProvider $alphaVantage,
        DataGovInMandiProvider $dataGovIn,
        EcbReferenceProvider $ecbReference,
    ) {
        foreach ([
            $frankfurter,
            $binancePublic,
            $coinGecko,
            $goldApi,
            $finnhub,
            $twelveData,
            $alphaVantage,
            $dataGovIn,
            $ecbReference,
        ] as $provider) {
            $this->providers[$provider->providerKey()] = $provider;
        }
    }

    public function get(string $providerKey): ?MarketFeedProviderInterface
    {
        return $this->providers[$providerKey] ?? null;
    }

    /**
     * @return array<string, MarketFeedProviderInterface>
     */
    public function all(): array
    {
        return $this->providers;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function capabilitiesMatrix(): array
    {
        $matrix = [];
        foreach ($this->providers as $key => $provider) {
            $matrix[$key] = $provider->capabilities();
        }

        return $matrix;
    }
}
