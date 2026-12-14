@extends('layouts.admin')
@section('title', 'Help articles')
@section('admin-content-class', 'admin-content--table-list')
@section('content')
@php
    $menuLinks = [
        'articles' => route('admin.help.articles.index'),
        'helper' => route('admin.help.helper.index'),
        'unanswered' => route('admin.help.helper.index', ['not_answered' => 1]),
        'helper_settings' => route('admin.help.helper.index', ['section' => 'helper_settings']),
    ];
    $currentSection = 'articles';
@endphp
<x-admin.side-menu :links="$menuLinks" :section="$currentSection">
<div class="sh-card">
    <div class="sh-card__header">Help articles</div>
    <div class="sh-card__body">
        <form class="sh-field sh-field--row" method="get" action="{{ route('admin.help.articles.index') }}">
            <label class="sh-label">Topic
                <select name="topic" class="sh-select">
                    <option value="">All topics</option>
                    @foreach($topics as $option)
                        <option value="{{ $option->id }}" @selected((int) $topic === $option->id)>{{ $option->title }}</option>
                    @endforeach
                </select>
            </label>
            <button class="sh-btn sh-btn--ghost">Filter</button>
            <a class="sh-btn sh-btn--primary" href="{{ route('admin.help.articles.create') }}">Create article</a>
        </form>
        <div style="overflow-x:auto">
            <table class="admin-table">
                <thead><tr><th>Title</th><th>Topic</th><th>Locale</th><th>Order</th><th>Status</th><th>Helpful Yes / No</th></tr></thead>
                <tbody>
                    @forelse($articles as $article)
                        <tr>
                            <td><a href="{{ route('admin.help.articles.edit', $article) }}">{{ $article->title }}</a></td>
                            <td>{{ $article->topic->title }}</td><td>{{ $article->locale }}</td><td>{{ $article->sort_order }}</td>
                            <td>{{ $article->published ? 'Published' : 'Draft' }}{{ $article->popular ? ' · Popular' : '' }}</td>
                            <td>{{ $article->helpful_yes }} / {{ $article->helpful_no }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6">No articles in this topic.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $articles->links() }}
    </div>
</div>
</x-admin.side-menu>
@endsection
