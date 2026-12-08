@extends(match (app()->getLocale()) { 'ps' => 'errors.pashto', 'ur' => 'errors.urdu', 'fa' => 'errors.dari', 'ar' => 'errors.arabic', 'hi' => 'errors.hindi', default => 'errors::minimal' })

@section('title', __('seo.error_titles.server_error'))
@section('code', '500')
@section('message', __('ui.http_errors.server_error'))
