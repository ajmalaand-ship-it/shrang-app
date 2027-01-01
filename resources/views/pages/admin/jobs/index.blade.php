@extends('layouts.admin')
@section('title', 'Generation Jobs')
@section('admin-content-class', 'admin-content--table-list')
@section('content')
@php
    $menuLinks = [
        'jobs' => route('admin.jobs.index'),
        'failed_today' => route('admin.jobs.index', ['section' => 'failed_today', 'status' => 'failed']),
        'errors' => route('admin.error-messages'),
    ];
    $currentSection = request('section') === 'failed_today' ? 'failed_today' : 'jobs';
@endphp
<x-admin.side-menu :links="$menuLinks" :section="$currentSection">
@if(request()->boolean('automatic'))
<details open class="sh-card sh-card__body">
    <summary>{{ __('ui.music_style_labels.ps_automatic') }} · {{ __('automatic.switch') }}</summary>
    <form method="post" action="{{ route('admin.jobs.automatic') }}">
        @csrf
        @php $allowed=\App\Services\Pashto\Automatic::allowed(); @endphp
        @foreach(\App\Services\Pashto\Automatic::STYLES as $key)
            <label style="display:block;font-family:var(--sh-font-rtl)"><input type="checkbox" name="styles[]" value="{{ $key }}" @checked(in_array($key,$allowed,true))> {{ \App\Services\Pashto\Automatic::label($key) }}</label>
        @endforeach
        @error('styles')<p role="alert">{{ $message }}</p>@enderror
        <button class="sh-btn sh-btn--primary" type="submit">{{ __('automatic.save') }}</button>
    </form>
</details>
@else
    <a class="sh-btn sh-btn--ghost" href="{{ route('admin.jobs.index',['automatic'=>1]) }}">{{ __('automatic.switch') }}</a>
@endif
<div class="sh-card" style="margin-bottom:1.5rem;"><div class="sh-card__body">
    <form method="GET" action="{{ route('admin.jobs.index') }}" style="display:flex;gap:0.75rem;flex-wrap:wrap;align-items:end;">
        @if($currentSection === 'failed_today')
            <input type="hidden" name="section" value="failed_today">
            <input type="hidden" name="status" value="failed">
        @else
        <div class="sh-field" style="margin:0;"><label class="sh-label" for="jobs-status">Status</label><select id="jobs-status" name="status" class="sh-input"><option value="">All statuses</option>@foreach(['pending','running','done','failed','cancelled'] as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ $status === 'done' ? 'Completed' : ucfirst($status) }}</option>@endforeach</select></div>
        @endif
        <div class="sh-field" style="margin:0;"><label class="sh-label" for="jobs-provider">Provider</label><select id="jobs-provider" name="provider" class="sh-input"><option value="">All providers</option>@foreach($providers as $provider)<option value="{{ $provider }}" @selected(($filters['provider'] ?? '') === $provider)>{{ ucfirst($provider) }}</option>@endforeach</select></div>
        <div class="sh-field" style="margin:0;"><label class="sh-label" for="jobs-type">Job type</label><select id="jobs-type" name="type" class="sh-input"><option value="">All types</option>@foreach($jobTypes as $key => $class)<option value="{{ $key }}" @selected(($filters['type'] ?? '') === $key)>{{ ucfirst($key) }}</option>@endforeach</select></div>
        <div class="sh-field" style="margin:0;min-width:min(240px,100%);"><label class="sh-label" for="jobs-search">Job ID / Clip</label><input id="jobs-search" name="search" class="sh-input" maxlength="100" value="{{ $filters['search'] ?? '' }}" placeholder="Job ID or clip title"></div>
        <button class="sh-btn sh-btn--primary" type="submit">Filter</button><a href="{{ route('admin.jobs.index') }}" class="sh-btn sh-btn--ghost">Clear</a>
    </form>
