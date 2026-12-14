@extends('layouts.admin')
@section('title', __('gifts.admin_title'))

@section('content')
@php
    $menuLinks = ['payments' => route('admin.payments.index')];
    if (\App\Models\CreditGift::available()) {
        $menuLinks['gifts'] = route('admin.gifts.index');
    }
    $currentSection = 'gifts';
@endphp
<x-admin.side-menu :links="$menuLinks" :section="$currentSection">
<div class="sh-page-wrap" style="padding:0">
    <h1 class="sh-heading">{{ __('gifts.admin_title') }}</h1>
    <div class="sh-card admin-table-wrap">
        <table class="admin-table">
            <thead><tr>
                @foreach(['date', 'buyer', 'recipient_email', 'pack', 'status'] as $column)
                    <th scope="col">{{ __('gifts.'.$column) }}</th>
                @endforeach
            </tr></thead>
            <tbody>
                @forelse($gifts as $gift)
                    <tr>
                        <td>{{ $gift->confirmed_at->format('d M Y H:i') }}</td>
                        <td>{{ $gift->buyer?->name ?? '—' }}</td>
                        <td>{{ $gift->recipient_email ?? '—' }}</td>
                        <td>{{ $gift->order->package_name_snapshot }}</td>
                        <td>{{ __('gifts.'.$gift->status) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5">{{ __('gifts.none') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        {{ $gifts->links() }}
    </div>
</div>
</x-admin.side-menu>
@endsection
