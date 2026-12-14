@if($provider && $provider->attribution_text)
    @php($attributionUrl = $provider->metadata['attribution_url'] ?? null)
    @if(is_string($attributionUrl) && str_starts_with($attributionUrl, 'https://'))
        <a href="{{ $attributionUrl }}" target="_blank" rel="noopener noreferrer">{{ $provider->attribution_text }}</a>
    @else
        <span>{{ $provider->attribution_text }}</span>
    @endif
@endif
