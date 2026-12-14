@props([
    'category' => 'all',
    'width' => 112,
    'height' => 70,
    'alt' => '',
    'class' => '',
    'lazy' => true,
])

@php
    $key = strtolower(trim((string) $category));
    $file = match ($key) {
        'indian_equity', 'global_equity', 'stocks', 'stock_market' => 'stock-markets.svg',
        'crypto', 'cryptocurrency' => 'cryptocurrency.svg',
        'currency', 'forex' => 'forex.svg',
        'commodity', 'commodities', 'metals' => 'commodities-metals.svg',
        'agriculture', 'mandi' => 'agriculture-mandi.svg',
        'news', 'business_economy', 'technology', 'international_markets' => 'market-news.svg',
        default => 'stock-markets.svg',
    };
@endphp

<img
    src="{{ asset('images/market-databank/categories/' . $file) }}"
    alt="{{ $alt }}"
    width="{{ (int) $width }}"
    height="{{ (int) $height }}"
    loading="{{ $lazy ? 'lazy' : 'eager' }}"
    decoding="{{ $lazy ? 'async' : 'sync' }}"
    class="rounded-3 flex-shrink-0 {{ $class }}"
    style="width: {{ (int) $width }}px; height: {{ (int) $height }}px; object-fit: cover;"
>
