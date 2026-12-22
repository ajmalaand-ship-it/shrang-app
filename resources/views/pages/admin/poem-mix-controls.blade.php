@if(isset($voiceTest['mix_error']))
    <p class="sh-notice sh-notice--danger" role="alert">{{ __('music_lab.'.$voiceTest['mix_error']) }}</p>
@endif
@if(isset($voiceTest['voice_file']))
    <a href="{{ route('admin.music-lab.audio', ['song' => $song, 'track' => 'voice', 'download' => 1]) }}">{{ __('music_lab.voice_file') }}</a>
@endif
@if(isset($voiceTest['music_id']))
    <p>{{ __('music_lab.level') }} · {{ __('music_lab.'.$voiceTest['level']) }} ·
        {{ $voiceTest['music_cost'] ? __('music_lab.music_price', ['cost' => '$'.number_format($voiceTest['music_cost'] / 1000000, 2)]) : __('music_lab.free_music') }}</p>
    <a href="{{ route('admin.music-lab.audio', ['song' => $song, 'track' => 'music', 'download' => 1]) }}">{{ __('music_lab.music_file') }}</a>
@endif
@if(auth()->id() === $song->admin_id)
    @if(isset($voiceTest['music_id']))
        <form class="lab-grid" method="post" action="{{ route('admin.music-lab.review') }}">
            @csrf
            <input type="hidden" name="submission" value="{{ Str::uuid() }}">
            <input type="hidden" name="provider" value="gemini_tts">
            <input type="hidden" name="voice_source" value="{{ $song->id }}">
            <input type="hidden" name="music" value="reuse">
            <input type="hidden" name="music_id" value="{{ $voiceTest['music_id'] }}">
            <label>{{ __('music_lab.level') }}
                <select name="level" class="sh-input">
                    @foreach(array_keys(\App\Services\AI\PoemMusic::LEVELS) as $level)
                        <option value="{{ $level }}" @selected($voiceTest['level'] === $level)>{{ __('music_lab.'.$level) }}</option>
                    @endforeach
                </select>
            </label>
            <button class="sh-btn sh-btn--primary" style="align-self:end">{{ __('music_lab.remix') }}</button>
        </form>
    @endif
    <a href="{{ route('admin.music-lab.index', ['section' => 'lab_voice', 'voice_source' => $song->id]) }}">{{ __('music_lab.reuse_voice') }}</a>
@endif
