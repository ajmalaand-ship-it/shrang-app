@extends('layouts.admin')
@section('title', 'Discover Management')
@section('content')
<div class="sh-section">
    <a class="sh-btn sh-btn--ghost" href="{{ route('admin.discover.permission-emails') }}">Preview feature-permission emails</a>
</div>
@php $legal = app(\App\Services\LegalSettings::class); @endphp

<section class="sh-card" id="homepage-featured" style="margin-bottom:1.5rem;">
    <h2 class="sh-card__header">{{ __('ui.home.featured_admin') }}</h2>
    <div class="sh-card__body">
        <form method="GET" action="{{ route('admin.discover.index') }}#homepage-featured" class="sh-field sh-field--row">
            <label class="sh-label">
                {{ __('ui.home.featured_scope') }}
                <select class="sh-select" name="homepage">
                    @foreach($scopes as $code => $label)
                        <option value="{{ $code }}" @selected($scope === $code)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="sh-label">
                {{ __('ui.home.featured_search') }}
                <input class="sh-input" name="homepage_search" maxlength="100" value="{{ is_string(request('homepage_search')) ? request('homepage_search') : '' }}">
            </label>
            <button class="sh-btn sh-btn--ghost">{{ __('ui.home.featured_search') }}</button>
        </form>
        <form method="POST" action="{{ route('admin.discover.homepage') }}">
            @csrf
            <input type="hidden" name="scope" value="{{ $scope }}">
            <label class="sh-label" for="homepage-hero">{{ __('ui.home.featured_hero') }}</label>
            <select class="sh-select" name="hero" id="homepage-hero">
                <option value="">{{ __('ui.home.featured_default') }}</option>
                @foreach($heroes as $clip)
                    <option value="{{ $clip->id }}" @selected(old('hero', $selection['hero']) === $clip->id) @disabled(!$legal->canFeature($clip) && $selection['hero'] !== $clip->id)>{{ $clip->public_display_title }} · {{ $scopes[$clip->language === 'fa' ? 'fa_af' : $clip->language] ?? strtoupper($clip->language) }}@unless($legal->canFeature($clip)) · {{ __('legal.no_permission') }}@endunless</option>
                @endforeach
            </select>
            @error('hero')<p class="sh-field-error" role="alert">{{ $message }}</p>@enderror
            <div class="sh-field sh-field--row" style="margin-top:1rem;">
                @for($slot = 0; $slot < \App\Services\HomepageContent::EXAMPLE_LIMIT; $slot++)
                    <label class="sh-label">
                        {{ __('ui.home.featured_slot', ['number' => $slot + 1]) }}
                        <select class="sh-select" name="songs[{{ $slot }}]">
                            <option value="">{{ __('ui.home.featured_default') }}</option>
                            @foreach($songs as $clip)
                                <option value="{{ $clip->id }}" @selected(old('songs.'.$slot, $selection['songs'][$slot] ?? null) === $clip->id) @disabled(!$legal->canFeature($clip) && !in_array($clip->id, $selection['songs'], true))>{{ $clip->public_display_title }} · {{ $scopes[$clip->language === 'fa' ? 'fa_af' : $clip->language] ?? strtoupper($clip->language) }}@unless($legal->canFeature($clip)) · {{ __('legal.no_permission') }}@endunless</option>
                            @endforeach
                        </select>
                    </label>
                @endfor
            </div>
            @error('songs')<p class="sh-field-error" role="alert">{{ $message }}</p>@enderror
            @error('songs.*')<p class="sh-field-error" role="alert">{{ $message }}</p>@enderror
            <button class="sh-btn sh-btn--primary">{{ __('ui.home.featured_save') }}</button>
        </form>
    </div>
</section>

