@php
    $change = \App\Services\StudioChange::active($clip);
    $earlier = $clip->mediaAssets()->where('user_id',auth()->id())->where('type','song_audio')->where('is_primary',false)
        ->where(fn($q)=>$q->whereNotNull('generation_job_id')->orWhere('metadata->unlinked_original',true))->whereNotNull('metadata->take')->where('lifecycle_status','ready')
        ->when($change,fn($q)=>$q->where('generation_job_id','!=',$change->id))->latest()->get();
@endphp
@if($earlier->isNotEmpty())
    <details class="sh-card sh-card__body" style="margin-block:12px">
        <summary class="sh-btn">{{ __('song_edit.history') }}</summary>
        @foreach($earlier as $take)
            <form method="post" action="{{ route('studio.earlier',[$clip,$take]) }}" style="margin-block:16px">
                @csrf
                <small>{{ \App\Services\InterfaceFormat::date($take->created_at,'M j, Y H:i') }}</small>
                @if(auth()->user()->isAdmin() && !empty($take->metadata['joined']))<small>{{ __('changes.joined') }}</small>@endif
                @include('pages.studio.partials.version-player',['recording'=>$take])
                <button class="sh-btn sh-btn--ghost">{{ __('song_edit.back') }}</button>
            </form>
        @endforeach
    </details>
@endif
