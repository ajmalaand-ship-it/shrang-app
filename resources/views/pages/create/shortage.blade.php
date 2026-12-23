@extends('layouts.app', ['fullOffer' => true])
@section('title', __('seo.titles.create_title'))
@section('content')
<div class="sh-page-wrap sh-page-wrap--narrow" data-selected="{{ $prefilledStyle }}">
    @if($bonusNotice)
        <p class="sh-notice sh-notice--info" role="status">{{ $bonusNotice }}</p>
    @endif
    @include('pages.create.partials.credit-offer', ['fullOffer' => true])
</div>
@endsection
