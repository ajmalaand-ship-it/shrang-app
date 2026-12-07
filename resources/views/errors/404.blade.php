@extends(app()->isLocale('ps') ? 'errors.pashto' : 'errors::minimal')

@section('title', __('seo.error_titles.not_found'))
@section('code', '404')
@section('message', __('ui.http_errors.not_found'))
