@extends(\App\Services\LanguageService::interfaceProfile()['error_view'] ?? 'errors::minimal')

@section('title', __('seo.error_titles.server_error'))
@section('code', '500')
@section('message', __('ui.http_errors.server_error'))
