@foreach($tools['groups'] as $group=>$actions)
    <section class="sh-card sh-song-text" id="change-{{ $group }}" data-change-panel hidden>
        <button type="button" class="song-back" data-panel-back>@include('pages.studio.partials.icon',['icon'=>'back']) {{ __('workspace.back') }}</button>
        <h2>{{ __('changes.'.$group) }}</h2>
        @if(auth()->user()->isAdmin() && !empty($tools['joined']))<p role="note">{{ __('changes.lose') }}</p>@endif
        @if($group==='music')<p>{{ __('changes.warning') }}</p>@endif
        @if($group==='longer' && $tools['full'])
            <p>{{ __('changes.full') }}</p>
        @else
            @foreach($actions as $action)
                @php
                    $restore = session('studio_restore');
                    $detail = ($restore['source'] ?? null) === $clip->id && $restore['audio'] === $audioAsset->id
                        && $restore['action'] === $action ? $restore['detail'] : null;
                @endphp
                <form method="post" action="{{ route('studio.audio.regenerate',$clip) }}" style="display:grid;gap:.6rem;margin-block:1rem;min-width:0">
                    @csrf
                    <input type="hidden" name="submission_token" value="{{ Str::uuid() }}">
                    <input type="hidden" name="song_change" value="{{ $action }}">
                    <input type="hidden" name="audio" value="{{ $audioAsset->id }}">
                    <input type="hidden" name="quoted_cost" value="{{ $tools['price'] }}">
                    @if(in_array($action,['lines','omitted']))
                        <label>{{ __('changes.'.$action) }}
                            <textarea class="sh-input"@if(auth()->user()->isAdmin()) lang="{{ str_replace('_','-',$clip->language) }}" data-song-copy @endif dir="auto" rows="4" name="detail" required maxlength="3000">{{ $detail ?? ($action==='omitted' ? $tools['missing'] : '') }}</textarea>
                        </label>
                    @elseif($group==='music' || $action==='isolate')
                        <label>{{ __('changes.'.$action) }}
                            <input class="sh-input"@if(auth()->user()->isAdmin()) lang="{{ str_replace('_','-',$clip->language) }}" data-song-copy @endif dir="auto" name="detail" required maxlength="100"@if($detail !== null) value="{{ $detail }}"@endif>
                        </label>
                    @endif
                    <button class="sh-btn sh-btn--primary" style="white-space:normal;min-height:44px">{{ __('changes.'.$action) }} · {{ $creditLabel($tools['price']) }}</button>
                </form>
            @endforeach
        @endif
    </section>
@endforeach
