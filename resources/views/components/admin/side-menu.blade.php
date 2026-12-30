@props(['sections' => [], 'section', 'route' => null, 'params' => [], 'accounts' => null, 'targets' => [], 'links' => [], 'local' => false])
<style>
.admin-main:has(.report-desk){min-width:0;overflow-x:clip}
.admin-content:has(.report-desk){padding:clamp(14px,2vw,36px);min-width:0}
.report-desk{display:grid;grid-template-columns:clamp(210px,18vw,280px) minmax(0,1fr);gap:24px;align-items:start}
.report-menu,.report-panel{border:1px solid #453c36;border-radius:18px;padding:8px;min-width:0}
.report-menu{position:sticky;top:16px}
.report-menu a{display:flex;align-items:center;gap:12px;border:1px solid transparent;border-radius:12px;padding:13px;color:inherit;text-decoration:none;font-size:15px;font-weight:600}
.report-menu a:hover{background:#ffffff09}
.report-menu a[aria-current]{background:#ff812419;border-color:#b5642e;color:var(--sh-orange-light)}
.report-menu a::before{content:"";width:7px;height:7px;background:currentColor;border-radius:50%;opacity:.45}
.report-menu a[aria-current]::before{opacity:1}
.report-panel{padding:clamp(14px,1.6vw,26px)}
.report-panel h2{margin:0;font-size:1.25rem}
.report-header,.report-controls{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:14px;margin-bottom:18px}
.report-toggle{display:flex;gap:10px;align-items:center;font-size:14px;cursor:pointer}
.report-toggle input{appearance:none;flex:none;width:42px;height:24px;background:#716a64;border-radius:16px;cursor:pointer;padding:3px;margin:0}
.report-toggle input::before{display:block;content:"";width:18px;height:18px;border-radius:50%;background:white}
.report-toggle input:checked{background:var(--sh-orange)}
.report-toggle input:checked::before{margin-inline-start:18px}
.report-picker{display:none}
@media(max-width:1050px){
    .report-desk{display:block}
    .report-menu{display:none}
    .report-picker{display:block;margin-bottom:14px}
    .report-picker select{width:100%;min-height:46px}
}
</style>
<div class="report-desk">
    @isset($navigation)
        {{ $navigation }}
    @else
    <nav class="report-menu" aria-label="{{ __('admin_reports.sections') }}">
        @if($links)
            @foreach($links as $id => $url)
                <a href="{{ $url }}" @if($section === $id) aria-current="page" @endif
                   data-section="{{ $id }}" @if($local) data-pashto-tab="{{ $id }}" @endif>{{ __('admin_sections.'.$id) }}</a>
            @endforeach
        @else
        @foreach($sections as $id)
            <a href="{{ isset($targets[$id]) ? route($targets[$id]) : route($route, ['section' => $id] + $params) }}" @if($section === $id) aria-current="page" @endif>{{ __('admin_reports.'.$id) }}</a>
        @endforeach
        @endif
    </nav>
    @if($links)
        <div class="report-picker">
            <select class="sh-input" aria-label="{{ __('admin_reports.sections') }}"
                    onchange="this.closest('.report-desk').querySelectorAll('.report-menu a')[this.selectedIndex].click()">
                @foreach($links as $id => $url)
                    <option value="{{ $id }}" @selected($section === $id)>{{ __('admin_sections.'.$id) }}</option>
                @endforeach
            </select>
        </div>
    @else
    <form method="GET" action="{{ route($route) }}" class="report-picker">
        @foreach($params as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        <select name="section" class="sh-input" aria-label="{{ __('admin_reports.sections') }}" onchange="this.form.requestSubmit()">
            @foreach($sections as $id)
                <option value="{{ $id }}" @selected($section === $id)>{{ __('admin_reports.'.$id) }}</option>
            @endforeach
        </select>
        <noscript><button type="submit">{{ __('admin_reports.apply') }}</button></noscript>
    </form>
    @endif
    @endisset
    <div class="report-panel">
        @unless($local)
        <div class="report-header">
            <h2>{{ __(($links ? 'admin_sections.' : 'admin_reports.').$section) }}</h2>
            @if($accounts)
            <form method="GET" action="{{ route($route) }}">
                @foreach(['section' => $section] + $params as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <input type="hidden" name="exclude" value="0">
                <label class="report-toggle">
                    <input type="checkbox" name="exclude" value="1" role="switch" @checked($accounts->exclude) onchange="this.form.requestSubmit()">
                    {{ __('admin_reports.exclude') }}
                </label>
                <noscript><button type="submit">{{ __('admin_reports.apply') }}</button></noscript>
            </form>
            @endif
        </div>
        @endunless
        {{ $slot }}
    </div>
</div>
