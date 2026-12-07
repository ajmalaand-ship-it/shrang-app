<ul class="help-list">
    @foreach($items as $item)
        <li><a href="{{ $item->publicUrl() }}" lang="{{ app(\App\Services\HelpContent::class)->articleLocale($item) }}">{{ app(\App\Services\HelpContent::class)->articleTitle($item) }}</a></li>
    @endforeach
</ul>
