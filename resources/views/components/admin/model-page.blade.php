@props(['section'])
@php
    $links = ['music' => route('admin.ai.index')];
    foreach (['languages', 'writing', 'writer', 'providers', 'covers', 'voices', 'limits', 'usage'] as $id) {
        $links[$id] = match ($id) {
            'writer' => route('admin.lyrics-writer.index'),
            'usage' => route('admin.ai-usage.index'),
            default => route('admin.ai.index', ['section' => $id]),
        };
    }
@endphp
<style>
.model-page [hidden]{display:none!important}
.model-page .sh-card{min-width:0;margin-bottom:14px}
.model-page .sh-card__body{min-width:0;overflow-x:auto}
.model-page :is(.sh-field,fieldset,form,label,input,select,textarea){min-width:0;max-width:100%;box-sizing:border-box}
.model-page :is(fieldset,.sh-field){margin-bottom:12px}
.model-page :is(select,input:not([type=checkbox],[type=radio],[type=hidden])){min-height:42px}
.model-page .sh-label{display:block;margin-block:6px}
.model-page .sh-btn{min-height:42px;white-space:normal}
.model-page small{display:block;font-size:13px;color:var(--sh-text-muted);margin:5px 0 12px;line-height:1.5}
.model-page fieldset label{display:inline-block;margin:5px}
.model-page .admin-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(180px,100%),1fr))}
.model-page [data-model-panel=music] form{flex-wrap:wrap}
@media(max-width:820px){
    .model-page [data-model-panel=music] :is(table,tbody,tr,td){display:block;width:100%;min-width:0;white-space:normal;padding-inline:0}
    .model-page [data-model-panel=music] thead{position:absolute;clip-path:inset(50%);height:1px;overflow:hidden}
    .model-page .sh-card__body{padding:12px}
}
</style>
<div class="model-page" data-result="{{ session('success') || $errors->any() || session('short_intro_error') ? '1' : '0' }}">
<x-admin.side-menu :links="$links" :section="$section">
    @if(session('success'))
        <p role="status" class="sh-notice sh-notice--success">{{ __('admin_sections.saved') }}</p>
    @endif
    @if($errors->any())
        <ul role="alert" class="sh-notice sh-notice--danger">
            @foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach
        </ul>
    @endif
    {{ $slot }}
</x-admin.side-menu>
</div>
<script src="{{ asset('js/admin-models.js') }}?v={{ filemtime(public_path('js/admin-models.js')) }}" defer></script>
