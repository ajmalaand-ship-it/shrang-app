@extends('layouts.app', ['fullOffer' => true])
@section('title', __('seo.titles.create_title'))
@section('content')
<div class="sh-page-wrap sh-page-wrap--narrow" data-selected="{{ $prefilledStyle }}">
    @include('pages.create.partials.credit-offer', ['fullOffer' => true])
</div>
@endsection
