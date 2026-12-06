@php
    $lines = explode("\n", __('legal.'.$document, [], 'en'));
    [$title, $updated] = $lines;
    $sections = array_slice($lines, 2);
@endphp
<article class="sh-page-wrap sh-page-wrap--narrow" lang="en" dir="ltr">
    <h1 class="sh-heading">{{ $title }}</h1>
    <p class="sh-text-muted">{{ $updated }}</p>
    @foreach($sections as $line)
        @php $isBullet = str_starts_with($line, '- '); @endphp
        @if($isBullet && !str_starts_with($sections[$loop->index - 1] ?? '', '- '))
            <ul>
        @endif
        @if($isBullet)
            <li>{{ substr($line, 2) }}</li>
        @elseif(preg_match('/^\d+\. /', $line))
            <h2 class="sh-heading--sm">{{ $line }}</h2>
        @elseif($line !== '')
            <p>{{ $line }}</p>
        @endif
        @if($isBullet && !str_starts_with($sections[$loop->index + 1] ?? '', '- '))
            </ul>
        @endif
    @endforeach
</article>
