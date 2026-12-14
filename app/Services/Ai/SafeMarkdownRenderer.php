<?php

namespace App\Services\Ai;

use Illuminate\Support\Str;

class SafeMarkdownRenderer
{
    public static function toSafeHtml(?string $markdown): string
    {
        if (!is_string($markdown) || trim($markdown) === '') {
            return '';
        }

        // Convert Markdown using CommonMark with raw HTML stripped and unsafe links blocked.
        $html = Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 12,
        ]);

        // Add Bootstrap table styling cleanly and strip any lingering dangerous attributes defensively.
        $html = preg_replace('/<table\b[^>]*>/i', '<div class="table-responsive my-2"><table class="table table-sm table-bordered mb-0">', $html) ?? $html;
        $html = str_ireplace('</table>', '</table></div>', $html);
        $html = preg_replace('/\son[a-z]+\s*=\s*(["\']).*?\1/i', '', $html) ?? $html;
        $html = preg_replace('/href\s*=\s*(["\'])\s*javascript:.*?\1/i', 'href="#"', $html) ?? $html;

        // Open external links safely in a new tab with noopener noreferrer.
        $html = preg_replace(
            '/<a\s+href="(https?:\/\/[^"]+)"/i',
            '<a href="$1" target="_blank" rel="noopener noreferrer"',
            $html
        ) ?? $html;

        return $html;
    }
}