<div class="sh-grid" style="grid-template-columns:1fr 340px;gap:1.5rem;align-items:start;">

    {{-- Featured clips --}}
    <div class="sh-card">
        <div class="sh-card__header">
            Featured on Discover
            <span class="sh-badge">{{ $featured->total() }}</span>
        </div>
        <div class="sh-card__body" style="padding:0;">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Clip</th>
                        <th>Language</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($featured as $feature)
                    @php $clip = $feature->clip; @endphp
                    <tr>
                        <td>
                            <div style="display:flex;align-items:center;gap:0.75rem;">
                                @php $cover = $clip->mediaAssets->first(); @endphp
                                @if($cover)
                                    <img src="{{ $cover->delivery_url }}" alt="{{ $clip->title }}" style="width:48px;height:48px;object-fit:cover;border-radius:0.375rem;flex-shrink:0;">
                                @else
                                    <div style="width:48px;height:48px;background:#1c1208;border-radius:0.375rem;flex-shrink:0;display:flex;align-items:center;justify-content:center;">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="var(--sh-orange)" stroke-width="1.5" width="20" height="20"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>
                                    </div>
                                @endif
                                <div style="min-width:0;">
                                    <div style="font-weight:500;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:220px;">{{ $clip->display_title }}</div>
                                    <div style="font-size:0.75rem;color:var(--sh-text-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:220px;">{{ $clip->slug }}</div>
                                </div>
                            </div>
                        </td>
                        <td><span class="sh-badge sh-badge--lang">{{ strtoupper($clip->language) }}</span></td>
                        <td>
                            <div style="display:flex;gap:0.5rem;flex-wrap:wrap;">
                                <form method="POST" action="{{ route('admin.discover.pin', $clip) }}" style="display:inline;">
                                    @csrf @method('PATCH')
                                    <button class="sh-btn sh-btn--sm sh-btn--ghost">{{ $feature->is_pinned ? 'Unpin' : 'Pin' }}</button>
                                </form>
                                <form method="POST" action="{{ route('admin.discover.block', $clip) }}" style="display:inline;">
                                    @csrf @method('PATCH')
                                    <button class="sh-btn sh-btn--sm sh-btn--ghost">{{ $feature->is_blocked ? 'Unblock' : 'Block' }}</button>
                                </form>
                                <form method="POST" action="{{ route('admin.discover.unfeature', $clip) }}" onsubmit="return !!window.ShrangDialog && ShrangDialog.confirmForm(this, 'Remove from Discover?')" style="display:inline;">
                                    @csrf @method('DELETE')
                                    <button class="sh-btn sh-btn--sm sh-btn--danger">Remove</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="3" style="text-align:center;color:var(--sh-text-muted);padding:2rem;">No featured clips yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div style="padding:1rem;">{{ $featured->links() }}</div>
        </div>
    </div>

    {{-- Add clips --}}
    <div class="sh-card">
        <div class="sh-card__header">Add Public Clip to Discover</div>
        <div class="sh-card__body">
            <form method="GET" action="{{ route('admin.discover.index') }}" style="margin-bottom:1rem;">
                <div style="display:flex;gap:0.5rem;">
                    <input type="text" name="search" class="sh-input" placeholder="Search by title" value="{{ request('search') }}">
                    <button type="submit" class="sh-btn sh-btn--ghost">Search</button>
                </div>
            </form>
            @forelse($available as $clip)
            <div style="display:flex;align-items:center;justify-content:space-between;gap:0.5rem;padding:0.75rem 0;border-bottom:1px solid var(--sh-border);">
                <div style="display:flex;align-items:center;gap:0.5rem;min-width:0;">
                    @php $availCover = $clip->mediaAssets->first(); @endphp
                    @if($availCover)
                        <img src="{{ $availCover->delivery_url }}" style="width:40px;height:40px;object-fit:cover;border-radius:0.25rem;flex-shrink:0;">
                    @else
                        <div style="width:40px;height:40px;background:#1c1208;border-radius:0.25rem;flex-shrink:0;display:flex;align-items:center;justify-content:center;">
                            <svg viewBox="0 0 24 24" fill="none" stroke="var(--sh-orange)" stroke-width="1.5" width="16" height="16"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>
                        </div>
                    @endif
                    <div style="flex:1;min-width:0;">
                        <div style="font-size:0.875rem;font-weight:500;">{{ $clip->display_title }}</div>
                    </div>
                </div>
                @if($legal->canFeature($clip))
                <form method="POST" action="{{ route('admin.discover.feature', $clip) }}">
                    @csrf
                    <button class="sh-btn sh-btn--sm sh-btn--primary">+ Feature</button>
                </form>
                @else
                    <span class="sh-text-muted">{{ __('legal.no_permission') }}</span>
                @endif
            </div>
            @empty
            <p class="sh-text-muted">No public clips available to feature.</p>
            @endforelse
            <div style="margin-top:1rem;">{{ $available->links() }}</div>
        </div>
    </div>

</div>
@endsection
