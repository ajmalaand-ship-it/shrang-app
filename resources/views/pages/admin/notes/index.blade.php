@extends('layouts.admin')
@section('title', 'Notes')
@section('content')
@php
    $menuLinks = [
        'open_notes' => route('admin.notes.index', ['section' => 'open_notes']),
        'done_notes' => route('admin.notes.index', ['section' => 'done_notes']),
        'add_note' => route('admin.notes.index', ['section' => 'add_note']),
    ];
    $currentSection = is_string(request('section')) && isset($menuLinks[request('section')])
        ? request('section')
        : ($errors->any() ? 'add_note' : (request()->has('done_page') ? 'done_notes' : 'open_notes'));
@endphp
<x-admin.side-menu :links="$menuLinks" :section="$currentSection">
<div class="sh-page-wrap" style="padding:0">
    <section class="sh-card sh-section" @if($currentSection !== 'add_note') hidden @endif>
        <div class="sh-card__header">Add a note</div>
        <div class="sh-card__body">
            <form method="POST" action="{{ route('admin.notes.store') }}">
                @csrf
                @include('pages.admin.notes._fields')
                <button class="sh-btn sh-btn--primary" type="submit">Add note</button>
            </form>
        </div>
    </section>
    @foreach(['Open' => $openNotes, 'Done' => $doneNotes] as $label => $notes)
        <section @if($currentSection !== strtolower($label).'_notes') hidden @endif class="sh-section" aria-label="{{ $label }} notes">
            <h2>{{ $label }} notes</h2>
            @forelse($notes as $note)
                <article class="sh-card sh-section">
                    <div class="sh-card__body">
                        @if($note->title !== null && $note->title !== '')<h3 dir="auto">{{ $note->title }}</h3>@endif
                        <p dir="auto" style="white-space: pre-wrap; overflow-wrap: anywhere">{{ $note->body }}</p>
                        <p><span class="sh-badge">{{ $label }}</span>
                            <small>Created {{ $note->created_at->format('Y-m-d H:i') }} UTC · Updated {{ $note->updated_at->format('Y-m-d H:i') }} UTC</small>
                        </p>
                        <div style="display: flex; flex-wrap: wrap; gap: 8px">
                            <a class="sh-btn sh-btn--ghost sh-btn--sm" href="{{ route('admin.notes.edit', $note) }}">Edit</a>
                            <form method="POST" action="{{ route('admin.notes.status', $note) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="{{ $note->status === 'open' ? 'done' : 'open' }}">
                                <button class="sh-btn sh-btn--ghost sh-btn--sm" type="submit">{{ $note->status === 'open' ? 'Mark Done' : 'Reopen' }}</button>
                            </form>
                            <form method="POST" action="{{ route('admin.notes.destroy', $note) }}" data-delete-note>
                                @csrf
                                @method('DELETE')
                                <button class="sh-btn sh-btn--danger sh-btn--sm" type="submit" aria-haspopup="dialog" aria-controls="note-delete-dialog" disabled>Delete</button>
                            </form>
                        </div>
                    </div>
                </article>
            @empty
                <p>No {{ strtolower($label) }} notes.</p>
            @endforelse
            {{ $notes->links() }}
        </section>
    @endforeach
    <div id="note-delete-backdrop" class="studio-dialog-backdrop" hidden>
        <section id="note-delete-dialog" class="studio-dialog" role="dialog" aria-modal="true" aria-labelledby="note-delete-title" aria-describedby="note-delete-description" tabindex="-1">
            <h2 id="note-delete-title" class="studio-dialog__title">Delete this note?</h2>
            <p id="note-delete-description" class="studio-dialog__text">This cannot be undone.</p>
            <div class="studio-dialog__actions">
                <button id="note-delete-cancel" type="button" class="sh-btn sh-btn--ghost">Cancel</button>
                <button id="note-delete-confirm" type="button" class="sh-btn sh-btn--danger">Delete note</button>
            </div>
        </section>
    </div>
</div>
<script>
(function () {
    const backdrop = document.getElementById('note-delete-backdrop');
    const dialog = document.getElementById('note-delete-dialog');
    const cancel = document.getElementById('note-delete-cancel');
    const confirm = document.getElementById('note-delete-confirm');
    let activeForm = null;
    let submitting = false;
    function closeDialog() {
        if (submitting) return;
        backdrop.hidden = true;
        document.body.classList.remove('studio-dialog-open');
        activeForm.querySelector('button').focus();
        activeForm = null;
    }
    document.querySelectorAll('[data-delete-note]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            if (activeForm) return;
            activeForm = form;
            backdrop.hidden = false;
            document.body.classList.add('studio-dialog-open');
            cancel.focus();
        });
        form.querySelector('button').disabled = false;
    });
    cancel.addEventListener('click', closeDialog);
    document.addEventListener('keydown', function (event) {
        if (backdrop.hidden) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            closeDialog();
        } else if (event.key === 'Tab') {
            event.preventDefault();
            if (submitting) dialog.focus();
            else if (document.activeElement === cancel) confirm.focus();
            else cancel.focus();
        }
    });
    document.addEventListener('focusin', function (event) {
        if (!backdrop.hidden && !dialog.contains(event.target)) {
            (submitting ? dialog : cancel).focus();
        }
    });
    confirm.addEventListener('click', function () {
        if (!activeForm || submitting) return;
        submitting = true;
        cancel.disabled = true;
        confirm.disabled = true;
        dialog.setAttribute('aria-busy', 'true');
        dialog.focus();
        HTMLFormElement.prototype.submit.call(activeForm);
    });
})();
</script>
</x-admin.side-menu>
@endsection
