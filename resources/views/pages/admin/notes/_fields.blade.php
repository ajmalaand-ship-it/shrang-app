<div class="sh-field">
    <label class="sh-label" for="note-title">Title (optional)</label>
    <input class="sh-input" id="note-title" name="title" dir="auto" maxlength="255" value="{{ old('title', $note->title ?? '') }}">
    @error('title')<p class="sh-notice sh-notice--danger" role="alert">{{ $message }}</p>@enderror
</div>
<div class="sh-field">
    <label class="sh-label" for="note-body">Note</label>
    <textarea class="sh-textarea" id="note-body" name="body" dir="auto" rows="5" maxlength="10000" required>{{ old('body', $note->body ?? '') }}</textarea>
    @error('body')<p class="sh-notice sh-notice--danger" role="alert">{{ $message }}</p>@enderror
</div>
