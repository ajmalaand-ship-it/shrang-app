@php
    $flash = session('pashto_notice');
    $notice = ($flash['card'] ?? null) === $card ? $flash : ($localNotice ?? null);
@endphp
<div id="pashto-message-{{ $card }}" aria-live="polite">
    @if(session('pashto_error_card') === $card && session('pashto_form_errors'))
        <ul class="sh-notice sh-notice--danger">
            @foreach(session('pashto_form_errors') as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    @elseif($notice)
        <p class="sh-notice sh-notice--{{ $notice['type'] }}">{{ $notice['message'] }}</p>
    @endif
</div>
