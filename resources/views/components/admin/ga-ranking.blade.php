@props(['rows'])
@if ($rows === [])
    <small class="ga-muted">{{ __('admin_analytics.collecting') }}</small>
@else
    <ol class="ga-ranking">
        @foreach ($rows as [$label, $number])
            <li><span>{{ $label }}</span><strong>{{ number_format($number) }}</strong></li>
        @endforeach
    </ol>
@endif
