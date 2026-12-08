@extends(match (app()->getLocale()) { 'ps' => 'errors.pashto', 'ur' => 'errors.urdu', 'fa' => 'errors.dari', default => 'errors::minimal' })

@section('title', __('seo.error_titles.service_unavailable'))
@section('code', '503')
@section('message', __('ui.http_errors.service_unavailable'))
