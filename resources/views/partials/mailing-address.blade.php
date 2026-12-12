@php($postalAddress = \App\Services\Reminders::postalAddress())
@if(filled($postalAddress))
    @if($emailFooter ?? false)
        <div data-postal-address dir="ltr" lang="en" style="direction:ltr;text-align:center;margin-top:8px;color:#b9b9b9;font:12px/18px Arial,sans-serif;">{!! nl2br(e($postalAddress), false) !!}</div>
    @else
        <div style="margin-block:1.25rem;">
            <h3 class="sh-heading--sm" style="margin-bottom:.5rem;">{{ __('reminders.address') }}</h3>
            <address data-postal-address dir="ltr" lang="en" class="sh-text-muted" style="direction:ltr;text-align:left;font-style:normal;line-height:1.6;overflow-wrap:anywhere;">{!! nl2br(e($postalAddress), false) !!}</address>
        </div>
    @endif
@endif
