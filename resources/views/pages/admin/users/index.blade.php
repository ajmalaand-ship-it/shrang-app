@extends("layouts.admin")
@section("title", "Users — Admin")
@section("admin-content-class", "admin-content--table-list")
@section("content")
<div class="sh-page-wrap admin-page">
    <header class="sh-section">
        <h1 class="sh-heading">Users</h1>
        <form method="GET" action="{{ route("admin.users.index") }}" style="display:flex;gap:0.75rem;flex-wrap:wrap;align-items:end;margin-top:1rem;">
            <input type="text" name="search" class="sh-input" placeholder="Search by name or email"
                   value="{{ $filters["search"] ?? "" }}" maxlength="200" style="max-width:320px;">
            <div class="sh-field" style="margin:0;min-width:140px;">
                <label class="sh-label" for="user-status">Status</label>
                <select id="user-status" name="status" class="sh-input">
                    <option value="">All</option>
                    <option value="active" @selected(($filters["status"] ?? "") === "active")>Active</option>
                    <option value="inactive" @selected(($filters["status"] ?? "") === "inactive")>Inactive</option>
                </select>
            </div>
            <div class="sh-field" style="margin:0;min-width:160px;">
                <label class="sh-label" for="user-verification">Email verification</label>
                <select id="user-verification" name="verification" class="sh-input">
                    <option value="">All</option>
                    <option value="verified" @selected(($filters["verification"] ?? "") === "verified")>Verified</option>
                    <option value="unverified" @selected(($filters["verification"] ?? "") === "unverified")>Unverified</option>
                </select>
            </div>
            @foreach(['country' => $countries, 'language' => $songLanguages, 'interface' => $interfaces] as $key => $options)
                <div class="sh-field" style="margin:0">
                    <label class="sh-label" for="user-{{ $key }}">{{ __('admin_regions.'.$key) }}</label>
                    <select id="user-{{ $key }}" class="sh-input" name="{{ $key }}">
                        <option value="">{{ __('admin_regions.all') }}</option>
                        @foreach($options as $value => $label)
                            <option value="{{ $value }}" @selected(($filters[$key] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                        <option value="unknown" @selected(($filters[$key] ?? '') === 'unknown')>{{ __('admin_regions.unknown') }}</option>
                    </select>
                </div>
            @endforeach
            <button type="submit" class="sh-btn sh-btn--ghost">Search</button>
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
        <div class="sh-card__body">
            <table class="admin-page__table">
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
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($users as $user)
                        <tr>
                            <td>{{ $user->name }}</td>
                            <td>{{ $user->email }}</td>
                            <td>{{ $countries[$user->last_country ?? $user->signup_country] ?? __('admin_regions.unknown') }}</td>
                            <td>{{ $songLanguages[$user->main_song_language] ?? __('admin_regions.unknown') }}</td>
                            <td>{{ $interfaces[$user->interface_language] ?? __('admin_regions.unknown') }}</td>
                            <td>{{ $user->browser_language ?? __('admin_regions.unknown') }}</td>
                            <td><span class="sh-badge">{{ $user->role }}</span></td>
                            <td>{{ number_format($user->credit_balance) }}</td>
                            <td>{{ number_format($user->clips_count) }}</td>
                            <td>{{ number_format($user->failed_clips_count) }}</td>
                            <td><span class="sh-badge">{{ $user->email_verified_at ? 'Verified' : 'Unverified' }}</span></td>
                            <td>
                                <span class="sh-badge {{ $user->is_active ? "sh-badge--status" : "sh-notice--danger" }}">
                                    {{ $user->is_active ? "Active" : "Banned" }}
                                </span>
                            </td>
                            <td>{{ $user->created_at->format("Y-m-d") }}</td>
                            <td>
                                <a href="{{ route("admin.users.show", $user) }}" class="sh-btn sh-btn--sm sh-btn--ghost">View</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div style="margin-top:1rem;">{{ $users->links() }}</div>
        </div>
    </div>
</div>
@endsection
