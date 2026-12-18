@php $extra = \App\Services\Pashto\PronunciationRules::extra($controls,$dari?'fa_af':'ps'); @endphp
<section data-pashto-panel="harakat-rules" id="harakat-rules" class="sh-card" aria-labelledby="harakat-rules-heading">
    <h2 id="harakat-rules-heading">Harakat AI rules</h2>
    @include('pages.admin.partials.pashto-card-message', ['card' => 'harakat-rules'])
    @php $ruleError = session('pashto_error_card') === 'harakat-rules'; @endphp
    <p class="sh-text-muted">{{ $dari ? __('admin_pronunciation.rules_help') : __('admin_sounds.mark_help') }}</p>
    <p class="sh-text-muted">{{ __('admin_sounds.rule_note') }}</p>
    @php
        $defaults = \App\Services\Pashto\PronunciationRules::DEFAULTS
            + \App\Services\Pashto\PronunciationRules::extra(['spoken_heh'=>$controls['spoken_heh'] ?? []], $dari?'fa_af':'ps');
    @endphp
    <ol class="rule-list" role="list">
        @foreach(($controls['rules']+$extra) as $id => $rule)
            <li class="rule" data-rule-id="{{ $id }}">
                <h3 class="rule-heading">
                    Rule {{ $loop->iteration }}
                    @if(isset($extra[$id]) || in_array($id, $builtInRules, true))<span class="rule-built-in">Built-in</span>@endif
                </h3>
                @if(in_array($id,['base','fill']))<strong>{{ __('admin_sounds.'.$id) }}</strong>@endif
                @php
                    $original = ($defaults[$id]['text'] ?? null) === $rule['text'];
                    $context = !$original && preg_match('/^(\p{Arabic}+):\s*([\p{Arabic}\p{M}]+)\s*=/u', $rule['example'] ?? '', $reading);
                    $summary = $context ? 'context' : $id;
                    $exampleKey = $dari && $id==='base' ? 'dari' : $summary;
                    $sample = ($original && ($defaults[$id]['example'] ?? null) === $rule['example'])
                        ? (__('admin_sounds.examples')[$exampleKey] ?? $rule['example']) : ($context ? $reading[1].' → '.$reading[2] : $rule['example']);
                    $sample = $sample ?: (__('admin_sounds.examples')[$exampleKey] ?? null);
                @endphp
                <p class="rule-copy" dir="auto">{{ $original || ($context && str_contains($rule['text'], 'two readings')) ? __('admin_sounds.marking.'.$summary) : $rule['text'] }}</p>
                <div dir="ltr"><bdi>{{ $sample ?: __('admin_sounds.add_example') }}</bdi></div>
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
                @php $editError = $ruleError && old('_pashto_rule') === $id; @endphp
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
