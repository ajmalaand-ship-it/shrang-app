        @if($clip->moderation_status === 'hidden')
            <p role="status">{{ __('publication.removed') }}</p>
        @endif
        @php
            $retention = app(\App\Services\FileRetention::class);
            $deadline = $retention->availableUntil($clip);
        @endphp
        @if($deadline && !$clip->file_expiry_started_at && $retention->options()['enabled'] && !$retention->protectedOwner($clip->user))
            @php $days = max(0, (int) ceil(now()->diffInDays($deadline, false))); @endphp
            <div class="sh-card studio-saving-card"><div class="sh-card__body">
                <p>{{ trans_choice('studio_design.private_countdown', $days, ['days' => $days]) }}</p>
            </div></div>
        @endif
