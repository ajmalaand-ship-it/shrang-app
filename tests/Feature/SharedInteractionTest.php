<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class SharedInteractionTest extends TestCase
{
    use \Tests\Support\BuildsIsolatedMediaSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rebuildIsolatedMediaSchema();
        app(\App\Services\LanguageService::class)->setInterfaceEnabled('ps', true);
        Http::preventStrayRequests();
        view()->share('errors', new ViewErrorBag());
        $this->actingAs(new User(['name' => 'Synthetic User', 'credit_balance' => 28, 'locale' => 'en']));
    }

    private function save(string $name, string $html): void
    {
        $directory = sys_get_temp_dir().'/shrang-interaction-fixtures';
        if (!is_dir($directory)) mkdir($directory, 0700, true);
        file_put_contents($directory.'/'.$name.'.html', $html);
        if ($evidence = getenv('SHRANG_BROWSER_EVIDENCE_DIR')) file_put_contents($evidence.'/'.$name.'.html', $html);
    }

    public function test_shared_layouts_and_create_provide_accessible_ui_for_browser_checks(): void
    {
        foreach (['en', 'ps', 'fa'] as $locale) {
            app()->setLocale($locale);
            $html = view('pages.create.index', ['locale' => $locale, 'direction' => $locale === 'en' ? 'ltr' : 'rtl',
                'isRtl' => $locale !== 'en', 'songCost' => 10, 'bedCost' => 10, 'songSpendable' => 28, 'lyricsMax' => 3000, 'legacySongCosts' => app(\App\Services\PricingService::class)->legacySongPrices()])->render();
            $this->assertStringContainsString('aria-controls="sh-lang-drop"', $html);
            $this->assertStringContainsString('aria-controls="sh-avatar-drop"', $html);
            $this->assertStringContainsString('data-shrang-select', $html);
            $this->assertSame(1, substr_count($html, 'id="sh-action-dialog"'));
            $this->save('create-'.$locale, $html);
        }
        foreach (['public', 'admin'] as $layout) {
            $html = view('layouts.'.$layout, ['songSpendable' => 28])->render();
            $this->assertSame(1, substr_count($html, 'id="sh-action-dialog"'));
        }
    }

    public function test_all_audited_handlers_render_for_cancel_confirm_browser_regressions(): void
    {
        $paths = ['studio/index', 'studio/partials/remove', 'studio/partials/reel-player',
            'admin/partials/song-advanced', 'admin/moderation/index', 'admin/discover/index', 'admin/pashto-pronunciation',
            'admin/payments/show', 'admin/users/show', 'admin/ai/index', 'admin/settings/index', 'admin/packages/index'];
        $forms = ''; $scripts = ''; $count = 0;
        $data = ['package' => (object)['name' => 'Owner\'s "quoted" package', 'is_active' => true],
            'payment' => (object)['amount_cents' => 1234], 'confirmation' => 'Change the Song credit cost? Future Song reservations and charges will use the new amount.'];
        foreach ($paths as $path) {
            $source = file_get_contents(resource_path('views/pages/'.$path.'.blade.php'));
            $this->assertDoesNotMatchRegularExpression('/\b(?:confirm|prompt|alert)\s*\(/', $source);
            preg_match_all('/onsubmit=("[^"]*"|\'[^\']*\')/', $source, $handlers);
            foreach ($handlers[0] as $handler) {
                if (!str_contains($handler, 'ShrangDialog')) continue;
                $attribute = Blade::render($handler, $data);
                $message = str_contains($attribute, 'dataset.confirmMessage')
                    ? ($path === 'admin/packages/index' ? 'Delete Owner\'s "quoted" package? This cannot be undone.' : $data['confirmation']) : '';
                $forms .= '<form id="case-'.$count.'" data-case="'.$path.'" action="/actions/'.$count.'" method="post" '.$attribute.' data-confirm-message="'.e($message).'" data-confirm="Delete this reel?">'
                    .'<input type="hidden" name="_token" value="synthetic-only"><input type="hidden" name="_method" value="DELETE">'
                    .'<input name="name" value="Synthetic package"><input name="credits" value="20"><input name="price_dollars" value="2.00">'
                    .'<input name="action" value="deduct"><input name="amount" value="12"><input name="reason" value="Synthetic reason" required>'
                    .'<input name="value" value="new" data-original="old"><button type="submit" name="intent" value="original">Act</button></form>';
                $count++;
            }
            if (str_starts_with($path, 'admin/')) {
                preg_match_all('~<script>(.*?)</script>~s', $source, $matches);
                $scripts .= implode("\n", $matches[1]);
            }
        }
        // Settings uses one shared decision form for pricing, access and upload changes.
        $this->assertSame(17, $count);
        $this->save('actions', '<html><head><link rel="stylesheet" href="/css/shrang.css"></head><body>'.$forms
            .'<select id="plain-select" class="sh-input"><option>Report reason</option></select>'
            .'<script>'.$scripts.';editingPackage={credits:10,price:"1.00"};</script>'
            .view('components.dialogs')->render().'</body></html>');
    }
}
