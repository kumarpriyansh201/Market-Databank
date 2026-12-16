<?php

namespace Database\Seeders;

use App\Models\MarketAsset;
use App\Models\MarketProvider;
use Illuminate\Database\Seeder;

class MarketCatalogueSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedProviders();
        $this->seedAssets();
    }

    public function seedProviders(): void
    {
        foreach (config('markets.providers', []) as $key => $spec) {
            MarketProvider::query()->updateOrCreate(
                ['provider_key' => $key],
                [
                    'name' => $spec['name'],
                    'requires_key' => (bool) ($spec['requires_key'] ?? false),
                    'supported_categories' => $spec['categories'] ?? [],
                    'refresh_interval_minutes' => (int) ($spec['refresh_interval_minutes'] ?? 15),
                    'export_permitted' => (bool) ($spec['export_permitted'] ?? false),
                    'attribution_text' => $spec['attribution_text'] ?? null,
                    'metadata' => [
                        'key_env' => $spec['key_env'] ?? null,
                        'rate_limit_per_minute' => $spec['rate_limit_per_minute'] ?? null,
                        'freshness_classification' => $spec['freshness_classification'] ?? 'latest_available',
                        'supports_history' => (bool) ($spec['supports_history'] ?? false),
                        'supported_ranges' => $spec['supported_ranges'] ?? [],
                        'terms_summary' => $spec['terms_summary'] ?? null,
                        'registration_url' => $spec['registration_url'] ?? null,
                        'attribution_url' => $spec['attribution_url'] ?? null,
                        'license_url' => $spec['license_url'] ?? null,
                        'license_label' => $spec['license_label'] ?? null,
                    ],
                ]
            );
        }
    }

    public function seedAssets(): void
    {
        $assets = [
            // Indian Equities & Indices (Honest availability on Twelve Data Basic plan)
            ['symbol' => 'NIFTY50', 'provider_symbol' => 'NSEI', 'name' => 'NIFTY 50 Index', 'category' => 'indian_equity', 'instrument_type' => 'index', 'exchange' => 'NSE', 'currency' => 'INR', 'unit' => 'pts', 'primary_provider' => 'twelve_data', 'fallback_provider' => null, 'precision' => 2, 'is_benchmark' => true, 'metadata' => ['twelve_data_status' => 'unavailable', 'status_note' => 'Unavailable on Twelve Data Basic plan (requires licensed NSE index feed).']],
            ['symbol' => 'SENSEX', 'provider_symbol' => 'BSESN', 'name' => 'BSE SENSEX Index', 'category' => 'indian_equity', 'instrument_type' => 'index', 'exchange' => 'BSE', 'currency' => 'INR', 'unit' => 'pts', 'primary_provider' => 'twelve_data', 'fallback_provider' => null, 'precision' => 2, 'is_benchmark' => true, 'metadata' => ['twelve_data_status' => 'unavailable', 'status_note' => 'Unavailable on Twelve Data Basic plan (requires licensed BSE index feed).']],
            ['symbol' => 'RELIANCE.BSE', 'provider_symbol' => 'RELIANCE.BSE', 'name' => 'Reliance Industries Ltd', 'category' => 'indian_equity', 'instrument_type' => 'equity', 'exchange' => 'BSE', 'currency' => 'INR', 'unit' => 'share', 'primary_provider' => 'alpha_vantage', 'fallback_provider' => null, 'precision' => 2, 'is_benchmark' => false, 'metadata' => ['twelve_data_status' => 'plan_restricted', 'alpha_vantage_status' => 'supported', 'status_note' => 'End-of-day BSE quote & daily history via Alpha Vantage; Twelve Data requires paid plan.']],
            ['symbol' => 'TCS.BSE', 'provider_symbol' => 'TCS.BSE', 'name' => 'Tata Consultancy Services', 'category' => 'indian_equity', 'instrument_type' => 'equity', 'exchange' => 'BSE', 'currency' => 'INR', 'unit' => 'share', 'primary_provider' => 'alpha_vantage', 'fallback_provider' => null, 'precision' => 2, 'is_benchmark' => false, 'metadata' => ['twelve_data_status' => 'plan_restricted', 'alpha_vantage_status' => 'supported', 'status_note' => 'End-of-day BSE quote & daily history via Alpha Vantage; Twelve Data requires paid plan.']],
            ['symbol' => 'INFY.NSE', 'provider_symbol' => 'INFY:NSE', 'name' => 'Infosys Ltd (NSE)', 'category' => 'indian_equity', 'instrument_type' => 'equity', 'exchange' => 'NSE', 'currency' => 'INR', 'unit' => 'share', 'primary_provider' => 'twelve_data', 'fallback_provider' => null, 'precision' => 2, 'is_benchmark' => false, 'metadata' => ['twelve_data_status' => 'supported', 'status_note' => 'NSE cash quote & history via Twelve Data (separated from INFY.BSE).']],
            ['symbol' => 'INFY.BSE', 'provider_symbol' => 'INFY.BSE', 'name' => 'Infosys Ltd (BSE)', 'category' => 'indian_equity', 'instrument_type' => 'equity', 'exchange' => 'BSE', 'currency' => 'INR', 'unit' => 'share', 'primary_provider' => 'alpha_vantage', 'fallback_provider' => null, 'precision' => 2, 'is_benchmark' => false, 'metadata' => ['twelve_data_status' => 'plan_restricted', 'alpha_vantage_status' => 'supported', 'status_note' => 'End-of-day BSE quote & daily history via Alpha Vantage (separate exchange entity from INFY.NSE).']],
            ['symbol' => 'HDFCBANK.BSE', 'provider_symbol' => 'HDFCBANK.BSE', 'name' => 'HDFC Bank Ltd', 'category' => 'indian_equity', 'instrument_type' => 'equity', 'exchange' => 'BSE', 'currency' => 'INR', 'unit' => 'share', 'primary_provider' => 'alpha_vantage', 'fallback_provider' => null, 'precision' => 2, 'is_benchmark' => false, 'metadata' => ['twelve_data_status' => 'plan_restricted', 'alpha_vantage_status' => 'supported', 'status_note' => 'End-of-day BSE quote & daily history via Alpha Vantage; Twelve Data requires paid plan.']],

            // Global Equities & Index Benchmark ETF Proxies (Verified Live on Twelve Data Basic Plan)
            ['symbol' => 'SPX', 'provider_symbol' => 'SPY', 'name' => 'S&P 500 Benchmark (SPY ETF Proxy)', 'category' => 'global_equity', 'instrument_type' => 'etf_proxy', 'exchange' => 'NYSE Arca', 'currency' => 'USD', 'unit' => 'pts', 'primary_provider' => 'twelve_data', 'fallback_provider' => 'finnhub', 'precision' => 2, 'is_benchmark' => true, 'metadata' => ['twelve_data_status' => 'supported', 'direct_index_note' => 'Direct SPX requires Pro/Venture plan; tracking SPY ETF benchmark proxy.']],
            ['symbol' => 'IXIC', 'provider_symbol' => 'QQQ', 'name' => 'NASDAQ-100 Benchmark (QQQ ETF Proxy)', 'category' => 'global_equity', 'instrument_type' => 'etf_proxy', 'exchange' => 'NASDAQ', 'currency' => 'USD', 'unit' => 'pts', 'primary_provider' => 'twelve_data', 'fallback_provider' => 'finnhub', 'precision' => 2, 'is_benchmark' => true, 'metadata' => ['twelve_data_status' => 'supported', 'direct_index_note' => 'Direct IXIC unavailable on Basic; tracking QQQ ETF benchmark proxy.']],
            ['symbol' => 'DJI', 'provider_symbol' => 'DIA', 'name' => 'Dow Jones Benchmark (DIA ETF Proxy)', 'category' => 'global_equity', 'instrument_type' => 'etf_proxy', 'exchange' => 'NYSE Arca', 'currency' => 'USD', 'unit' => 'pts', 'primary_provider' => 'twelve_data', 'fallback_provider' => 'finnhub', 'precision' => 2, 'is_benchmark' => true, 'metadata' => ['twelve_data_status' => 'supported', 'direct_index_note' => 'Direct DJI unavailable on Basic; tracking DIA ETF benchmark proxy.']],
            ['symbol' => 'AAPL', 'provider_symbol' => 'AAPL', 'name' => 'Apple Inc.', 'category' => 'global_equity', 'instrument_type' => 'equity', 'exchange' => 'NASDAQ', 'currency' => 'USD', 'unit' => 'share', 'primary_provider' => 'twelve_data', 'fallback_provider' => 'finnhub', 'precision' => 2, 'is_benchmark' => false, 'metadata' => ['twelve_data_status' => 'supported']],
            ['symbol' => 'MSFT', 'provider_symbol' => 'MSFT', 'name' => 'Microsoft Corporation', 'category' => 'global_equity', 'instrument_type' => 'equity', 'exchange' => 'NASDAQ', 'currency' => 'USD', 'unit' => 'share', 'primary_provider' => 'twelve_data', 'fallback_provider' => 'finnhub', 'precision' => 2, 'is_benchmark' => false, 'metadata' => ['twelve_data_status' => 'supported']],
            ['symbol' => 'NVDA', 'provider_symbol' => 'NVDA', 'name' => 'NVIDIA Corporation', 'category' => 'global_equity', 'instrument_type' => 'equity', 'exchange' => 'NASDAQ', 'currency' => 'USD', 'unit' => 'share', 'primary_provider' => 'twelve_data', 'fallback_provider' => 'finnhub', 'precision' => 2, 'is_benchmark' => false, 'metadata' => ['twelve_data_status' => 'supported']],

            // Cryptocurrency (Live Keyless: Binance Public + CoinGecko)
            ['symbol' => 'BTC-USD', 'provider_symbol' => 'BTC', 'name' => 'Bitcoin', 'category' => 'crypto', 'instrument_type' => 'spot', 'exchange' => 'Gold-API Spot', 'currency' => 'USD', 'unit' => 'BTC', 'primary_provider' => 'gold_api', 'fallback_provider' => null, 'precision' => 2, 'is_benchmark' => true],
            ['symbol' => 'ETH-USD', 'provider_symbol' => 'ETH', 'name' => 'Ethereum', 'category' => 'crypto', 'instrument_type' => 'spot', 'exchange' => 'Gold-API Spot', 'currency' => 'USD', 'unit' => 'ETH', 'primary_provider' => 'gold_api', 'fallback_provider' => null, 'precision' => 2, 'is_benchmark' => true],
            ['symbol' => 'SOL-USD', 'provider_symbol' => 'SOLUSDT', 'name' => 'Solana', 'category' => 'crypto', 'instrument_type' => 'spot', 'exchange' => 'Binance / CoinGecko', 'currency' => 'USD', 'unit' => 'SOL', 'primary_provider' => 'binance_public', 'fallback_provider' => 'coingecko', 'precision' => 2, 'is_benchmark' => false, 'metadata' => ['coingecko_id' => 'solana']],
            ['symbol' => 'BNB-USD', 'provider_symbol' => 'BNBUSDT', 'name' => 'BNB', 'category' => 'crypto', 'instrument_type' => 'spot', 'exchange' => 'Binance / CoinGecko', 'currency' => 'USD', 'unit' => 'BNB', 'primary_provider' => 'binance_public', 'fallback_provider' => 'coingecko', 'precision' => 2, 'is_benchmark' => false, 'metadata' => ['coingecko_id' => 'binancecoin']],

            // Commodities (Live Keyless Spot Metals via Gold-API + Energy via Alpha Vantage)
            ['symbol' => 'XAU-USD', 'provider_symbol' => 'XAU', 'name' => 'Gold Spot', 'category' => 'commodity', 'instrument_type' => 'commodity_spot', 'exchange' => 'Global Spot', 'currency' => 'USD', 'unit' => 'oz', 'primary_provider' => 'gold_api', 'fallback_provider' => null, 'precision' => 2, 'is_benchmark' => true],
            ['symbol' => 'XAG-USD', 'provider_symbol' => 'XAG', 'name' => 'Silver Spot', 'category' => 'commodity', 'instrument_type' => 'commodity_spot', 'exchange' => 'Global Spot', 'currency' => 'USD', 'unit' => 'oz', 'primary_provider' => 'gold_api', 'fallback_provider' => null, 'precision' => 3, 'is_benchmark' => true],
            ['symbol' => 'HG-USD', 'provider_symbol' => 'HG', 'name' => 'Copper Spot', 'category' => 'commodity', 'instrument_type' => 'commodity_spot', 'exchange' => 'Global Spot', 'currency' => 'USD', 'unit' => 'lb', 'primary_provider' => 'gold_api', 'fallback_provider' => null, 'precision' => 3, 'is_benchmark' => false],
            ['symbol' => 'WTI', 'provider_symbol' => 'WTI', 'name' => 'Crude Oil (WTI)', 'category' => 'commodity', 'instrument_type' => 'futures', 'exchange' => 'NYMEX / EIA', 'currency' => 'USD', 'unit' => 'bbl', 'primary_provider' => 'alpha_vantage', 'fallback_provider' => null, 'precision' => 2, 'is_benchmark' => true, 'metadata' => ['alpha_vantage_status' => 'quota_reserved']],
            ['symbol' => 'BRENT', 'provider_symbol' => 'BRENT', 'name' => 'Crude Oil (Brent)', 'category' => 'commodity', 'instrument_type' => 'futures', 'exchange' => 'ICE / EIA', 'currency' => 'USD', 'unit' => 'bbl', 'primary_provider' => 'alpha_vantage', 'fallback_provider' => null, 'precision' => 2, 'is_benchmark' => false, 'metadata' => ['alpha_vantage_status' => 'quota_reserved']],

            // Currency Exchange (Live Keyless ECB Reference Rates + History via Frankfurter)
            ['symbol' => 'USD-INR', 'provider_symbol' => 'USD:INR', 'name' => 'US Dollar / Indian Rupee', 'category' => 'currency', 'instrument_type' => 'exchange_rate', 'exchange' => 'ECB Reference', 'currency' => 'INR', 'unit' => '1 USD', 'primary_provider' => 'frankfurter', 'fallback_provider' => 'twelve_data', 'precision' => 4, 'is_benchmark' => true],
            ['symbol' => 'EUR-INR', 'provider_symbol' => 'EUR:INR', 'name' => 'Euro / Indian Rupee (ECB direct reference)', 'category' => 'currency', 'instrument_type' => 'exchange_rate', 'exchange' => 'ECB Reference', 'currency' => 'INR', 'unit' => '1 EUR', 'primary_provider' => 'ecb_reference', 'fallback_provider' => null, 'precision' => 4, 'is_benchmark' => true],
            ['symbol' => 'GBP-INR', 'provider_symbol' => 'GBP:INR', 'name' => 'British Pound / Indian Rupee', 'category' => 'currency', 'instrument_type' => 'exchange_rate', 'exchange' => 'ECB Reference', 'currency' => 'INR', 'unit' => '1 GBP', 'primary_provider' => 'frankfurter', 'fallback_provider' => 'twelve_data', 'precision' => 4, 'is_benchmark' => false],
            ['symbol' => 'JPY-INR', 'provider_symbol' => 'JPY:INR', 'name' => 'Japanese Yen / Indian Rupee', 'category' => 'currency', 'instrument_type' => 'exchange_rate', 'exchange' => 'ECB Reference', 'currency' => 'INR', 'unit' => '1 JPY', 'primary_provider' => 'frankfurter', 'fallback_provider' => null, 'precision' => 4, 'is_benchmark' => false],
            ['symbol' => 'EUR-USD', 'provider_symbol' => 'EUR:USD', 'name' => 'Euro / US Dollar (ECB direct reference)', 'category' => 'currency', 'instrument_type' => 'exchange_rate', 'exchange' => 'ECB Reference', 'currency' => 'USD', 'unit' => '1 EUR', 'primary_provider' => 'ecb_reference', 'fallback_provider' => null, 'precision' => 4, 'is_benchmark' => false],

            // Agriculture & Indian Mandi (Authorized Data.gov.in AGMARKNET / Alpha Vantage Global Commodities)
            ['symbol' => 'WHEAT-MANDI', 'provider_symbol' => 'Wheat', 'name' => 'Wheat (Indian Mandi Modal)', 'category' => 'agriculture', 'instrument_type' => 'mandi', 'exchange' => 'AGMARKNET India', 'currency' => 'INR', 'unit' => 'quintal', 'primary_provider' => 'data_gov_in', 'fallback_provider' => null, 'precision' => 2, 'is_benchmark' => true, 'metadata' => ['commodity_terms' => ['Wheat']]],
            ['symbol' => 'RICE-MANDI', 'provider_symbol' => 'Paddy(Common)', 'name' => 'Paddy / Rice (Indian Mandi Modal)', 'category' => 'agriculture', 'instrument_type' => 'mandi', 'exchange' => 'AGMARKNET India', 'currency' => 'INR', 'unit' => 'quintal', 'primary_provider' => 'data_gov_in', 'fallback_provider' => null, 'precision' => 2, 'is_benchmark' => true, 'metadata' => ['commodity_terms' => ['Paddy(Common)', 'Paddy(Fine/Superfine/Grade A)', 'Rice']]],
            ['symbol' => 'COTTON-MANDI', 'provider_symbol' => 'Cotton', 'name' => 'Cotton (Indian Mandi Modal)', 'category' => 'agriculture', 'instrument_type' => 'mandi', 'exchange' => 'AGMARKNET India', 'currency' => 'INR', 'unit' => 'quintal', 'primary_provider' => 'data_gov_in', 'fallback_provider' => null, 'precision' => 2, 'is_benchmark' => false, 'metadata' => ['commodity_terms' => ['Cotton']]],
            ['symbol' => 'MAIZE-MANDI', 'provider_symbol' => 'Maize', 'name' => 'Maize (Indian Mandi Modal)', 'category' => 'agriculture', 'instrument_type' => 'mandi', 'exchange' => 'AGMARKNET India', 'currency' => 'INR', 'unit' => 'quintal', 'primary_provider' => 'data_gov_in', 'fallback_provider' => null, 'precision' => 2, 'is_benchmark' => false, 'metadata' => ['commodity_terms' => ['Maize']]],
            ['symbol' => 'POTATO-MANDI', 'provider_symbol' => 'Potato', 'name' => 'Potato (Indian Mandi Modal)', 'category' => 'agriculture', 'instrument_type' => 'mandi', 'exchange' => 'AGMARKNET India', 'currency' => 'INR', 'unit' => 'quintal', 'primary_provider' => 'data_gov_in', 'fallback_provider' => null, 'precision' => 2, 'is_benchmark' => false, 'metadata' => ['commodity_terms' => ['Potato']]],
            ['symbol' => 'ONION-MANDI', 'provider_symbol' => 'Onion', 'name' => 'Onion (Indian Mandi Modal)', 'category' => 'agriculture', 'instrument_type' => 'mandi', 'exchange' => 'AGMARKNET India', 'currency' => 'INR', 'unit' => 'quintal', 'primary_provider' => 'data_gov_in', 'fallback_provider' => null, 'precision' => 2, 'is_benchmark' => false, 'metadata' => ['commodity_terms' => ['Onion']]],
            ['symbol' => 'TOMATO-MANDI', 'provider_symbol' => 'Tomato', 'name' => 'Tomato (Indian Mandi Modal)', 'category' => 'agriculture', 'instrument_type' => 'mandi', 'exchange' => 'AGMARKNET India', 'currency' => 'INR', 'unit' => 'quintal', 'primary_provider' => 'data_gov_in', 'fallback_provider' => null, 'precision' => 2, 'is_benchmark' => false, 'metadata' => ['commodity_terms' => ['Tomato']]],
            ['symbol' => 'MUSTARD-MANDI', 'provider_symbol' => 'Mustard', 'name' => 'Mustard Seed (Indian Mandi Modal)', 'category' => 'agriculture', 'instrument_type' => 'mandi', 'exchange' => 'AGMARKNET India', 'currency' => 'INR', 'unit' => 'quintal', 'primary_provider' => 'data_gov_in', 'fallback_provider' => null, 'precision' => 2, 'is_benchmark' => false, 'metadata' => ['commodity_terms' => ['Mustard']]],
            ['symbol' => 'PULSES-MANDI', 'provider_symbol' => 'Bengal Gram(Gram)(Whole)', 'name' => 'Pulses / Gram Basket (Indian Mandi Modal)', 'category' => 'agriculture', 'instrument_type' => 'mandi', 'exchange' => 'AGMARKNET India', 'currency' => 'INR', 'unit' => 'quintal', 'primary_provider' => 'data_gov_in', 'fallback_provider' => null, 'precision' => 2, 'is_benchmark' => false, 'metadata' => ['commodity_terms' => ['Bengal Gram(Gram)(Whole)', 'Red gram/Arhar/Tur(whole)', 'Green Gram(Moong)(Whole)', 'Black Gram(Urd Beans)(Whole)']]],
            ['symbol' => 'WHEAT-GLOBAL', 'provider_symbol' => 'WHEAT', 'name' => 'Wheat (Global Benchmark)', 'category' => 'agriculture', 'instrument_type' => 'commodity_spot', 'exchange' => 'IMF / Alpha Vantage', 'currency' => 'USD', 'unit' => 'metric ton', 'primary_provider' => 'alpha_vantage', 'fallback_provider' => null, 'precision' => 2, 'is_benchmark' => false, 'metadata' => ['alpha_vantage_status' => 'quota_reserved']],
            ['symbol' => 'COTTON-GLOBAL', 'provider_symbol' => 'COTTON', 'name' => 'Cotton (Global Benchmark)', 'category' => 'agriculture', 'instrument_type' => 'commodity_spot', 'exchange' => 'IMF / Alpha Vantage', 'currency' => 'USD', 'unit' => 'cents/lb', 'primary_provider' => 'alpha_vantage', 'fallback_provider' => null, 'precision' => 2, 'is_benchmark' => false, 'metadata' => ['alpha_vantage_status' => 'quota_reserved']],
        ];

        foreach ($assets as $asset) {
            MarketAsset::query()->updateOrCreate(
                ['symbol' => $asset['symbol']],
                $asset
            );
        }
    }
}
