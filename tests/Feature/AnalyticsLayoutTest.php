<?php

namespace Tests\Feature;

use Tests\TestCase;

class AnalyticsLayoutTest extends TestCase
{
    public function test_public_layouts_keep_existing_styles_and_have_no_removed_analytics_bundle(): void
    {
        foreach (['app', 'auth', 'public'] as $layout) {
            $html = view('layouts.'.$layout)->render();
            self::assertStringNotContainsString('shrang-analytics-user', $html);
            self::assertStringNotContainsString('analytics-build', $html);
            self::assertStringContainsString('/css/shrang.css', $html);
            self::assertDoesNotMatchRegularExpression('/<link[^>]+rel="stylesheet"[^>]+build\/assets\/app-/', $html);
        }
    }
}
