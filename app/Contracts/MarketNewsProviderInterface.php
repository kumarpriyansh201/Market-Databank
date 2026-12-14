<?php

namespace App\Contracts;

interface MarketNewsProviderInterface
{
    public function providerKey(): string;

    /**
     * @return array<int, array{
     *   title: string,
     *   summary: ?string,
     *   publisher: string,
     *   category: string,
     *   url: string,
     *   image_url: ?string,
     *   published_at: ?\Carbon\CarbonInterface
     * }>
     */
    public function fetchNews(): array;
}
