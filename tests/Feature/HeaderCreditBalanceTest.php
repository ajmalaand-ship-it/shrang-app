<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\CreditService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HeaderCreditBalanceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        Http::preventStrayRequests();
        config(['analytics.posthog_token' => null]);
        (require database_path('migrations/2026_05_24_133852_create_admin_settings_table.php'))->up();
        app(\App\Services\LanguageService::class)->interfaceLocales();
        Schema::create('users', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password');
            $t->string('preferred_language')->default('en');
            $t->string('role')->default('user');
            $t->boolean('is_active')->default(true);
            $t->integer('credit_balance')->default(0);
            $t->timestamp('email_verified_at')->nullable();
            $t->rememberToken();
            $t->timestamps();
        });
        Schema::create('credit_reservations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('user_id');
            $t->string('status');
            $t->integer('amount');
            $t->timestamp('expires_at');
        });
    }

    private function user(int $balance = 28): User
    {
        return User::create(['name' => 'Synthetic User', 'email' => Str::uuid().'@example.test',
            'password' => 'synthetic-password', 'credit_balance' => $balance, 'preferred_language' => 'en',
            'is_active' => true, 'role' => 'user', 'email_verified_at' => now()]);
    }

    private function reserve(User $user, int $amount, string $status = 'held', bool $expired = false): void
    {
        DB::table('credit_reservations')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id,
            'amount' => $amount, 'status' => $status, 'expires_at' => $expired ? now()->subHour() : now()->addHour()]);
    }

    private function header(array $data = []): string
    {
        return view('components.nav', $data)->render();
    }

    private function number(string $html): string
    {
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        $nodes = (new \DOMXPath($document))->query('//a[contains(@class,"sh-nav__credits-pill")]/strong');
        $this->assertCount(1, $nodes);

        return trim($nodes->item(0)->textContent);
    }

    public function test_guest_has_no_balance_and_does_not_query_credits(): void
    {
        DB::enableQueryLog();
        $html = $this->header();
        $this->assertStringNotContainsString('sh-nav__credits-pill', $html);
        $this->assertStringNotContainsString('id="sh-lang-btn"', $html);
        $this->assertSame([], DB::getQueryLog());
    }

    public function test_available_balance_uses_existing_service_and_one_read_only_query(): void
    {
        $user = $this->user(100);
        $other = $this->user();
        $this->reserve($user, 12);
        $this->reserve($user, 5);
        $this->reserve($user, 90, expired: true);
        $this->reserve($user, 30, status: 'released');
        $this->reserve($other, 20);
        $this->actingAs($user);
        DB::enableQueryLog();
        $html = $this->header();
        $queries = DB::getQueryLog();
        $this->assertSame('83', $this->number($html));
        $this->assertStringContainsString('Credits:', $html);
        $this->assertCount(1, $queries);
        $this->assertStringStartsWith('select', strtolower($queries[0]['query']));
        $this->assertStringContainsString('credit_reservations', $queries[0]['query']);
        $this->assertSame(100, $user->fresh()->credit_balance);
        $this->assertSame(5, DB::table('credit_reservations')->count());
    }

    public static function existingBalances(): array
    {
        return [['create', ['songSpendable' => 0], '0'], ['studio.show', ['regenerationSpendable' => 17], '17'],
            ['credits', ['balance' => 22], '22']];
    }

    #[DataProvider('existingBalances')]
    public function test_page_balance_is_reused_without_another_query(string $route, array $data, string $expected): void
    {
        $this->actingAs($this->user(28));
        request()->setRouteResolver(fn () => app('router')->getRoutes()->getByName($route));
        $this->mock(CreditService::class)->shouldNotReceive('spendableBalance');
        DB::enableQueryLog();
        $this->assertSame($expected, $this->number($this->header($data)));
        $this->assertSame([], DB::getQueryLog());
    }

    public function test_changed_balance_and_reservations_are_reflected_on_next_render(): void
    {
        $user = $this->user();
        $this->actingAs($user);
        $this->assertSame('28', $this->number($this->header()));
        DB::table('users')->where('id', $user->id)->update(['credit_balance' => 40]);
        $this->reserve($user, 9);
        $this->actingAs($user->fresh());
        $this->assertSame('31', $this->number($this->header()));
        DB::table('credit_reservations')->where('user_id', $user->id)->update(['status' => 'released']);
        $this->actingAs($user->fresh());
        $this->assertSame('40', $this->number($this->header()));
    }

    public function test_language_switch_retains_behavior_and_balance(): void
    {
        app(\App\Services\LanguageService::class)->setInterfaceEnabled('ps', true);
        $user = $this->user();
        $this->actingAs($user);
        $this->from('/')->get(route('lang.switch', 'ps'))->assertRedirect('/ps')
            ->assertSessionHas('locale', 'ps');
        $this->assertSame('ps', $user->fresh()->preferred_language);
        $this->assertSame(28, $user->fresh()->credit_balance);
        app()->setLocale('ps');
        $html = $this->header(['locale' => 'ps']);
        $this->assertSame(\App\Services\InterfaceFormat::number(28), $this->number($html));
        $this->assertStringContainsString('کریډېټونه', $html);
        foreach (['en', 'ps'] as $language) {
            $this->assertStringContainsString(route('lang.switch', $language), $html);
        }
    }

    public function test_shared_public_and_app_layouts_include_balance_and_admin_layout_does_not_include_normal_nav(): void
    {
        $this->actingAs($this->user());
        foreach (['layouts.app', 'layouts.public'] as $layout) {
            $this->assertSame('28', $this->number(view($layout)->render()));
        }
        $this->assertStringNotContainsString('components.nav', file_get_contents(resource_path('views/layouts/admin.blade.php')));
    }

    public function test_browser_fixtures_cover_guest_zero_normal_large_and_translated_headers(): void
    {
        $dir = sys_get_temp_dir().'/shrang-header-credit-fixtures';
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $user = $this->user();
        foreach (['en', 'ps', 'fa', 'ur', 'ar', 'hi'] as $locale) {
            $resolvedLocale = app(\App\Services\LanguageService::class)->resolveInterface($locale);
            app()->setLocale($resolvedLocale);
            foreach ([null, 0, 28, 2147483647] as $balance) {
                if ($balance === null) {
                    auth()->forgetUser();
                } else {
                    $user->credit_balance = $balance;
                    $this->actingAs($user);
                }
                $html = view('layouts.app', ['locale' => $resolvedLocale, 'direction' => in_array($resolvedLocale, ['ps', 'fa']) ? 'rtl' : 'ltr',
                    'isRtl' => in_array($resolvedLocale, ['ps', 'fa']), 'songSpendable' => $balance])->render();
                file_put_contents($dir.'/'.$locale.'-'.($balance === null ? 'guest' : $balance).'.html', $html);
                $balance === null ? $this->assertStringNotContainsString('sh-nav__credits-pill', $html)
                    : $this->assertSame(number_format($balance), $this->number($html));
            }
        }
    }
}
