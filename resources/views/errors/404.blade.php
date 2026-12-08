@extends(match (app()->getLocale()) { 'ps' => 'errors.pashto', 'ur' => 'errors.urdu', 'fa' => 'errors.dari', 'ar' => 'errors.arabic', 'hi' => 'errors.hindi', default => 'errors::minimal' })

@section('title', __('seo.error_titles.not_found'))
@section('code', '404')
@section('message', __('ui.http_errors.not_found'))
