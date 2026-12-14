@extends('layouts.admin')
@section('title', 'Error messages')
@section('admin-content-class', 'admin-content--table-list')
@section('content')
@php
    $menuLinks = [
        'jobs' => route('admin.jobs.index'),
        'failed_today' => route('admin.jobs.index', ['section' => 'failed_today', 'status' => 'failed']),
        'errors' => route('admin.error-messages'),
    ];
    $currentSection = 'errors';
@endphp
<x-admin.side-menu :links="$menuLinks" :section="$currentSection">
<div class="sh-card">
    <div class="sh-card__header">Error messages</div>
    <div class="sh-card__body">
        <p>Credit text is added only when the job has a recorded hold. Returned holds show “Your credits were returned.” Active holds show “Any held credits will be returned automatically.”</p>
        <div style="overflow-x:auto;">
            <table class="admin-table">
                <thead>
                    <tr><th scope="col">Code</th><th scope="col">When it happens</th><th scope="col">User message</th><th scope="col">Admin message</th><th scope="col">Retried automatically</th></tr>
                </thead>
                <tbody>
                    @foreach($messages as $code => [$user, $admin, $when])
                        <tr>
                            <th scope="row"><code>{{ $code }}</code></th>
                            <td>{{ $when }}</td>
                            <td>
                                {{ __($user) }}
                                @foreach(\App\Services\GenerationErrorCatalog::OUTPUT_MESSAGES as $output => $variants)
                                    @isset($variants[$code])
                                        <div><strong>{{ ucfirst($output) }}</strong> {{ __($variants[$code]) }}</div>
                                    @endisset
                                @endforeach
                            </td>
                            <td>{{ $admin }}</td>
                            <td>{{ \App\Services\GenerationErrorCatalog::retryable($code) || in_array($code, ['invalid_lyrics', 'known_work'], true) ? 'Yes' : 'No' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
</x-admin.side-menu>
@endsection
