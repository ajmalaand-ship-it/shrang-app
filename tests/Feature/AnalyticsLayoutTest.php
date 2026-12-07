<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class AnalyticsLayoutTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['analytics.posthog_token' => 'synthetic-layout-test']);
    }

    public function test_guest_layouts_load_analytics_once_without_replacing_existing_css(): void
    {
        foreach (['app', 'auth', 'public'] as $layout) {
            $html = view('layouts.'.$layout)->render();
            self::assertSame(1, substr_count($html, 'name="shrang-analytics-user"'));
            self::assertStringContainsString('name="shrang-analytics-user" content=""', $html);
            self::assertSame(1, substr_count($html, '<script type="module"'));
            self::assertStringContainsString('/css/shrang.css', $html);
            self::assertDoesNotMatchRegularExpression('/<link[^>]+rel="stylesheet"[^>]+build\/assets\/app-/', $html);
        }
    }

    public function test_only_stable_internal_id_is_supplied_for_identification(): void
    {
        $user = new User(['id' => '11111111-1111-4111-8111-111111111111', 'name' => 'Synthetic Name', 'email' => 'private@example.test', 'role' => 'user', 'is_active' => true]);
        $user->id = '11111111-1111-4111-8111-111111111111';
        auth()->setUser($user);
        $html = view('components.analytics')->render();
        self::assertStringContainsString('content="11111111-1111-4111-8111-111111111111"', $html);
        self::assertStringNotContainsString('private@example.test', $html);
        self::assertStringNotContainsString('Synthetic Name', $html);
    }

    public function test_missing_build_cannot_break_page_rendering(): void
    {
        $this->app->usePublicPath('/tmp/shrang-analytics-no-build-'.bin2hex(random_bytes(8)));
        self::assertSame('', trim(view('components.analytics')->render()));
    }

    public function test_admin_layout_remains_uninstrumented(): void
    {
        $html = file_get_contents(resource_path('views/layouts/admin.blade.php'));
        self::assertStringNotContainsString('components.analytics', $html);
    }
}
