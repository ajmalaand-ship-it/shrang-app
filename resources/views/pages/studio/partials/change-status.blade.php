@php
    $change = \App\Services\StudioChange::active($clip);
    $lastChange = $change ?: \App\Models\GenerationJob::where('user_id',$clip->user_id)
        ->where('request_metadata->studio_change->source',$clip->id)->latest()->orderByRaw("case when status = 'done' then 0 else 1 end")->first();
@endphp
@if($change)
    @php($readyChange = $change->status === 'done')
    <div class="sh-card sh-card__body" style="display:flex;gap:12px;flex-wrap:wrap;justify-content:space-between;align-items:center;margin-block:12px" role="status">
        <strong>{{ $readyChange ? __('studio_change.ready') : __('ui.progress.processing') }}</strong>
        <a class="sh-btn sh-btn--primary" href="{{ \App\Services\StudioChange::destination($change) }}">{{ $readyChange ? __('studio_change.choose') : __('ui.progress.view') }}</a>
    </div>
    <script>
    document.addEventListener('click',event=>{
        if(event.target.closest('[data-change-card]:not([data-change-card="studio-reel-creation"]),[data-open-cover]')){
            event.preventDefault();
            event.stopImmediatePropagation();
            location.assign(@json(\App\Services\StudioChange::destination($change)));
        }
    },true)
    </script>
@elseif($lastChange?->status === 'failed')
    <p role="status" class="sh-card sh-card__body">{{ \App\Services\StudioChange::failure($lastChange) }} @if(($lastChange->request_metadata['studio_change']['action']??'')!=='fix')<a class="sh-btn sh-btn--ghost" href="{{ route('progress.edit',$lastChange) }}">{{ __('ui.progress.retry') }}</a>@endif
    </p>
@endif
