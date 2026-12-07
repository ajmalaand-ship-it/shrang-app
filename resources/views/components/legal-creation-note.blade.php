@if(app(\App\Services\LegalSettings::class)->enabled())
    <p class="sh-text-muted" style="font-size:0.875rem;">{{ __('ui.legal.note') }}</p>
    @once
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                document.querySelectorAll('[data-legal-acceptance]').forEach(group => {
                    const checkbox = group.querySelector('input[type="checkbox"]');
                    const button = group.nextElementSibling;
                    const update = () => { button.disabled = !checkbox.checked; };
                    checkbox.addEventListener('change', update);
                    window.addEventListener('pageshow', update);
                    update();
                });
            });
        </script>
    @endonce
@endif