</div></div>
<div class="sh-card">
    <div class="sh-card__header">Jobs <span class="sh-badge">{{ $jobs->total() }}</span></div>
    <div class="sh-card__body job-list" style="padding:0;overflow-x:auto;">
        <style>
            .job-list .admin-table {width:100%;min-width:1200px;table-layout:fixed}
            .job-list .admin-table :is(th,td) {white-space:normal;overflow-wrap:anywhere;padding:.65rem .5rem;text-align:start;vertical-align:top}
            .job-list [hidden] {display:none!important}
            .job-list pre {white-space:pre-wrap;overflow-wrap:anywhere;overflow:auto}
            .job-list .sh-badge,.job-list .sh-btn {white-space:normal;max-width:100%}
            .job-list .job-fields code {font-size:12px}
            .job-list .job-fields {display:block;margin-top:.5rem;font-size:.78rem;line-height:1.5}
            .job-list {container-type:inline-size}
            .job-list .job-detail-body {position:sticky;left:.5rem;max-width:calc(100cqi - 1rem)}
            .job-list .admin-table th {font-size:.72rem;overflow-wrap:normal}
            .job-list details {padding:.5rem 0}
            .job-list summary {cursor:pointer}
        </style>
        <table class="admin-table">
            <colgroup>
                @foreach([12, 16, 11, 11, 9, 7, 7, 8, 11, 8] as $width)
                    <col style="width:{{ $width }}%">
                @endforeach
            </colgroup>
            <thead><tr><th>Job / Clip</th><th>Failure Reason</th><th>Action</th><th>User</th><th>Generation Type</th><th>Provider</th><th>Status</th><th>Attempts</th><th>Timeline</th><th>Duration</th></tr></thead>
            <tbody>
                @forelse($jobs as $job)
                    @php
                        $sentMusic = $job->user?->isAdmin() ? \App\Services\Pashto\ManualMusic::sent($job->request_metadata ?? []) : null;
                        $type = array_search($job->job_class, $jobTypes, true);
                        $duration = $job->started_at && $job->completed_at && $job->completed_at->greaterThanOrEqualTo($job->started_at)
                            ? $job->started_at->diffInSeconds($job->completed_at) : null;
                    @endphp
                    <tr id="job-{{ $job->id }}">
                        <td>
                            <button type="button" class="sh-btn sh-btn--ghost sh-btn--sm" aria-expanded="false"
                                    aria-controls="details-{{ $job->id }}">{{ __('admin_sections.details') }}</button>
                            <div style="font-weight:500;font-size:0.875rem;">{{ $job->clip?->title ?? '—' }}</div><div class="sh-text-muted" style="font-size:0.75rem;">{{ substr($job->id, 0, 8) }}…</div>
                            @foreach($job->request_metadata['picture_checks'] ?? [] as $check)
                                <div style="white-space:normal">
                                    {{ __('picture_check.label') }}:
                                    @foreach($check['faults'] as $n => $fault)
                                        @if($n + 1 < $check['attempt']){{ __('picture_check.again') }} · @endif
                                        {{ __('picture_check.'.$fault) }} ·
                                    @endforeach
                                    @if(in_array($check['result'], ['good', 'unchecked'], true)){{ __('picture_check.'.$check['result']) }}@endif
                                    <bdi>+{{ !empty($check['partial']) ? '≥' : '' }}${{ number_format($check['usd'], 6) }}</bdi>
                                </div>
                            @endforeach
                            @if(!empty($job->request_metadata['pronunciation_off']))<p>{{ __('automatic.off') }}</p>@endif
                            @if($choice=$job->request_metadata['automatic']??null)
                                @include('pages.studio.partials.automatic',['choice'=>$choice,'details'=>true])
                            @endif
                            @if($sentMusic)
                                <details data-performance><summary>{{ Str::before($sentMusic, '.') }}</summary><div dir="auto" style="white-space:pre-line;overflow-wrap:anywhere">{{ $sentMusic }}</div></details>
                            @elseif(empty($job->request_metadata['music_library']['custom_music']) && isset($job->request_metadata['performance']))
                                <div data-performance style="white-space:normal;overflow-wrap:anywhere;color:var(--sh-orange);font-weight:600">@if(($job->request_metadata['effective_model'] ?? 'lyria-4') !== 'lyria-4')Lyria 4 · @endif{{ \App\Services\Pashto\Performance::summary($job->request_metadata['performance']) }}</div>
                            @endif
                            @if(isset($job->request_metadata['scene_style']))
                                <strong>{{ __('scenes.'.$job->request_metadata['scene_style']) }}</strong>
                                @foreach($job->request_metadata['scene_calls'] ?? [] as $call)
                                    <small class="job-fields">{{ $call['model'] }} · {{ $call['usd'] === null ? '—' : '$'.number_format($call['usd'], 6) }}</small>
                                @endforeach
                                @if(isset($job->request_metadata['scene_descriptions']))
                                    @foreach(decrypt($job->request_metadata['scene_descriptions']) as $description)
                                        <p data-private dir="auto">{{ $description }}</p>
                                    @endforeach
                                @endif
                                <small>{{ $job->request_metadata['scene_failure'] ?? '' }}</small>
                            @endif
                            @if($job->clip)
                                @php
                                    $inFeed = $job->user && ! $job->user->is_test && ! $job->user->deletion_started_at
                                        && ! in_array($job->user->role, \App\Models\User::SHOWCASE_TEAM_ROLES, true)
                                        && ($job->request_metadata['source'] ?? null) !== \App\Services\GenerationOutcome::EXPERIMENT;
                                    $songUrl = $inFeed ? route('admin.user-songs.index', ['job' => $job->id])
                                        : route('admin.clips.index', ['clip' => $job->clip_id]);
                                @endphp
                                <div style="display:flex;gap:0.35rem;flex-wrap:wrap;margin-top:0.35rem;">
                                    @can('view', $job->clip)
                                        <a href="{{ route('studio.show', $job->clip) }}" class="sh-btn sh-btn--sm sh-btn--ghost">Studio</a>
                                    @endcan
                                    <a href="{{ $songUrl }}" class="sh-btn sh-btn--sm sh-btn--ghost">{{ __('admin_sections.open_song') }}</a>
                                </div>
                            @endif
                        </td>
                        <td>
                            @if($job->status === 'failed')
                                @php
                                    $code = \App\Services\FailurePresentationService::safeFailureCode(\App\Services\JobFailureDetails::evidence($job));
                                    $fields = \App\Services\JobFailureDetails::fields($job);
                                @endphp
                                <strong>{{ $job->request_metadata['studio_check']['rejection']??$job->request_metadata['studio_problem']??$job->operational_reason }}</strong>
                                <small class="job-fields">{{ __('admin_sections.failure_code') }}: <code>{{ $job->request_metadata['studio_check']['rejection']??$job->request_metadata['studio_problem']??$code }}</code></small>
                                <small class="job-fields">
                                    @forelse($fields as $key => $value)
                                        <code>{{ $key }}={{ $value }}</code><br>
                                    @empty
                                        {{ __('admin_sections.no_reason') }}
                                    @endforelse
                                </small>
                            @else—@endif
                        </td>
                        <td>
                            @if($job->status !== 'failed')
                                —
                            @elseif($code === 'known_work')
                                {{ __('admin_sections.edit_known') }}
                            @elseif(! \App\Services\GenerationRetryService::hasReplay($job))
                                <button type="button" class="sh-btn sh-btn--sm sh-btn--ghost" disabled>↺ Retry not available</button>
                                <div class="sh-text-muted" style="font-size:0.75rem;margin-top:0.25rem;">This job cannot be safely retried because its original generation details are incomplete.</div>
                            @else
                                @can('retry', $job)
                                    <form method="POST" action="{{ route('progress.retry', $job) }}">
                                        @csrf
                                        <button class="sh-btn sh-btn--sm sh-btn--ghost">{{ __('admin_sections.retry_job') }}</button>
                                    </form>
                                @else
                                    {{ __('admin_sections.owner_retry') }}
                                @endcan
                            @endif
                        </td>
                        <td style="font-size:0.85rem;">@if($job->user)<a href="{{ route('admin.users.show', $job->user) }}">{{ $job->user->name }}</a><div class="sh-text-muted" style="font-size:0.75rem;">{{ $job->user->email }}</div>@else—@endif</td>
                        <td><span class="sh-badge">{{ $type === 'bed' ? 'Bed Music' : ($type ? ucfirst($type) : class_basename($job->job_class)) }}</span></td><td><span class="sh-badge">{{ $job->ai_provider ?: '—' }}</span>
                            <div>{{ $job->request_metadata['effective_model'] ?? $job->request_metadata['music_generation_attempts'][0]['requested_model_id'] ?? $job->request_metadata['song_outbound_attempts'][0]['mode']['model'] ?? '' }}</div>
                            @if(isset($job->request_metadata['letter_singer']))
                                <div>Letter sounds · {{ $job->request_metadata['letter_singer'] === 'four' ? 'New singer (Lyria 4)' : 'Old singer' }}</div>
                            @endif
                        </td>
                        <td><span class="sh-badge sh-badge--status-{{ $job->status === 'done' ? 'ready' : ($job->status === 'failed' ? 'failed' : 'processing') }}">{{ $job->status === 'done' ? 'Completed' : ucfirst($job->status) }}</span>@if($job->attention_state)<div><span class="sh-badge sh-badge--status-failed" style="margin-top:0.35rem;">{{ $job->attention_state === 'stale' ? 'Stale' : 'Needs attention' }}</span></div>@endif</td>
                        <td>{{ $job->attempts }}
                            @if(($job->request_metadata['source'] ?? null) === \App\Services\GenerationOutcome::EXPERIMENT)
                                <span class="sh-badge">Admin experiment</span>
                            @endif
                        </td>
                        <td style="font-size:0.75rem;white-space:nowrap;"><div>Queued: {{ $job->created_at?->format('Y-m-d H:i:s') ?? '—' }}</div><div>Started: {{ $job->started_at?->format('Y-m-d H:i:s') ?? '—' }}</div><div>Finished: {{ $job->completed_at?->format('Y-m-d H:i:s') ?? '—' }}</div></td>
                        <td>{{ $duration === null ? '—' : $duration.'s' }}
                            @foreach($usageByJob->get($job->id,[]) as $usage)
                                <div>{{ $usage->latency_ms ?? '—' }} ms · {{ is_null($usage->provider_cost_usd)?'—':'$'.number_format($usage->provider_cost_usd,4) }}</div>
                            @endforeach
                            @if($check=$job->request_metadata['studio_check']??null)
                                @if(isset($job->request_metadata['studio_return']) && auth()->id()===$job->user_id)<a href="{{ route('owner.listen',['job-'.$job->id]) }}">{{ __('preview.listen') }}</a>@endif
                                <div>{{ $check['original'] }} s → {{ $check['returned'] }} s · {{ $check['peak']??'—' }}</div>
                            @endif
                            @if(isset($job->request_metadata['studio_sent']))
                                <div title="{{ __('preview.time') }}">@foreach([$job->request_metadata['studio_sent'],$job->request_metadata['studio_received']??null,$job->request_metadata['studio_audit']['verified_at']??null] as $step)
                                    {{ $step ? substr($step,11,8) : '—' }} @unless($loop->last)→@endunless
                                @endforeach</div>
                            @endif
                        </td>
                    </tr>
                    <tr id="details-{{ $job->id }}" hidden>
                        <td colspan="10"><div class="job-detail-body">
                            @if(isset($job->request_metadata['studio_reply']) && auth()->id() === $job->user_id && auth()->user()->isAdmin())
                                <details style="white-space:normal;max-width:min(75vw,54rem)" data-ph-sensitive>
                                    <summary class="sh-btn sh-btn--ghost">{{ __('studio_change.trace') }} · {{ $job->request_metadata['studio_change']['action'] ?? '' }}</summary>
                                    <pre dir="ltr" style="white-space:pre-wrap;overflow-wrap:anywhere;max-height:60vh;overflow:auto">{{ json_encode(decrypt($job->request_metadata['studio_reply']), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                </details>
                            @endif
                            @if(isset($job->request_metadata['line_trace']) && auth()->id() === $job->user_id && auth()->user()->isAdmin())
                                <details style="white-space:normal;max-width:min(75vw,54rem)">
                                    <summary class="sh-btn sh-btn--ghost">{{ __('changes.fix') }} · {{ __('studio_change.trace') }}</summary>
                                    <pre dir="ltr" style="white-space:pre-wrap;overflow-wrap:anywhere;max-height:60vh;overflow:auto">{{ json_encode(decrypt($job->request_metadata['line_trace']),JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES) }}</pre>
                                </details>
                            @endif
                            @if($music = $job->request_metadata['music_library'] ?? null)
                                <p><strong>{{ __('library.title') }}</strong>
                                    @if(isset($music['name'])) <bdi>{{ $music['name'] }}</bdi> · {{ __('library.'.$music['mode']) }} @endif
                                    @if(isset($music['reason'])) {{ __('library.'.$music['reason']) }} @endif
                                </p>
                            @elseif($job->job_class === \App\Jobs\GenerateSongJob::class && !isset($job->request_metadata['narration']))
                                <p>{{ __('library.title') }} · {{ __('library.off') }}</p>
                            @endif
                            @if($sentMusic)
                                <p class="sh-card" dir="auto" style="padding:1rem;white-space:pre-line;overflow-wrap:anywhere">{{ $sentMusic }}</p>
                            @elseif(empty($music['custom_music']) && ($pick = $job->request_metadata['performance'] ?? null))
                                <p class="sh-card" style="padding:1rem;white-space:normal"><strong>{{ \App\Services\Pashto\Performance::summary($pick) }}</strong></p>
                            @endif
                            @if(isset($job->request_metadata['owner_pronounce']))
                                <p>{{ __('song_edit.'.($job->request_metadata['owner_pronounce'] ? 'on' : 'off')) }}</p>
                            @endif
                            <div>{{ __('admin_sections.job_id') }}: {{ $job->id }}</div>
                            @if($job->ai_provider === 'gemini_tts' && $job->clip)
                                <p>{{ __('narration.original') }}</p><pre dir="auto">{{ $job->clip->lyrics_input }}</pre>
                                <p>{{ __('narration.sent') }}</p>
                                <pre dir="auto">{{ isset($job->request_metadata['narration_sent']) ? decrypt($job->request_metadata['narration_sent']) : ($job->status === 'done' ? $job->clip->lyrics_input : '—') }}</pre>
                            @endif
                            @php $safeFields = \App\Services\JobFailureDetails::safeFields($job->request_metadata['failure']['provider_fields'] ?? []); @endphp
                            @foreach(['prompt_ratings', 'candidate_ratings'] as $group)
                                @foreach($safeFields[$group] ?? [] as $rating)
                                    <div><code>{{ $group }}: {{ json_encode($rating) }}</code></div>
                                @endforeach
                            @endforeach
                            @foreach($job->request_metadata['music_generation_attempts'] ?? [] as $trace)
                                <div>{{ __('admin_sections.requested_model') }}: {{ $trace['requested_model_id'] ?? '—' }}
                                    · {{ __('admin_sections.reported_model') }}: {{ $trace['reported_model_identity'] ?? '—' }}</div>
                            @endforeach
                            @if($notes = $attemptNotes->get($job->id))
                                <details>
                                    <summary>Provider attempt notes ({{ $notes->count() }})</summary>
                                    <ul>
                                        @foreach($notes as $note)
                                            <li>{{ $note->created_at?->format('H:i:s') }} UTC · {{ $note->model ?? $note->provider }} · {{ $note->finish_reason }} · {{ $job->request_metadata['studio_problem'] ?? \App\Services\FailurePresentationService::safeFailureCode($note->error_code ?? $note->status) }}</li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                            @php
                                $outboundAttempts = $job->request_metadata['song_outbound_attempts'] ?? [];
                                $sentLyrics = $job->request_metadata['lyrics_sent_to_lyria'] ?? null;
                                $socialSections = collect($outboundAttempts)->last()['social_sections'] ?? [];
                                $sentSections = \App\Services\Pashto\SongShape::sections($sentLyrics ?? collect($outboundAttempts)->last()['lyrics'] ?? '');
                            @endphp
                            @if($sentSections)
                                <p>{{ __('admin_song.shape') }}</p>
                                <p dir="ltr">{{ implode(' → ', $sentSections) }}</p>
                            @endif
                            @if($socialSections)
                                <p>{{ __('admin_song.source_lines') }}</p>
                                <p dir="ltr">{{ implode(' → ', $socialSections) }}</p>
                            @endif
                            @if($outboundAttempts)
                                <details>
                                    <summary>Lyria requests ({{ count($outboundAttempts) }})</summary>
                                    @isset($job->request_metadata['song_first_lyrics']['lines'])
                                        <p>First request · {{ $job->request_metadata['song_first_lyrics']['lines'] }} lines kept</p>
                                    @endisset
                                    @if($retry = $job->request_metadata['song_content_retry'] ?? null)
                                        <p>Retry: {{ $retry['type'] }} · {{ $retry['result'] }} @if(!empty($retry['lines'])) · {{ $retry['lines'] }} lines kept @endif</p>
                                    @endif
                                    @foreach($outboundAttempts as $attempt)
                                        <h4>Attempt {{ $attempt['attempt'] }} · {{ $attempt['mode']['model'] }} · @if(isset($attempt['recording_reason'])){{ __('library.'.$attempt['recording_reason']) }} (HTTP {{ $attempt['http_status'] }})@else{{ $attempt['result'] ?? 'Request recorded' }}@endif</h4>
                                        <p>Lyrics</p><pre dir="auto" style="white-space:pre-wrap">{{ $attempt['lyrics'] }}</pre>
                                        <p>Prompt</p><pre dir="auto" style="white-space:pre-wrap">{{ $attempt['prompt'] }}</pre>
                                    @endforeach
                                </details>
                            @endif
                            @if(!empty($job->request_metadata['pronunciation']['conversion']))
                                <p>{{ __('admin_pronunciation.converted') }}</p>
                            @endif
                            @if(!empty($job->request_metadata['pronunciation']['issues']))
                                <p>{{ __('admin_pronunciation.partial') }}</p>
                                <ul>
                                    @foreach($job->request_metadata['pronunciation']['issues'] as $issue)
                                        <li>{{ $issue }}</li>
                                    @endforeach
                                </ul>
                            @endif
                            @if($poem = $job->request_metadata['poem_language'] ?? null)
                                @php $songNames = app(\App\Services\LanguageService::class)->generationLanguages(); @endphp
                                <p>{{ __('poem_language.'.($poem['override'] ? 'chosen' : 'language')) }}
                                    @if($poem['selected'] !== $poem['language'])
                                        {{ $songNames[$poem['selected']]['english'] ?? $poem['selected'] }} →
                                    @endif
                                    {{ $songNames[$poem['language']]['english'] ?? $poem['language'] }}
                                </p>
                            @endif
                            @if(array_key_exists('detected_language', $job->request_metadata ?? []))
                                <p>{{ __('create_smart.detected') }} {{ $job->request_metadata['detected_language'] ?? __('create_smart.unsure') }}</p>
                                @if(($job->request_metadata['singing_language'] ?? null) !== ($job->request_metadata['selected_language'] ?? null))
                                    @php $names = ['ps' => 'Pashto', 'fa_af' => 'Dari', 'fa' => 'Farsi', 'fa_ir' => 'Farsi', 'ur' => 'Urdu']; @endphp
                                    <p>{{ __('admin_pronunciation.from_words', ['language' => $names[$job->request_metadata['singing_language']], 'selected' => $names[$job->request_metadata['selected_language']]]) }}</p>
                                @endif
                                @if($job->request_metadata['pashto_skipped_for_language'] ?? false)<p>{{ __('create_smart.skipped') }}</p>@endif
                            @endif
                            @if($job->request_metadata['has_writer_source'] ?? false)
                                @php
                                    $writerSource = $job->retry_request['input']['writer_source'] ?? null;
                                @endphp
                                @if($writerSource)
                                    <details>
                                        <summary>{{ __('create_smart.writer_chain') }}</summary>
                                        <p>{{ __('create_smart.idea_label') }}</p>
                                        <pre dir="auto" class="user-song-original-lyrics">{{ $writerSource['idea'] }}</pre>
                                        <p>{{ __('create_smart.ai_lyrics') }}</p>
                                        <pre dir="auto" class="user-song-original-lyrics">{{ $writerSource['lyrics'] }}</pre>
                                    </details>
                                @endif
                            @endif
                            @if(($filters['search'] ?? '') === $job->id && $job->clip?->user_id === $job->user_id && filled($job->clip?->lyrics_input))
                                <details>
                                    <summary>{{ __('user_songs.original_lyrics') }}</summary>
                                    <pre dir="auto" class="user-song-original-lyrics">{{ $job->clip->lyrics_input }}</pre>
                                </details>
                            @endif
                            @if($dariPronunciation = $job->request_metadata['dari_pronunciation'] ?? null)
                                <p>{{ __('admin_pronunciation.title') }} · {{ __('admin_pronunciation.'.$dariPronunciation['status']) }} · {{ __('admin_pronunciation.hits', ['count' => $dariPronunciation['dictionary_hits']]) }}
                                    @if(isset($dariPronunciation['completeness'])) · {{ __('admin_pronunciation.complete', ['percent' => $dariPronunciation['completeness']]) }} @endif
                                    @if(isset($dariPronunciation['letter_rule_words'])) · {{ __('admin_pronunciation.letter_words', ['count' => $dariPronunciation['letter_rule_words']]) }} @endif
                                    @if($dariPronunciation['fallback_provider'] ?? false) · {{ __('admin_pronunciation.fallback_provider') }} @endif
                                    @if($dariPronunciation['fallback']) · {{ __('admin_pronunciation.fallback') }} @endif
                                </p>
                                @foreach($dariPronunciation['two_meanings'] ?? [] as $choice)
                                    @include('pages.admin.partials.meaning-choice')
                                @endforeach
                            @endif
                            @if($singing = $job->request_metadata['pashto_singing'] ?? null)
                                <details>
                                    <summary>Pashto singing text
                                        @if($singing['marking']['completeness'] !== null)
                                            · {{ $singing['marking']['completeness'] }}% complete
                                        @endif
                                    </summary>
                                    <p>Original lyrics</p>
                                    <pre lang="ps" dir="rtl" style="white-space:pre-wrap">{{ $singing['original'] }}</pre>
                                    <p>Lyrics sent to Lyria</p>
                                    <pre lang="ps" dir="auto" style="white-space:pre-wrap">{{ $sentLyrics ?? ($sentMusic ? collect($outboundAttempts)->last()['lyrics'] : $singing['lyrics']) }}</pre>
                                    @if($preview = app(\App\Services\Pashto\ArrangementPreview::class)->forJob($job->request_metadata))
                                        <details>
                                            <summary>Compare with the current arrangement</summary>
                                            <p>Sent order · {{ implode(' · ', $sentMusic ? $sentSections : ($singing['social_sections'] ?? [])) }}</p>
                                            <p>Current order · {{ implode(' · ', $preview['sections']) }}</p>
                                            <pre lang="ps" dir="rtl" style="white-space:pre-wrap">{{ $preview['lyrics'] }}</pre>
                                        </details>
                                    @endif
                                    @if(array_key_exists('dictionary_words', $singing))
                                        @include('pages.admin.partials.pashto-dictionary-words', ['entries' => $singing['dictionary_words']])
                                    @endif
                                    @if(isset($singing['letters_swapped']))
                                        @foreach($singing['marking']['two_meanings'] ?? [] as $choice)
                                            @include('pages.admin.partials.meaning-choice')
                                        @endforeach
                                        <p>Letters swapped · {{ $singing['letters_swapped'] }}</p>
                                        @php
                                            // Hide the retired entry without rewriting saved job metadata.
                                            $sentRules = \Illuminate\Support\Arr::except($singing['marking']['rules_sent'], 'spoken-s');
                                            $localRules = \Illuminate\Support\Arr::except($singing['marking']['local_rules'] ?? [], 'spoken-s');
                                        @endphp
                                        <p>Harakat rules sent</p>
                                        <ul>
                                            @forelse($sentRules as $rule)
                                                <li><bdi dir="auto">{{ $rule['text'] }}</bdi>
                                                    @if($rule['example']) <bdi lang="ps" dir="rtl">{{ $rule['example'] }}</bdi>@endif
                                                </li>
                                            @empty
                                                <li>None</li>
                                            @endforelse
                                        </ul>
                                        @if($localRules)
                                            <p>{{ __('admin_pronunciation.spoken_local') }}</p>
                                            <ul>
                                                @foreach($localRules as $rule)
                                                    <li>{{ $rule['text'] }} <bdi lang="ps" dir="rtl">{{ $rule['example'] }}</bdi></li>
                                                @endforeach
                                            </ul>
                                        @endif
                                        <p>Letter sound notes sent</p>
                                        <ul>
                                            @forelse($singing['marking']['letter_notes_sent'] as $letter => $note)
                                                <li><bdi lang="ps" dir="rtl">{{ $letter }}</bdi> · <bdi dir="auto">{{ $note }}</bdi></li>
                                            @empty
                                                <li>None</li>
                                            @endforelse
                                        </ul>
                                    @endif
                                    <ol>
                                        @foreach($singing['marking']['chunks'] as $chunk)
                                            <li>{{ $chunk['provider'] ? ucfirst($chunk['provider']) : ($chunk['attempts'] ? 'Plain fallback' : 'Original marks') }}
                                                · {{ $chunk['completeness'] ?? '—' }}%
                                                @foreach($chunk['attempts'] as $attempt)
                                                    <div>{{ ucfirst($attempt['provider']) }} · {{ $attempt['top_up'] ? 'Top-up' : 'Marking' }} · {{ $attempt['code'] ?? 'Valid response' }}
                                                        @if($attempt['repaired']) · Marks carried over @endif
                                                    </div>
                                                @endforeach
                                            </li>
                                        @endforeach
                                    </ol>
                                </details>
                            @elseif(is_string($sentLyrics))
                                <details>
                                    <summary>Lyrics sent to Lyria</summary>
                                    <pre dir="auto" style="white-space:pre-wrap;min-width:14rem">{{ $sentLyrics }}</pre>
                                </details>
                            @endif
                            @if($providerText = $job->request_metadata['provider_lyrics_text'] ?? [])
                                <details>
                                    <summary>Lyria returned text</summary>
                                    @foreach($providerText as $text)
                                        <pre dir="auto" style="white-space:pre-wrap;min-width:14rem">{{ $text }}</pre>
                                    @endforeach
                                </details>
                            @endif
                        </div></td>
                    </tr>
                @empty<tr><td colspan="10" style="text-align:center;color:var(--sh-text-muted);padding:2rem;">No jobs found.</td></tr>@endforelse
            </tbody>
        </table>
        <script>
            document.querySelectorAll('.job-list button[aria-controls]').forEach(button => {
                button.addEventListener('click', () => {
                    const row = document.getElementById(button.getAttribute('aria-controls'));
                    row.hidden = !row.hidden;
                    button.setAttribute('aria-expanded', String(!row.hidden));
                });
            });
        </script>
        <div style="padding:1rem;">{{ $jobs->links() }}</div>
    </div>
</div>
</x-admin.side-menu>
@endsection
