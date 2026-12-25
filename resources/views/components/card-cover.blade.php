@props(['cover', 'eager', 'sizes', 'alt'])
@php
    $small = \App\Services\CardCover::url($cover, 480);
    $large = \App\Services\CardCover::url($cover, 960);
@endphp
@if(!$eager)
    @once
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const load = box => {
                    const template = box.querySelector('template[data-card-cover]');
                    if (template) template.replaceWith(template.content);
                };
                const observer = 'IntersectionObserver' in window && new IntersectionObserver(entries => {
                    for (const entry of entries) {
                        if (!entry.isIntersecting) continue;
                        observer.unobserve(entry.target);
                        load(entry.target);
                    }
                });
                document.querySelectorAll('template[data-card-cover]').forEach(template => {
                    if (observer) observer.observe(template.parentElement);
                    else load(template.parentElement);
                });
            });
        </script>
    @endonce
    <noscript><img {{ $attributes }} src="{{ $small }}" alt="{{ $alt }}" loading="lazy"></noscript>
    <template data-card-cover>
@endif
<img {{ $attributes }} src="{{ $small }}" srcset="{{ $small }} 480w, {{ $large }} 960w"
     sizes="{{ $sizes }}" width="480" height="480" loading="{{ $eager ? 'eager' : 'lazy' }}" alt="{{ $alt }}">
@if(!$eager)
    </template>
@endif
