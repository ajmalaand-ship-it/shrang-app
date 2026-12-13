@props(['form' => null, 'action' => null])
@php($legal = app(\App\Services\LegalSettings::class))
@if($legal->enabled())
    @if($legal->needsAcceptance(auth()->user()))
        <input type="hidden" name="legal_version" value="{{ $legal->version() }}" @if($form) form="{{ $form }}" @endif>
    @endif
    <p class="sh-text-muted" data-legal-acceptance style="font-size:.875rem;line-height:1.55;flex-basis:100%;">
        {!! __('pages.legal.create_notice', [
            'action' => e($action ?? __('pages.legal.create_action')),
            'terms' => '<a href="'.e(\App\Services\InterfaceLinks::route('terms')).'" target="_blank" rel="noopener" style="text-decoration:underline">'.e(__('pages.legal.terms_link')).'</a>',
        ]) !!}
    </p>
@endif
