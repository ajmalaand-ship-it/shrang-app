@extends('layouts.admin')
@section('title', 'Credit Packages')
@section('content')
@php
    $menuLinks = [
        'packages' => route('admin.packages.index', ['section' => 'packages']),
        'package_form' => route('admin.packages.index', ['section' => 'package_form']),
    ];
    $currentSection = is_string(request('section')) && isset($menuLinks[request('section')])
        ? request('section')
        : ($errors->any() ? 'package_form' : 'packages');
@endphp
<x-admin.side-menu :links="$menuLinks" :section="$currentSection">
<div class="sh-page-wrap" style="padding:0">

    @if(session('success'))
        <div class="sh-notice sh-notice--success" style="margin-bottom:1.5rem;">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="sh-notice sh-notice--danger" style="margin-bottom:1.5rem;">
            @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif

    <div style="display:flex;flex-direction:column;gap:1.5rem;">

        @if($currentSection === 'packages')
            @include('pages.admin.packages.leftover')
        @endif

        {{-- Package list --}}
        <div class="sh-card" id="package-list" @if($currentSection !== 'packages') hidden @endif>
            <div class="sh-card__header">
                Credit Packages
                <span class="sh-badge">{{ $packages->count() }}</span>
            </div>
            <div class="sh-card__body" style="padding:0;overflow-x:auto;">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Credits</th>
                            <th>Price</th>
                            <th>Order</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($packages as $package)
                        <tr>
                            <td style="font-weight:500;">{{ $package->name }}</td>
                            <td>{{ number_format($package->credits) }}</td>
                            <td>${{ number_format($package->price_cents / 100, 2) }}</td>
                            <td>{{ $package->sort_order }}</td>
                            <td>
                                <span class="sh-badge {{ $package->is_active ? 'sh-badge--status-ready' : 'sh-badge--status-failed' }}">
                                    {{ $package->is_active ? 'Active' : 'Inactive' }}
                                </span>
                            </td>
                            <td><div class="admin-packages-actions">
                                <button type="button"
                                    class="sh-btn sh-btn--sm sh-btn--ghost"
                                    onclick="openEdit({{ Illuminate\Support\Js::from([
                                        'id' => $package->id,
                                        'name' => $package->name,
                                        'credits' => $package->credits,
                                        'price' => number_format($package->price_cents / 100, 2, '.', ''),
                                        'sort_order' => $package->sort_order,
                                    ]) }})">
                                    Edit
                                </button>
                                <form method="POST" action="{{ route('admin.packages.state', $package) }}" style="display:inline;"
                                    onsubmit="return !!window.ShrangDialog && ShrangDialog.confirmForm(this, '{{ $package->is_active ? 'Deactivate this package? It will no longer be available for new purchases.' : 'Activate this package? It will become available for new purchases.' }}')">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="state" value="{{ $package->is_active ? 'deactivate' : 'activate' }}">
                                    <button type="submit" class="sh-btn sh-btn--sm sh-btn--ghost">
                                        {{ $package->is_active ? 'Deactivate' : 'Activate' }}
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('admin.packages.destroy', $package) }}"
                                    data-confirm-message="{{ 'Delete '.$package->name.'? This cannot be undone.' }}" onsubmit="return !!window.ShrangDialog && ShrangDialog.confirmForm(this, this.dataset.confirmMessage)">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="sh-btn sh-btn--sm sh-btn--danger">Delete</button>
                                </form>
                            </div></td>
                        </tr>
                        @empty
                        <tr><td colspan="6" style="text-align:center;color:var(--sh-text-muted);padding:2rem;">No packages yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Add / Edit panel --}}
        <div class="sh-card" id="package-form-card" @if($currentSection !== 'package_form') hidden @endif>
            <div class="sh-card__header" id="package-form-title">Add New Package</div>
            <div class="sh-card__body">

                {{-- Edit form (hidden by default) --}}
                <form method="POST" id="edit-form" style="display:none;" onsubmit="return !!window.ShrangDialog && confirmMaterialEdit(this);">
                    @csrf
                    @method('PATCH')
                    <div class="sh-field">
                        <label class="sh-label">Package name</label>
                        <input type="text" name="name" id="edit-name" class="sh-input" required>
                    </div>
                    <div class="sh-field">
                        <label class="sh-label">Credits</label>
                        <input type="number" name="credits" id="edit-credits" class="sh-input" min="1" max="2147483647" required>
                    </div>
                    <div class="sh-field">
                        <label class="sh-label">Price (USD)</label>
                        <input type="text" name="price_dollars" id="edit-price" class="sh-input" inputmode="decimal" pattern="(?:0|[1-9][0-9]*)(?:\.[0-9]{1,2})?" placeholder="e.g. 4.99" required>
                    </div>
                    <div class="sh-field">
                        <label class="sh-label">Sort order (1 = first)</label>
                        <input type="number" name="sort_order" id="edit-sort" class="sh-input" required>
                    </div>
                    <input type="hidden" name="currency" value="USD">
                    <div style="display:flex;gap:0.75rem;">
                        <button type="submit" class="sh-btn sh-btn--primary">Save Changes</button>
                        <button type="button" class="sh-btn sh-btn--ghost" onclick="cancelEdit()">Cancel</button>
                    </div>
                </form>

                {{-- Create form --}}
                <form method="POST" action="{{ route('admin.packages.store') }}" id="create-form" onsubmit="return !!window.ShrangDialog && confirmCreate(this);">
                    @csrf
                    <input type="hidden" name="create_token" value="{{ $createToken }}">
                    <div class="sh-field">
                        <label class="sh-label">Package name</label>
                        <input type="text" name="name" class="sh-input" placeholder="e.g. Starter" required>
                    </div>
                    <div class="sh-field">
                        <label class="sh-label">Credits</label>
                        <input type="number" name="credits" class="sh-input" placeholder="e.g. 50" min="1" max="2147483647" required>
                    </div>
                    <div class="sh-field">
                        <label class="sh-label">Price (USD)</label>
                        <input type="text" name="price_dollars" class="sh-input" inputmode="decimal" pattern="(?:0|[1-9][0-9]*)(?:\.[0-9]{1,2})?" placeholder="e.g. 4.99" required>
                    </div>
                    <div class="sh-field">
                        <label class="sh-label">Currency</label>
                        <div class="sh-input" aria-label="Currency">USD</div>
                        <input type="hidden" name="currency" value="USD">
                    </div>
                    <div class="sh-field">
                        <label class="sh-label">Sort order (1 = first)</label>
                        <input type="number" name="sort_order" class="sh-input" value="{{ $packages->count() + 1 }}" required>
                    </div>
                    <button type="submit" class="sh-btn sh-btn--primary">Create Package</button>
                </form>

            </div>
        </div>

    </div>
