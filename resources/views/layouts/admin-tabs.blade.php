@php
    $sections = [
        'songs' => ['user-songs.index' => 'songs', 'clips.index' => 'clips', 'moderation.reports' => 'reports'],
        'jobs' => ['jobs.index' => 'jobs', 'error-messages' => 'errors'],
        'payments' => ['payments.index' => 'payments', 'gifts.index' => 'gifts'],
        'models' => ['ai.index' => 'models', 'ai-usage.index' => 'usage', 'lyrics-writer.index' => 'writer'],
        'showcase' => ['discover.index' => 'showcase', 'discover.permission-emails' => 'permissions'],
        'help' => ['help.articles.index' => 'articles', 'help.helper.index' => 'helper'],
        'pronunciation' => ['pashto-pronunciation.index' => 'pashto', 'dari-pronunciation.index' => 'dari'],
    ];
@endphp
@foreach($sections as $section => $tabs)
    @continue(!isset($tabs[Str::after((string) request()->route()?->getName(), 'admin.')]))
    <nav class="admin-tabs" aria-label="{{ __('admin_nav.'.$section) }}">
        @foreach($tabs as $target => $label)
            @continue($label === 'gifts' && !\App\Models\CreditGift::available())
            <a href="{{ route('admin.'.$target) }}" @if(request()->routeIs('admin.'.$target)) aria-current="page" @endif>{{ __('admin_nav.'.$label) }}</a>
        @endforeach
    </nav>
@endforeach
