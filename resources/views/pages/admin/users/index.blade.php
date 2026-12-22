@extends("layouts.admin")
@section("title", "Users — Admin")
@section("admin-content-class", "admin-content--table-list")
@push('head')
<style>
.users-index.sh-page-wrap{padding:0}
.users-index .sh-section{margin-bottom:18px}
.users-index .user-filters{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(165px,100%),1fr));gap:14px;align-items:end;margin:18px 0}
.users-index .user-filters :is(input,select,.sh-btn){width:100%;min-width:0;min-height:44px}
.users-index .sh-field{min-width:0;margin:0}
.users-index .user-search{grid-column:1/-1}
.users-index .user-search input{max-width:none!important}
.users-index .user-list{width:100%;font-size:14px}
.users-index .user-list :is(td,th){padding:16px 10px;text-align:start;vertical-align:middle}
.users-index .user-list tr{cursor:pointer}
.users-index .user-list tbody tr:is(:hover,:focus-within){background:#ff812410}
.users-index .user-name{color:inherit;font-weight:600}
.users-index .verified{color:#67d9a5;margin-inline-start:.4em}
.users-index .user-email{display:block;margin-top:4px;font-size:12px;overflow-wrap:anywhere;white-space:normal;max-width:19rem}
.users-index .user-list-wrap{overflow-x:auto}
.users-index .user-list-wrap:not(:has(#more-columns:checked)) .extra-col{display:none}
@media(max-width:1120px){
    .users-index .user-list,.users-index .user-list tbody{display:block}
    .users-index .user-list thead{position:absolute;clip-path:inset(50%);width:1px;overflow:hidden}
    .users-index .user-list tbody tr{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,8rem),1fr));gap:14px;padding:18px;border-bottom:1px solid var(--sh-border)}
    .users-index .user-list td{display:block;padding:0;white-space:normal;overflow-wrap:anywhere}
    .users-index .user-list td:first-child{grid-column:1/-1}
    .users-index .user-list td:not(:first-child)::before{display:block;content:attr(data-label);font-size:12px;color:var(--sh-text-muted);margin-bottom:4px}
    .users-index .user-list-wrap{padding:0}
}
@media(max-width:940px){
    .users-index .user-filters{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
    .users-index .sh-label{white-space:normal}
    .users-index .user-filters select{font-size:14px;padding-inline:8px}
}
</style>
@endpush
@section("content")
<div class="sh-page-wrap admin-page users-index">
    <header class="sh-section">
        <h1 class="sh-heading">Users</h1>
        <form method="GET" action="{{ route("admin.users.index") }}" class="user-filters">
            <div class="sh-field user-search">
                <input type="text" name="search" class="sh-input" placeholder="Search by name or email"
                   value="{{ $filters["search"] ?? "" }}" maxlength="200" aria-label="{{ __('admin_users.search') }}">
            </div>
            <div class="sh-field">
                <label class="sh-label" for="user-status">Status</label>
                <select id="user-status" name="status" class="sh-input">
                    <option value="">All</option>
                    <option value="active" @selected(($filters["status"] ?? "") === "active")>Active</option>
                    <option value="inactive" @selected(($filters["status"] ?? "") === "inactive")>Inactive</option>
                </select>
            </div>
            <div class="sh-field">
                <label class="sh-label" for="user-verification">Email verification</label>
                <select id="user-verification" name="verification" class="sh-input">
                    <option value="">All</option>
                    <option value="verified" @selected(($filters["verification"] ?? "") === "verified")>Verified</option>
                    <option value="unverified" @selected(($filters["verification"] ?? "") === "unverified")>Unverified</option>
                </select>
            </div>
            @foreach(['country' => $countries, 'language' => $songLanguages, 'song_language' => $songLanguages, 'interface' => $interfaces] as $key => $options)
                <div class="sh-field" style="margin:0">
                    <label class="sh-label" for="user-{{ $key }}">{{ __($key === 'song_language' ? 'create_start.song_language' : 'admin_regions.'.$key) }}</label>
                    <select id="user-{{ $key }}" class="sh-input" name="{{ $key }}">
                        <option value="">{{ __('admin_regions.all') }}</option>
                        @foreach($options as $value => $label)
                            <option value="{{ $value }}" @selected(($filters[$key] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                        <option value="unknown" @selected(($filters[$key] ?? '') === 'unknown')>{{ __('admin_regions.unknown') }}</option>
                    </select>
                </div>
            @endforeach
            <div class="sh-field" data-added>
                <label class="sh-label" for="user-purchase">{{ __('admin_users.billing') }}</label>
                <select class="sh-input" name="purchase" id="user-purchase">
                    <option value="">{{ __('admin_regions.all') }}</option>
                    @foreach(['paid', 'free'] as $value)
                        <option value="{{ $value }}" @selected(($filters['purchase'] ?? '') === $value)>{{ __('admin_users.'.$value) }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="sh-btn sh-btn--primary">Search</button>
            <a class="sh-btn sh-btn--ghost" data-added href="{{ route('admin.users.index') }}">{{ __('admin_users.clear') }}</a>
        </form>
    </header>
    <details class="sh-card sh-section">
        <summary class="sh-card__header">{{ __('admin_regions.summary') }} ({{ number_format($users->total()) }})</summary>
        <div class="sh-card__body" style="max-height:16rem;overflow:auto">
            <table class="admin-page__table">
                <thead><tr>
                    <th>{{ __('admin_regions.country') }}</th>
                    <th>{{ __('admin_regions.language') }}</th>
                    <th>{{ __('admin_regions.users') }}</th>
                </tr></thead>
                <tbody>
                    @foreach($summary as $row)
                        <tr>
                            <td>{{ $countries[$row->country] ?? __('admin_regions.unknown') }}</td>
                            <td>{{ $songLanguages[$row->main_song_language] ?? __('admin_regions.unknown') }}</td>
                            <td>{{ number_format($row->total) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
    <div class="sh-card">
        <div class="sh-card__body user-list-wrap">
            <label style="display:inline-flex;gap:8px;padding:12px">
                <input type="checkbox" id="more-columns"> {{ __('admin_sections.more_columns') }}
            </label>
            <table class="admin-page__table user-list">
                @php
                    $columns = ['Name', __('admin_users.country'), __('create_start.song_language'), __('admin_regions.interface'),
                        'Credits', __('admin_users.plan'), 'Joined', __('admin_users.last_active')];
                    $more = [__('admin_regions.language'), __('admin_regions.browser'), 'Role', 'Clips', 'Failed', 'Verification', 'Status'];
                @endphp
                <thead><tr>
                    @foreach($columns as $column)<th scope="col">{{ $column }}</th>@endforeach
                    @foreach($more as $column)<th class="extra-col" scope="col">{{ $column }}</th>@endforeach
                </tr></thead>
                <tbody>
                    @foreach ($users as $user)
                        @php
                            // Visits have day precision. Use the same activity evidence as reminders.
                            $last = max([$user->created_at?->toDateString(), $user->email_verified_at?->toDateString(),
                                $user->country_checked_on, $user->latest_generation, $user->latest_checkout, '']);
                            $values = [
                                $countries[$user->last_country ?? $user->signup_country] ?? __('admin_regions.unknown'),
                                $songLanguages[$user->song_language] ?? __('admin_regions.unknown'),
                                $interfaces[$user->interface_language ?? $user->preferred_language] ?? __('admin_regions.unknown'),
                                number_format($user->credit_balance), __('admin_users.'.($user->has_purchase ? 'paid' : 'free')),
                                $user->created_at?->format('Y-m-d'), substr($last, 0, 10),
                            ];
                            $extras = [$songLanguages[$user->main_song_language] ?? __('admin_regions.unknown'),
                                $user->browser_language ?? __('admin_regions.unknown'), $user->role, number_format($user->clips_count),
                                number_format($user->failed_clips_count), $user->email_verified_at ? 'Verified' : 'Unverified',
                                $user->is_active ? 'Active' : 'Banned'];
                        @endphp
                        <tr>
                            <td>
                                <a class="user-name" href="{{ route('admin.users.show', $user) }}"><bdi>{{ $user->name }}</bdi></a>
                                @if($user->email_verified_at)<span class="verified" role="img" aria-label="Verified" title="Verified">✓</span>@endif
                                <small class="user-email sh-text-muted">{{ $user->email }}</small>
                            </td>
                            @foreach($values as $key => $value)
                                <td data-label="{{ $columns[$key+1] }}">{{ $value }}</td>
                            @endforeach
                            @foreach($extras as $key => $value)
                                <td class="extra-col" data-label="{{ $more[$key] }}">{{ $value }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div style="margin-top:1rem;">{{ $users->links() }}</div>
        </div>
    </div>
</div>
<script>
document.querySelector('.user-list tbody').addEventListener('click', event => {
    if (event.target.closest('a, details, button') || window.getSelection().toString()) return;
    event.target.closest('tr')?.querySelector('.user-name')?.click();
});
</script>
@endsection
