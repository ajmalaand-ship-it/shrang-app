@extends('layouts.admin')
@section('title', 'Edit note')
@section('content')
<div class="sh-page-wrap">
    <section class="sh-card sh-section">
        <div class="sh-card__header">Edit note</div>
        <div class="sh-card__body">
            <form method="POST" action="{{ route('admin.notes.update', $note) }}">
                @csrf
                @method('PUT')
                @include('pages.admin.notes._fields')
                <button class="sh-btn sh-btn--primary" type="submit">Save note</button>
                <a class="sh-btn sh-btn--ghost" href="{{ route('admin.notes.index') }}">Cancel</a>
            </form>
        </div>
    </section>
</div>
@endsection
