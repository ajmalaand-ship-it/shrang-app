@if($reading['ask'] || $reading['language'] !== $reading['selected'])
    @php $names = app(\App\Services\LanguageService::class)->generationLanguages(); @endphp
    <label class="sh-notice">
        {{ $reading['ask'] ? __('poem_language.ask') : __('poem_language.line',['language'=>$names[$reading['language']]['english']]) }}
        <select class="sh-input" {{ auth()->user()->isAdmin() ? 'data-shrang-select ' : '' }}name="language_choice" @required($reading['ask'])>
            <option value="">{{ $reading['ask'] ? __('poem_language.ask') : $names[$reading['language']]['english'] }}</option>
            @foreach($reading['ask'] ? ['fa_af','fa_ir'] : [$reading['selected']] as $code)
                <option value="{{ $code }}">{{ $names[$code]['english'] ?? $code }}</option>
            @endforeach
        </select>
    </label>
@endif
