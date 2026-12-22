<div class="lab-grid">
    <label>{{ __('music_lab.music') }}
        <select name="music" class="sh-input">
            @unless($source)<option value="none">{{ __('music_lab.none_music') }}</option>@endunless
            <option value="new" @selected(old('music') === 'new')>{{ __('music_lab.new_music') }}</option>
            <option value="reuse" @selected(old('music') === 'reuse' && $tracks->isNotEmpty()) @disabled($tracks->isEmpty())>{{ __('music_lab.reuse_music') }}</option>
        </select>
    </label>
    <label data-mode="reuse">{{ __('music_lab.earlier') }}
        <select class="sh-input" name="music_id">
            @foreach($tracks as $track)
                <option value="{{ $track->id }}" @selected(old('music_id') === $track->id)>{{ $track->created_at->format('M j, H:i:s') }} · {{ $track->title }}</option>
            @endforeach
        </select>
    </label>
    <label data-mode="new reuse">{{ __('music_lab.level') }}
        <select name="level" class="sh-input">
            @foreach(array_keys(\App\Services\AI\PoemMusic::LEVELS) as $level)
                <option value="{{ $level }}" @selected(old('level', 'low') === $level)>{{ __('music_lab.'.$level) }}</option>
            @endforeach
        </select>
    </label>
</div>
<label data-mode="new">{{ __('music_lab.music_text') }}
    <textarea class="sh-input" name="description" rows="3" maxlength="1000" style="height:auto" dir="auto">{{ old('description', __('music_lab.bed_'.$selected)) }}</textarea>
</label>
