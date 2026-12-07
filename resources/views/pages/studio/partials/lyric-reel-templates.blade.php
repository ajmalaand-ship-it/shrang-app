@foreach($lyricTemplates as $template => $label)
    <label class="sh-radio studio-reel-option">
        <img class="studio-reel-template-thumb" src="{{ asset('images/reel-templates/'.$template.'.webp') }}"
            alt="" width="54" height="96" loading="lazy">
        <input type="radio" name="template" value="{{ $template }}" @checked($loop->first)>
        <span class="studio-reel-option__body"><span class="studio-reel-option__title">{{ \App\Services\InterfaceFormat::named('ui.reel_template_labels.'.$template, $label) }}</span></span>
    </label>
@endforeach
