@extends('emails.layouts.transactional')

@section('content')
<p>{{ __('pages.mail.support_message', ['name' => $ticket->name, 'subject' => \App\Services\LanguageService::usesTranslatedInterface() ? __(match ($ticket->subject) {
    'General question' => 'ui.support_subjects.general', 'Credits and payments' => 'ui.support_subjects.credits',
    'Song quality' => 'ui.support_subjects.quality', 'Account and login' => 'ui.support_subjects.account',
    'Something is broken' => 'ui.support_subjects.broken', 'Other' => 'ui.support_subjects.other',
    default => $ticket->subject,
}) : $ticket->subject]) }}</p>
@endsection
