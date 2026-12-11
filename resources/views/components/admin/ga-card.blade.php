@props(['title', 'hasData', 'wide' => false, 'description' => null])
<section {{ $attributes->class(['sh-card', 'ga-card-wide' => $wide]) }}>
    <div class="sh-card__header"><h3>{{ $title }}</h3></div>
    <div class="sh-card__body">
        @if ($description)
            <p class="ga-muted">{{ $description }}</p>
        @endif
        @if ($hasData)
            {{ $slot }}
        @else
            <small class="ga-muted">{{ __('admin_analytics.collecting') }}</small>
        @endif
        {{ $footer ?? '' }}
    </div>
</section>
