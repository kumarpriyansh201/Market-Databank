@if($provider && $provider->attribution_text)
    @php($attributionUrl = $provider->metadata['attribution_url'] ?? null)
    @php($licenseUrl = $provider->metadata['license_url'] ?? ($provider->configSpec()['license_url'] ?? null))
    @php($licenseLabel = $provider->metadata['license_label'] ?? ($provider->configSpec()['license_label'] ?? 'License'))
    @if(is_string($attributionUrl) && str_starts_with($attributionUrl, 'https://'))
        <a href="{{ $attributionUrl }}" target="_blank" rel="noopener noreferrer">{{ $provider->attribution_text }}</a>
    @else
        <span>{{ $provider->attribution_text }}</span>
    @endif
    @if(is_string($licenseUrl) && str_starts_with($licenseUrl, 'https://'))
        <span aria-label="License"> · <a href="{{ $licenseUrl }}" target="_blank" rel="noopener noreferrer">{{ $licenseLabel }}</a></span>
    @endif
@endif
