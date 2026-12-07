@props(['form' => null])
@if(app(\App\Services\LegalSettings::class)->needsAcceptance(auth()->user()))
    <div class="sh-field" data-legal-acceptance>
        <input type="hidden" name="legal_version" value="{{ app(\App\Services\LegalSettings::class)->version() }}" @if($form) form="{{ $form }}" @endif>
        <label class="sh-text">
            <input type="checkbox" name="accept_legal" value="1" required @if($form) form="{{ $form }}" @endif>
            {!! __('pages.legal.accept', [
                'terms' => '<a href="'.e(\App\Services\InterfaceLinks::route('terms')).'" target="_blank" rel="noopener">'.e(__('pages.legal.terms_link')).'</a>',
                'privacy' => '<a href="'.e(\App\Services\InterfaceLinks::route('privacy')).'" target="_blank" rel="noopener">'.e(__('pages.legal.privacy_link')).'</a>',
            ]) !!}
        </label>
    </div>
@endif
