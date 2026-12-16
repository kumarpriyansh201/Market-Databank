<?php

namespace App\Services\Ai;

class AiSensitiveInputGuard
{
    /** Conservative guard against common credential and personal-data patterns. */
    public function hasSensitiveMaterial(string $input): bool
    {
        $patterns = [
            '/\b[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}\b/i',
            '/\b(?:\+?\d[\d .()\-]{7,}\d)\b/',
            '/\b(?:api[_ -]?key|password|passwd|secret|access[_ -]?token|refresh[_ -]?token|bearer)\s*[:=]\s*\S+/i',
            '/\b\d{4}[ -]?\d{4}[ -]?\d{4}\b/',
            '/\b[A-Z]{5}\d{4}[A-Z]\b/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $input) === 1) {
                return true;
            }
        }

        return false;
    }
}