</div>

<script>
let editingPackage = null;
function showPackageForm(show) {
    const key = show ? 'package_form' : 'packages';
    document.getElementById('package-form-card').hidden = !show;
    document.getElementById('package-list').hidden = show;
    const menu = document.querySelector('.report-menu');
    menu.querySelector('[aria-current]').removeAttribute('aria-current');
    menu.querySelector('[data-section="' + key + '"]').setAttribute('aria-current', 'page');
    document.querySelector('.report-picker select').value = key;
}
function openEdit(packageData) {
    showPackageForm(true);
    editingPackage = packageData;
    document.getElementById('create-form').style.display = 'none';
    document.getElementById('edit-form').style.display = 'block';
    document.getElementById('package-form-title').textContent = 'Edit Package';
    document.getElementById('edit-form').action = '/admin/packages/' + packageData.id;
    document.getElementById('edit-name').value = packageData.name;
    document.getElementById('edit-credits').value = packageData.credits;
    document.getElementById('edit-price').value = packageData.price;
    document.getElementById('edit-sort').value = packageData.sort_order;
    document.getElementById('package-form-card').scrollIntoView({behavior: 'smooth'});
}
function cancelEdit() {
    showPackageForm(false);
    editingPackage = null;
    document.getElementById('edit-form').style.display = 'none';
    document.getElementById('create-form').style.display = 'block';
    document.getElementById('package-form-title').textContent = 'Add New Package';
}
function confirmCreate(form) {
    return ShrangDialog.confirmForm(form, 'Create and activate ' + form.elements.name.value + ' with ' + form.elements.credits.value + ' credits for $' + form.elements.price_dollars.value + ' USD?');
}
function confirmMaterialEdit(form) {
    if (!editingPackage) return false;
    const changes = [];
    if (String(form.elements.credits.value) !== String(editingPackage.credits)) {
        changes.push('Credits: ' + editingPackage.credits + ' → ' + form.elements.credits.value);
    }
    if (String(form.elements.price_dollars.value) !== String(editingPackage.price)) {
        changes.push('Price: $' + editingPackage.price + ' → $' + form.elements.price_dollars.value);
    }
    return changes.length === 0 || ShrangDialog.confirmForm(form, 'Confirm package financial changes:\n\n' + changes.join('\n'));
}
</script>
</x-admin.side-menu>
@endsection
