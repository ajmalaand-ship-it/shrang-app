@extends('layouts.admin')
@section('title', $article->exists ? 'Edit help article' : 'Create help article')
@section('content')
<div class="sh-card">
    <div class="sh-card__header">{{ $article->exists ? 'Edit help article' : 'Create help article' }}</div>
    <div class="sh-card__body">
        <a href="{{ route('admin.help.articles.index') }}">Back to Help articles</a>
        @if($errors->any())
            <ul role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        @endif
        @if($article->published)
            <p><a href="{{ $article->publicUrl() }}">Open published article</a></p>
        @endif
        <form class="sh-stack" method="post" action="{{ $article->exists ? route('admin.help.articles.update', $article) : route('admin.help.articles.store') }}">
            @csrf
            @if($article->exists) @method('PUT') @endif
            <label class="sh-label">Topic
                <select class="sh-select" name="help_topic_id" required>
                    @foreach($topics as $option)
                        <option value="{{ $option->id }}" @selected((int) old('help_topic_id', $article->help_topic_id) === $option->id)>{{ $option->title }}</option>
                    @endforeach
                </select>
            </label>
            <label class="sh-label">Title <input class="sh-input" name="title" value="{{ old('title', $article->title) }}" maxlength="200" required></label>
            <label class="sh-label">Slug <input class="sh-input" name="slug" value="{{ old('slug', $article->slug) }}" maxlength="120" required></label>
            <label class="sh-label">Locale <input class="sh-input" name="locale" value="{{ old('locale', $article->locale) }}" maxlength="16" required></label>
            <label class="sh-label">Order <input class="sh-input" type="number" name="sort_order" value="{{ old('sort_order', $article->sort_order) }}" min="0" max="100000" required></label>
            <label class="sh-label">Body (Markdown)
                <textarea id="help-markdown" class="sh-input" name="body" rows="14" maxlength="25000" required>{{ old('body', app(\App\Services\HelpContent::class)->currentLanguageCopy((string) $article->body)) }}</textarea>
            </label>
            <div>
                <button class="sh-btn sh-btn--ghost" id="help-preview-button" type="button" data-url="{{ route('admin.help.articles.preview') }}">Preview Markdown</button>
                <div id="help-preview" aria-live="polite" style="overflow-wrap:anywhere"></div>
            </div>
            <input type="hidden" name="published" value="0">
            <label><input type="checkbox" name="published" value="1" @checked(old('published', $article->published))> Published</label>
            <input type="hidden" name="popular" value="0">
            <label><input type="checkbox" name="popular" value="1" @checked(old('popular', $article->popular))> Popular</label>
            <label class="sh-label">Related articles (select up to 12)
                <select class="sh-select" name="related_article_ids[]" multiple size="6">
                    @foreach($related as $option)
                        <option value="{{ $option->id }}" @selected(in_array($option->id, (array) old('related_article_ids', $article->related_article_ids)))>{{ $option->title }} ({{ $option->locale }})</option>
                    @endforeach
                </select>
            </label>
            <label class="sh-label">Linked error keys
                <select class="sh-select" name="error_keys[]" multiple size="6">
                    @foreach($keys as $key)
                        <option value="{{ $key }}" @selected(in_array($key, (array) old('error_keys', $article->error_keys), true))>{{ $key }}</option>
                    @endforeach
                </select>
            </label>
            @if($article->exists) <p>Helpful Yes / No: {{ $article->helpful_yes }} / {{ $article->helpful_no }}</p> @endif
            <div><button class="sh-btn sh-btn--primary" type="submit">Save article</button></div>
        </form>
    </div>
</div>
<script>
document.getElementById('help-preview-button').addEventListener('click', async (event) => {
    const button = event.currentTarget;
    const preview = document.getElementById('help-preview');
    button.disabled = true;
    try {
        const response = await fetch(button.dataset.url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': button.closest('form').elements._token.value,
            },
            body: JSON.stringify({body: document.getElementById('help-markdown').value}),
        });
        if (!response.ok) throw new Error('Preview unavailable');
        preview.innerHTML = (await response.json()).html;
    } catch {
        preview.textContent = 'Could not load the preview. Please try again.';
    } finally {
        button.disabled = false;
    }
});
</script>
@endsection
