<?php

namespace App\Services\Markets\Providers;

use App\Contracts\MarketNewsProviderInterface;
use App\Services\Markets\UrlSafetyValidator;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class RssNewsProvider implements MarketNewsProviderInterface
{
    public function providerKey(): string
    {
        return 'rss_news';
    }

    public function fetchNews(): array
    {
        $feeds = config('markets.rss_feeds', []);
        $timeout = max(2, (int) config('markets.http_timeout_seconds', 10));
        $articles = [];

        foreach ($feeds as $feed) {
            $feedUrl = $feed['url'] ?? null;
            if (!UrlSafetyValidator::isSafeExternalUrl($feedUrl)) {
                continue;
            }

            try {
                $response = Http::timeout($timeout)
                    ->connectTimeout(min(5, $timeout))
                    ->withHeaders([
                        'Accept' => 'application/rss+xml, application/xml, text/xml',
                        'User-Agent' => 'MarketDatabank/1.0',
                    ])
                    ->get($feedUrl);

                if (!$response->successful()) {
                    continue;
                }

                $parsed = $this->parseRssXml(
                    $response->body(),
                    (string) ($feed['publisher'] ?? 'Market Publisher'),
                    (string) ($feed['category'] ?? 'business_economy')
                );

                foreach ($parsed as $item) {
                    $articles[] = $item;
                }
            } catch (\Throwable) {
                // Skip failing feed without blocking remaining news feeds.
                continue;
            }
        }

        return $articles;
    }

    /**
     * Parses RSS 2.0 or Atom XML safely (disallowing external entity expansion).
     *
     * @return array<int, array<string, mixed>>
     */
    public function parseRssXml(string $xmlBody, string $publisher, string $category): array
    {
        if (trim($xmlBody) === '' || stripos($xmlBody, '<!ENTITY') !== false) {
            return [];
        }

        $previousErrorSetting = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($xmlBody, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
            if ($xml === false) {
                return [];
            }

            $items = [];
            $channelItems = $xml->channel->item ?? ($xml->entry ?? []);
            foreach ($channelItems as $entry) {
                $title = trim(html_entity_decode(strip_tags((string) ($entry->title ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $rawUrl = trim((string) ($entry->link['href'] ?? $entry->link ?? ''));

                if ($title === '' || !UrlSafetyValidator::isSafeExternalUrl($rawUrl)) {
                    continue;
                }

                $rawDescription = (string) ($entry->description ?? $entry->summary ?? '');
                $decodedSummary = html_entity_decode(strip_tags($rawDescription), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $decodedSummary = str_replace(["\xc2\xa0", '&nbsp;'], ' ', $decodedSummary);
                $cleanSummary = trim(preg_replace('/\s+/', ' ', $decodedSummary) ?? '');
                $shortSummary = $cleanSummary !== '' ? Str::limit($cleanSummary, 260) : null;

                $pubDateRaw = trim((string) ($entry->pubDate ?? $entry->published ?? $entry->updated ?? ''));
                $publishedAt = null;
                if ($pubDateRaw !== '') {
                    try {
                        $publishedAt = Carbon::parse($pubDateRaw)->utc();
                    } catch (\Throwable) {
                        $publishedAt = null;
                    }
                }

                $imageUrl = $this->extractImageUrl($entry);

                $items[] = [
                    'title' => Str::limit($title, 480, ''),
                    'summary' => $shortSummary,
                    'publisher' => Str::limit($publisher, 140, ''),
                    'category' => $category,
                    'url' => $rawUrl,
                    'image_url' => UrlSafetyValidator::sanitizeImageUrl($imageUrl),
                    'published_at' => $publishedAt,
                ];
            }

            return $items;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorSetting);
        }
    }

    private function extractImageUrl(\SimpleXMLElement $entry): ?string
    {
        if (isset($entry->enclosure['url'])) {
            $type = strtolower((string) ($entry->enclosure['type'] ?? ''));
            if ($type === '' || str_starts_with($type, 'image/')) {
                return (string) $entry->enclosure['url'];
            }
        }

        $mediaNs = $entry->children('http://search.yahoo.com/mrss/');
        if (isset($mediaNs->content)) {
            $attrs = $mediaNs->content->attributes();
            if (!empty($attrs['url'])) {
                return (string) $attrs['url'];
            }
        }
        if (isset($mediaNs->thumbnail)) {
            $attrs = $mediaNs->thumbnail->attributes();
            if (!empty($attrs['url'])) {
                return (string) $attrs['url'];
            }
        }

        return null;
    }
}
