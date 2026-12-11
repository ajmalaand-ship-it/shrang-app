@extends('layouts.public')
@section('title', __('ui.credits.buy_package', ['name' => $package->displayName()]))
@section('content')
<div class="sh-page-wrap sh-page-wrap--narrow">
    @include('partials.buy-credit-package', ['autoSubmit' => true])
</div>
<script>
    document.getElementById('resume-credit-purchase').requestSubmit();
</script>
@endsection
