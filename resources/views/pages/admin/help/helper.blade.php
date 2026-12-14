@extends('layouts.admin')
@section('title', 'Shrang helper')
@section('admin-content-class', 'admin-content--table-list')
@section('content')
@php
    $menuLinks = [
        'articles' => route('admin.help.articles.index'),
        'helper' => route('admin.help.helper.index'),
        'unanswered' => route('admin.help.helper.index', ['not_answered' => 1]),
        'helper_settings' => route('admin.help.helper.index', ['section' => 'helper_settings']),
    ];
    $currentSection = request('section') === 'helper_settings' || $errors->any() ? 'helper_settings' : ($notAnswered ? 'unanswered' : 'helper');
@endphp
<x-admin.side-menu :links="$menuLinks" :section="$currentSection">
<div class="sh-card" @if($currentSection !== 'helper_settings') hidden @endif>
    <div class="sh-card__header">Shrang helper</div>
    <div class="sh-card__body sh-stack">
        <p>{{ $usage }} / {{ $options['global_limit'] }} questions today · Estimated USD {{ number_format($estimate, 4) }} from {{ $measured }} requests with reported tokens.</p>
        @if($errors->any())
            <ul role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        @endif
        <form method="post" action="{{ route('admin.help.helper.update') }}" class="sh-stack">
            @csrf
            @method('PATCH')
            <input type="hidden" name="enabled" value="0">
            <label><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $options['enabled']))> Helper enabled</label>
            <label class="sh-label">Gemini model
                <select name="model" class="sh-select">
                    @foreach(array_keys(\App\Services\HelpHelperSettings::MODELS) as $model)
                        <option value="{{ $model }}" @selected(old('model', $options['model']) === $model)>{{ $model }}</option>
                    @endforeach
                </select>
            </label>
            <div class="sh-field sh-field--row">
                @foreach(['member_limit' => 'Per signed-in user', 'visitor_limit' => 'Per visitor IP', 'global_limit' => 'Total'] as $key => $label)
                    <label class="sh-label">{{ $label }} per day
                        <input type="number" class="sh-input" name="{{ $key }}" min="1" max="{{ $key === 'global_limit' ? 20000 : 2000 }}" value="{{ old($key, $options[$key]) }}" required>
                    </label>
                @endforeach
            </div>
            <div><button type="submit" class="sh-btn sh-btn--primary">Save settings</button></div>
        </form>
    </div>
</div>
<div class="sh-card" @if($currentSection === 'helper_settings') hidden @endif>
    <div class="sh-card__header">Conversations</div>
    <div class="sh-card__body">
        <form method="get" action="{{ route('admin.help.helper.index') }}" class="sh-field sh-field--row">
            <label><input type="checkbox" name="not_answered" value="1" @checked($notAnswered)> Not answered</label>
            <button type="submit" class="sh-btn sh-btn--ghost">Filter</button>
        </form>
        <div style="overflow-x:auto">
            <table class="admin-table">
                <thead><tr><th>Time</th><th>Question</th><th>Answer</th><th>Article</th><th>Handed off</th><th>Feedback</th></tr></thead>
                <tbody>
                    @forelse($conversations as $conversation)
                        <tr>
                            <td>{{ $conversation->created_at->format('M j, Y H:i') }}</td>
                            <td dir="auto" style="overflow-wrap:anywhere">{{ $conversation->question }}</td>
                            <td dir="auto" style="overflow-wrap:anywhere">{{ $conversation->answer ?? 'Pending' }}</td>
                            <td>
                                @if($conversation->article)
                                    <a href="{{ route('admin.help.articles.edit', $conversation->article) }}">{{ $conversation->article->title }}</a>
                                @else
                                    —
                                @endif
                            </td>
                            <td>{{ $conversation->handed_off ? 'Yes' : 'No' }}</td>
                            <td>{{ $conversation->helpful === null ? '—' : ($conversation->helpful ? '👍' : '👎') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6">No conversations.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $conversations->links() }}
    </div>
</div>
</x-admin.side-menu>
@endsection
