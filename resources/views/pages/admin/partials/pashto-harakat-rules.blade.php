@php($extra = \App\Services\Pashto\PronunciationRules::extra($controls,$dari?'fa_af':'ps'))
<section data-pashto-panel="harakat-rules" id="harakat-rules" class="sh-card" aria-labelledby="harakat-rules-heading">
    <h2 id="harakat-rules-heading">Harakat AI rules</h2>
    @include('pages.admin.partials.pashto-card-message', ['card' => 'harakat-rules'])
    @php($ruleError = session('pashto_error_card') === 'harakat-rules')
    <p class="sh-text-muted">{{ $dari ? __('admin_pronunciation.rules_help') : 'Before singing, an AI adds vowel marks (harakat) to Pashto lyrics. These rules tell that AI how to do it.' }}</p>
    @unless($dari)
        <h3>{{ __('admin_pronunciation.spoken_rules') }}</h3>
        <ul>
            @foreach(array_diff_key($extra,['base'=>true]) as $spokenRule)
                <li>{{ $spokenRule['text'] }} <bdi lang="ps" dir="rtl">{{ $spokenRule['example'] }}</bdi></li>
            @endforeach
        </ul>
        <form method="POST" class="rule-form" action="{{ route($pronunciationRoute.'rules.spoken-heh') }}">
            @csrf
            <label>{{ __('admin_pronunciation.heh_label') }}
                <textarea name="spoken_heh" class="sh-input" lang="ps" dir="rtl" rows="2">{{ old('spoken_heh', implode("\n", $controls['spoken_heh'])) }}</textarea>
            </label>
            <small>{{ __('admin_pronunciation.heh_help') }}</small>
            <div><button class="sh-btn sh-btn--primary">{{ __('admin_pronunciation.heh_save') }}</button></div>
        </form>
    @endunless
    <ol class="rule-list" role="list">
        @foreach(($controls['rules']+$extra) as $id => $rule)
            <li class="rule" data-rule-id="{{ $id }}">
                <h3 class="rule-heading">
                    Rule {{ $loop->iteration }}
                    @if(in_array($id, $builtInRules, true))<span class="rule-built-in">Built-in</span>@endif
                </h3>
                @if(in_array($id,['base','fill']))<strong>{{ __('admin_sounds.'.$id) }}</strong>@endif
                <p class="rule-copy"  dir="auto">{{ $rule['text'] }}</p>
                @switch($id)
                    @case('final-vowel-jazm')
                        <p class="sh-text-muted">Stops the singer from cutting off vowel endings (<bdi lang="{{ $dari ? 'fa-AF' : 'ps' }}" dir="rtl">سَه</bdi>, not <bdi lang="{{ $dari ? 'fa-AF' : 'ps' }}" dir="rtl">سَهْ</bdi>).</p>
                        @break
                    @case('zer-before-e')
                        <p class="sh-text-muted">Keeps <bdi lang="{{ $dari ? 'fa-AF' : 'ps' }}" dir="rtl">چې</bdi> sounding 'che', not 'chi-e'.</p>
                        @break
                    @case(\App\Services\Pashto\PronunciationRules::ZWARAKAI)
                        <p class="sh-text-muted">Short ə endings (<bdi lang="{{ $dari ? 'fa-AF' : 'ps' }}" dir="rtl">په، نه، به</bdi>) are written <bdi lang="{{ $dari ? 'fa-AF' : 'ps' }}" dir="rtl">ۀ</bdi> so the singer says 'pə', not 'pah'.</p>
                        @break
                @endswitch
                @if($rule['example'])<div lang="{{ $dari ? 'fa-AF' : 'ps' }}" dir="rtl" style="text-align:start;width:fit-content">{{ $rule['example'] }}</div>@endif
                <div class="actions">
                    <form method="POST" action="{{ route($pronunciationRoute.'rules.save', ['rule' => $id]) }}">
                        @csrf
                        <input type="hidden" name="enabled" value="0">
                        <label class="rule-switch">
                            <input type="checkbox" role="switch" name="enabled" value="1" data-rule-switch
                                aria-label="Rule {{ $loop->iteration }}" @checked($rule['enabled'])>
                            <span class="rule-state" aria-hidden="true">{{ $rule['enabled'] ? 'On' : 'Off' }}</span>
                        </label>
                    </form>

                        <form method="POST" action="{{ route($pronunciationRoute.'rules.delete', ['rule' => $id]) }}">
                            @csrf
                            @method('DELETE')
                            <button class="sh-btn sh-btn--ghost">Delete</button>
                        </form>

                </div>
                @php($editError = $ruleError && old('_pashto_rule') === $id)
                <details @if($editError) open @endif>
                    <summary class="sh-btn sh-btn--ghost" data-edit-pashto-rule="{{ $loop->iteration }}">Edit</summary>
                    <form method="POST" class="rule-form" action="{{ route($pronunciationRoute.'rules.save', ['rule' => $id]) }}">
                        @csrf
                        <label>Rule <textarea class="sh-input" name="text" maxlength="{{ in_array($id,['base','fill','spoken-ending'])?6000:300 }}" dir="auto" required>{{ $editError ? old('text', $rule['text']) : $rule['text'] }}</textarea></label>
                        @unless(in_array($id,['base','fill']))
                        <label>{{ $dari ? __('admin_pronunciation.example') : 'Pashto example (optional)' }} <input class="sh-input" name="example" value="{{ $editError ? old('example', $rule['example']) : $rule['example'] }}" lang="{{ $dari ? 'fa-AF' : 'ps' }}" dir="rtl" maxlength="300"></label>
                        @endunless
                        <div><button class="sh-btn sh-btn--primary">Save rule</button></div>
                    </form>
                </details>
            </li>
        @endforeach
    </ol>
    <details id="pashto-new-rule" @if($ruleError && old('_pashto_rule') === null) open @endif>
        <summary class="sh-btn sh-btn--secondary">+ Add a new rule</summary>
        <form method="POST" class="rule-form" action="{{ route($pronunciationRoute.'rules.save') }}">
            @csrf
            <input type="hidden" name="enabled" value="1">
            <label>New rule <textarea class="sh-input" name="text" maxlength="300" dir="auto" required>{{ $ruleError && old('_pashto_rule') === null ? old('text') : '' }}</textarea></label>
            <label>{{ $dari ? __('admin_pronunciation.example') : 'Pashto example (optional)' }} <input class="sh-input" name="example" value="{{ $ruleError && old('_pashto_rule') === null ? old('example') : '' }}" lang="{{ $dari ? 'fa-AF' : 'ps' }}" dir="rtl" maxlength="300"></label>
            <div class="actions">
                <button class="sh-btn sh-btn--primary">Save rule</button>
                <button type="button" class="sh-btn sh-btn--ghost" id="pashto-cancel-new-rule">Cancel</button>
            </div>
        </form>
    </details>
</section>
