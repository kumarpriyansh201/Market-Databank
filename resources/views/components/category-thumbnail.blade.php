@props([
    'category' => 'default',
    'size' => 40,
    'alt' => '',
    'class' => '',
])

@php
    $normalized = strtolower(trim((string) $category));
    $file = match (true) {
        str_contains($normalized, 'econ') || str_contains($normalized, 'macro') || str_contains($normalized, 'gdp') => 'economy.svg',
        str_contains($normalized, 'tech') || str_contains($normalized, 'ai') || str_contains($normalized, 'soft') || str_contains($normalized, 'digital') => 'technology.svg',
        str_contains($normalized, 'pop') || str_contains($normalized, 'demo') || str_contains($normalized, 'workforce') => 'population.svg',
        str_contains($normalized, 'busi') || str_contains($normalized, 'sme') || str_contains($normalized, 'corp') => 'business.svg',
        str_contains($normalized, 'fin') || str_contains($normalized, 'bank') || str_contains($normalized, 'stock') || str_contains($normalized, 'equit') => 'finance.svg',
        str_contains($normalized, 'health') || str_contains($normalized, 'med') || str_contains($normalized, 'pharma') => 'healthcare.svg',
        str_contains($normalized, 'agri') || str_contains($normalized, 'mandi') || str_contains($normalized, 'crop') || str_contains($normalized, 'farm') => 'agriculture.svg',
        str_contains($normalized, 'retail') || str_contains($normalized, 'consum') || str_contains($normalized, 'trade') => 'retail.svg',
        default => 'default.svg',
    };
@endphp

<img
    src="{{ asset('images/market-databank/datasets/' . $file) }}"
    alt="{{ $alt }}"
    width="{{ (int) $size }}"
    height="{{ (int) $size }}"
    loading="lazy"
    decoding="async"
    class="rounded-3 flex-shrink-0 {{ $class }}"
    style="width: {{ (int) $size }}px; height: {{ (int) $size }}px; object-fit: cover;"
>
