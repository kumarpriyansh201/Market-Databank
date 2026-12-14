<?php

$trustedProxies = trim((string) env('TRUSTED_PROXIES', ''));

if ($trustedProxies === '*') {
    throw new InvalidArgumentException('TRUSTED_PROXIES must contain explicitly trusted proxy addresses or CIDRs; wildcard trust is not allowed.');
}

return [
    // Use only verified ingress CIDRs. Leave empty when there is no trusted reverse proxy.
    'proxies' => $trustedProxies === ''
        ? null
        : array_values(array_filter(array_map('trim', explode(',', $trustedProxies)))),
];
