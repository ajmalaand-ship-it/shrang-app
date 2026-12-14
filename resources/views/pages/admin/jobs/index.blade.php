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
            .job-list tbody tr[id] {display:grid;grid-template-columns:repeat(auto-fit,minmax(min(160px,100%),1fr));border-bottom:1px solid var(--sh-border)}
            .job-list table,.job-list tbody{display:block;min-width:0;width:100%}
            .job-list thead{position:absolute;width:1px;clip-path:inset(50%);height:1px;overflow:hidden}
            .job-list tr[id] td{min-width:0;overflow-wrap:anywhere;white-space:normal!important;max-width:none!important}
            .job-list tr[id] td::before{display:block;content:attr(data-heading);color:var(--sh-text-muted);font-size:12px;margin-bottom:6px}
            .job-list tr[id] td:nth-child(6){grid-column:1/-1}
            .job-list tr[id]:has([aria-expanded=false]) td:nth-child(n+6){display:none}
            .job-list pre{overflow:auto}
        </style>
        <table class="admin-table">
            <thead><tr><th>Job / Clip</th><th>User</th><th>Generation Type</th><th>Provider</th><th>Status</th><th>Attempts</th><th>Timeline</th><th>Duration</th><th>Failure Reason</th><th>Action</th></tr></thead>
            <tbody>
                @forelse($jobs as $job)
                    @php
                        $type = array_search($job->job_class, $jobTypes, true);
                        $duration = $job->started_at && $job->completed_at && $job->completed_at->greaterThanOrEqualTo($job->started_at)
                            ? $job->started_at->diffInSeconds($job->completed_at) : null;
                    @endphp
                    <tr id="job-{{ $job->id }}">
                        <td>
                            <button type="button" class="sh-btn sh-btn--ghost sh-btn--sm" aria-expanded="false"
                                    onclick="this.setAttribute('aria-expanded', this.getAttribute('aria-expanded') !== 'true')">{{ __('admin_sections.details') }}</button>
                            <div style="font-weight:500;font-size:0.875rem;">{{ $job->clip?->title ?? '—' }}</div><div class="sh-text-muted" style="font-size:0.75rem;">{{ substr($job->id, 0, 8) }}…</div>
                            @if($job->clip)<div style="display:flex;gap:0.35rem;flex-wrap:wrap;margin-top:0.35rem;">@can('view', $job->clip)<a href="{{ route('studio.show', $job->clip) }}" class="sh-btn sh-btn--sm sh-btn--ghost">Studio</a>@endcan<a href="{{ route('admin.clips.index', ['title' => $job->clip->title]) }}" class="sh-btn sh-btn--sm sh-btn--ghost">Admin Clips</a></div>@endif
                        </td>
                        <td style="font-size:0.85rem;">@if($job->user)<a href="{{ route('admin.users.show', $job->user) }}">{{ $job->user->name }}</a><div class="sh-text-muted" style="font-size:0.75rem;">{{ $job->user->email }}</div>@else—@endif</td>
                        <td><span class="sh-badge">{{ $type === 'bed' ? 'Bed Music' : ($type ? ucfirst($type) : class_basename($job->job_class)) }}</span></td><td><span class="sh-badge">{{ $job->ai_provider ?: '—' }}</span></td>
                        <td><span class="sh-badge sh-badge--status-{{ $job->status === 'done' ? 'ready' : ($job->status === 'failed' ? 'failed' : 'processing') }}">{{ $job->status === 'done' ? 'Completed' : ucfirst($job->status) }}</span>@if($job->attention_state)<div><span class="sh-badge sh-badge--status-failed" style="margin-top:0.35rem;">{{ $job->attention_state === 'stale' ? 'Stale' : 'Needs attention' }}</span></div>@endif</td>
                        <td>{{ $job->attempts }}
                            @if(($job->request_metadata['source'] ?? null) === \App\Services\GenerationOutcome::EXPERIMENT)
                                <span class="sh-badge">Admin experiment</span>
                            @endif
                            @if($notes = $attemptNotes->get($job->id))
                                <details>
                                    <summary>Provider attempt notes ({{ $notes->count() }})</summary>
                                    <ul>
                                        @foreach($notes as $note)
                                            <li>{{ $note->created_at?->format('H:i:s') }} UTC · {{ $note->provider }} · {{ \App\Services\FailurePresentationService::safeFailureCode($note->error_code ?? $note->status) }}</li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                            @if($outboundAttempts = $job->request_metadata['song_outbound_attempts'] ?? [])
                                <details>
                                    <summary>Lyria requests ({{ count($outboundAttempts) }})</summary>
                                    @if($selection = $job->request_metadata['song_first_lyrics'] ?? null)
                                        <p>First request · {{ $selection['lines'] }} lines kept</p>
                                    @endif
                                    @if($retry = $job->request_metadata['song_content_retry'] ?? null)
                                        <p>Retry: {{ $retry['type'] }} · {{ $retry['result'] }} @if(!empty($retry['lines'])) · {{ $retry['lines'] }} lines kept @endif</p>
                                    @endif
                                    @foreach($outboundAttempts as $attempt)
                                        <h4>Attempt {{ $attempt['attempt'] }} · {{ $attempt['mode']['model'] }} · {{ $attempt['result'] ?? 'Request recorded' }}</h4>
                                        <p>Lyrics</p><pre dir="auto" style="white-space:pre-wrap">{{ $attempt['lyrics'] }}</pre>
                                        <p>Prompt</p><pre dir="auto" style="white-space:pre-wrap">{{ $attempt['prompt'] }}</pre>
                                    @endforeach
                                </details>
                            @endif
                            @if(array_key_exists('detected_language', $job->request_metadata ?? []))
                                <p>{{ __('create_smart.detected') }} {{ $job->request_metadata['detected_language'] ?? __('create_smart.unsure') }}</p>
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
                            @php($sentLyrics = $job->request_metadata['lyrics_sent_to_lyria'] ?? null)
                            @if($dariPronunciation = $job->request_metadata['dari_pronunciation'] ?? null)
                                <p>{{ __('admin_pronunciation.title') }} · {{ __('admin_pronunciation.'.$dariPronunciation['status']) }} · {{ __('admin_pronunciation.hits', ['count' => $dariPronunciation['dictionary_hits']]) }}
                                    @if($dariPronunciation['fallback_provider'] ?? false) · {{ __('admin_pronunciation.fallback_provider') }} @endif
                                    @if($dariPronunciation['fallback']) · {{ __('admin_pronunciation.fallback') }} @endif
                                </p>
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
                                    <pre lang="ps" dir="auto" style="white-space:pre-wrap">{{ $sentLyrics ?? $singing['lyrics'] }}</pre>
                                    @if(array_key_exists('dictionary_words', $singing))
                                        @include('pages.admin.partials.pashto-dictionary-words', ['entries' => $singing['dictionary_words']])
                                    @endif
                                    @if(isset($singing['letters_swapped']))
                                        <p>Letters swapped · {{ $singing['letters_swapped'] }}</p>
                                        <p>Harakat rules sent</p>
                                        <ul>
                                            @forelse($singing['marking']['rules_sent'] as $rule)
                                                <li><bdi dir="auto">{{ $rule['text'] }}</bdi>
                                                    @if($rule['example']) <bdi lang="ps" dir="rtl">{{ $rule['example'] }}</bdi>@endif
                                                </li>
                                            @empty
                                                <li>None</li>
                                            @endforelse
                                        </ul>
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
                        </td>
                        <td style="font-size:0.75rem;white-space:nowrap;"><div>Queued: {{ $job->created_at?->format('Y-m-d H:i:s') ?? '—' }}</div><div>Started: {{ $job->started_at?->format('Y-m-d H:i:s') ?? '—' }}</div><div>Finished: {{ $job->completed_at?->format('Y-m-d H:i:s') ?? '—' }}</div></td>
                        <td>{{ $duration === null ? '—' : $duration.'s' }}</td>
                        <td style="max-width:220px;">{{ $job->status === 'failed' ? $job->operational_reason : '—' }}</td>
                        <td style="max-width:220px;">@if($job->status === 'failed')<button type="button" class="sh-btn sh-btn--sm sh-btn--ghost" disabled>↺ Retry not available</button><div class="sh-text-muted" style="font-size:0.75rem;margin-top:0.25rem;">This job cannot be safely retried because its original generation details are incomplete.</div>@else—@endif</td>
                    </tr>
                @empty<tr><td colspan="10" style="text-align:center;color:var(--sh-text-muted);padding:2rem;">No jobs found.</td></tr>@endforelse
            </tbody>
        </table>
        <script>
            const jobTable = document.querySelector('.job-list table');
            for (const row of jobTable.tBodies[0].rows) {
                Array.from(row.cells).forEach((cell, i) => cell.dataset.heading = jobTable.tHead.rows[0].cells[i].textContent);
            }
        </script>
        <div style="padding:1rem;">{{ $jobs->links() }}</div>
    </div>
</div>
</x-admin.side-menu>
@endsection
