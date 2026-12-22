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
.users-index .user-links{min-width:0}
.users-index .user-links summary{cursor:pointer;color:var(--sh-orange-light);padding:8px 0}
.users-index .user-links a{display:block;padding:8px 0;color:inherit}
.users-index .user-list th,.users-index .user-list td{padding:12px 5px}
.users-index .user-list td:first-child{font-weight:600}
.users-index .user-list .sh-btn{min-height:40px}
.users-index .user-list td{vertical-align:top}
.users-index .user-list{width:100%;table-layout:fixed;min-width:0}
.users-index .user-list :is(th,td){white-space:normal;overflow-wrap:anywhere}
.users-index .user-list tbody tr{cursor:pointer}
.users-index .user-list tbody tr:hover{background:#ffffff08}
.users-index .user-list th:nth-child(2){width:19%}
.users-index .user-list th:nth-child(11){width:12%}
.users-index .user-list th:nth-child(8){width:7%}
.users-index .user-list th:nth-child(14){width:10%}
.users-index .user-list th:last-child{width:13%}
.users-index .user-list td:last-child .sh-btn{padding:4px}
.users-index .user-list-wrap:not(:has(#more-columns:checked)) tr > :is(:nth-child(5),:nth-child(6),:nth-child(7),:nth-child(9),:nth-child(10),:nth-child(12)){display:none}
@media(min-width:1121px){
    .users-index .user-list-wrap:has(#more-columns:checked) .user-list :is(th,td){padding:10px 4px;font-size:12px}
    .users-index .user-list-wrap:has(#more-columns:checked) .user-list th{width:auto}
    .users-index .user-list-wrap:has(#more-columns:checked) .user-list th:nth-child(2){width:13%}
    .users-index .user-list-wrap:has(#more-columns:checked) .user-list th:is(:nth-child(9),:nth-child(10)){width:4.5%}
    .users-index .user-list-wrap:has(#more-columns:checked) .user-list th:is(:nth-child(11),:nth-child(14)){width:8%}
    .users-index .user-list .sh-badge{white-space:normal;max-width:100%;padding:4px;font-size:10px}
}
@media(max-width:1120px){
    .users-index .user-list,.users-index .user-list tbody{display:block;min-width:0;width:100%}
    .users-index .user-list thead{position:absolute;width:1px;clip-path:inset(50%);height:1px;overflow:hidden}
    .users-index .user-list tr{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:12px;padding:16px;border-bottom:1px solid var(--sh-border)}
    .users-index .user-list td{display:block;min-width:0;white-space:normal;overflow-wrap:anywhere;padding:0;border:0}
    .users-index .user-list td::before{content:attr(data-label);display:block;font-size:12px;color:var(--sh-text-muted);margin-bottom:4px}
    .users-index .user-list td:nth-child(1),.users-index .user-list td:nth-child(2){grid-column:span 3}
    .users-index .user-list td:last-child{grid-column:1/-1;display:flex;gap:16px;align-items:start}
    .users-index .user-list td:last-child::before{display:none}
    .users-index .user-list-wrap{padding:0}
}
@media(max-width:940px){
    .users-index .user-list tr{grid-template-columns:repeat(2,minmax(0,1fr))}
    .users-index .user-list td:nth-child(1),.users-index .user-list td:nth-child(2){grid-column:1/-1}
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
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>{{ __('admin_regions.country') }}</th>
                        <th>{{ __('admin_regions.language') }}</th>
                        <th>{{ __('admin_regions.interface') }}</th>
                        <th>{{ __('admin_regions.browser') }}</th>
                        <th>Role</th>
                        <th>Credits</th>
                        <th>Clips</th>
                        <th>Failed</th>
                        <th>Verification</th>
                        <th>Status</th>
                        <th>Joined</th>
                        <th data-added>{{ __('admin_users.billing') }}</th>
                        <th>{{ __('create_start.song_language') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($users as $user)
                        <tr>
                            <td data-label="Name"><a class="user-name" href="{{ route('admin.users.show', $user) }}">{{ $user->name }}</a></td>
                            <td data-label="Email">{{ $user->email }}</td>
                            <td data-label="{{ __('admin_regions.country') }}">{{ $countries[$user->last_country ?? $user->signup_country] ?? __('admin_regions.unknown') }}</td>
                            <td data-label="{{ __('admin_regions.language') }}">{{ $songLanguages[$user->main_song_language] ?? __('admin_regions.unknown') }}</td>
                            <td data-label="{{ __('admin_regions.interface') }}">{{ $interfaces[$user->interface_language] ?? __('admin_regions.unknown') }}</td>
                            <td data-label="{{ __('admin_regions.browser') }}">{{ $user->browser_language ?? __('admin_regions.unknown') }}</td>
                            <td data-label="Role"><span class="sh-badge">{{ $user->role }}</span></td>
                            <td data-label="Credits">{{ number_format($user->credit_balance) }}</td>
                            <td data-label="Clips">{{ number_format($user->clips_count) }}</td>
                            <td data-label="Failed">{{ number_format($user->failed_clips_count) }}</td>
                            <td data-label="Verification"><span class="sh-badge">{{ $user->email_verified_at ? 'Verified' : 'Unverified' }}</span></td>
                            <td data-label="Status">
                                <span class="sh-badge {{ $user->is_active ? "sh-badge--status" : "sh-notice--danger" }}">
                                    {{ $user->is_active ? "Active" : "Banned" }}
                                </span>
                            </td>
                            <td data-label="Joined">{{ $user->created_at->format("Y-m-d") }}</td>
                            <td data-added data-label="{{ __('admin_users.billing') }}">{{ __('admin_users.'.($user->has_purchase ? 'paid' : 'free')) }}</td>
                            <td data-label="{{ __('create_start.song_language') }}">{{ $songLanguages[$user->song_language] ?? __('admin_regions.unknown') }}</td>
                            <td data-label="">
                                <a href="{{ route("admin.users.show", $user) }}" class="sh-btn sh-btn--sm sh-btn--ghost">View</a>
                                <details class="user-links" data-added>
                                    <summary>{{ __('admin_users.sections') }}</summary>
                                    @foreach(['credits', 'songs', 'payments', 'emails', 'activity', 'actions'] as $section)
                                        <a href="{{ route('admin.users.show', ['user' => $user, 'section' => $section]) }}">{{ __('admin_sections.'.$section) }}</a>
                                    @endforeach
                                </details>
                            </td>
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
