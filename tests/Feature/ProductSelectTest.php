<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProductSelectTest extends TestCase
{
    use \Tests\Support\BuildsIsolatedMediaSchema;

    public function test_product_controls_are_hidden_value_carriers_and_admin_is_unchanged(): void
    {
        Http::preventStrayRequests();
        $paths = ['create/index', 'studio/index', 'player/show', 'account/index', 'discover/index', 'static/support'];
        $count = 0; $forms = '';
        foreach ($paths as $path) {
            $source = file_get_contents(resource_path('views/pages/'.$path.'.blade.php'));
            preg_match_all('~<select\b.*?</select>~s', $source, $matches);
            foreach ($matches[0] as $select) {
                $this->assertStringContainsString('data-shrang-select hidden tabindex="-1" aria-hidden="true"', $select);
                $count++;
                if ($path === 'create/index') continue; // Full Create fixture comes from SharedInteractionTest.
                $html = Blade::render($select, ['user' => new User(['preferred_language' => 'en', 'locale' => 'fa_ir']), 'filters' => [], 'songLanguages' => app(\App\Services\LanguageService::class)->generationLanguages()]);
                $forms .= '<form data-page="'.$path.'" id="other-'.($count-5).'" action="/never-send" method="post"><label>Product field</label>'.$html.'<button type="submit">Submit</button><button type="reset">Reset</button></form>';
            }
        }
        $this->assertSame(9, $count);
        foreach (glob(resource_path('views/pages/admin/*/*.blade.php')) as $path) {
            $this->assertStringNotContainsString('data-shrang-select', file_get_contents($path));
        }
        $this->assertStringNotContainsString('shrang-select.js', file_get_contents(resource_path('views/layouts/admin.blade.php')));
        $directory = sys_get_temp_dir().'/shrang-interaction-fixtures';
        if (!is_dir($directory)) mkdir($directory, 0700, true);
        file_put_contents($directory.'/product-selects.html', '<!doctype html><html><head><meta charset="utf-8"><link rel="stylesheet" href="/css/shrang.css"></head><body><main style="padding:20px;max-width:700px;margin:auto">'.$forms.'</main><script src="/js/shrang-select.js" defer></script></body></html>');
    }
    public function test_full_product_page_fixtures_keep_one_shared_dropdown_script(): void
    {
        Http::preventStrayRequests();
        $this->rebuildIsolatedMediaSchema();
        $user = new User(['name' => 'Synthetic User', 'email' => 'synthetic@example.test', 'role' => 'user',
            'locale' => 'en', 'preferred_language' => 'en', 'credit_balance' => 28]);
        $user->created_at = now();
        $this->actingAs($user);
        view()->share('errors', new \Illuminate\Support\ViewErrorBag());
        $data = ['user' => $user, 'googleConnected' => false, 'songSpendable' => 28, 'locale' => 'en',
            'direction' => 'ltr', 'isRtl' => false, 'filters' => [],
            'songLanguages' => app(\App\Services\LanguageService::class)->generationLanguages(),
            'clips' => new \Illuminate\Pagination\LengthAwarePaginator([], 0, 12)];
        $directory = sys_get_temp_dir().'/shrang-interaction-fixtures';
        if (! is_dir($directory)) mkdir($directory, 0700, true);
        foreach (['account' => 'pages.account.index', 'discover' => 'pages.discover.index', 'support' => 'pages.static.support'] as $name => $view) {
            $html = view($view, $data)->render();
            $this->assertSame(1, substr_count($html, '/js/shrang-select.js'));
            file_put_contents(sys_get_temp_dir().'/shrang-interaction-fixtures/full-'.$name.'.html', $html);
        }
    }

}
