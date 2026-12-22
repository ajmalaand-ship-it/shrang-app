<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Tests\TestCase;

final class AdminTableLayoutTest extends TestCase
{
    public function test_approved_admin_table_pages_use_the_shared_wide_scrollable_layout(): void
    {
        $pages = ['clips', 'users', 'jobs', 'ai-usage', 'payments', 'audit-log'];

        foreach ($pages as $page) {
            $view = file_get_contents(resource_path("views/pages/admin/{$page}/index.blade.php"));

            self::assertStringContainsString(
                "admin-content--table-list",
                $view,
                "The {$page} table page must opt into the shared desktop table layout."
            );
        }

        $layout = file_get_contents(resource_path('views/layouts/admin.blade.php'));
        self::assertStringContainsString("@yield('admin-content-class')", $layout);

        foreach ([resource_path('css/shrang.css'), public_path('css/shrang.css')] as $stylesheet) {
            $css = file_get_contents($stylesheet);

            self::assertStringContainsString('.admin-content--table-list .sh-page-wrap { max-width: none; }', $css);
            self::assertStringContainsString('.admin-content--table-list .sh-card__body { overflow-x: auto; }', $css);
        }
    }

    public function test_clips_and_users_keep_the_approved_columns_filters_and_actions(): void
    {
        $clips = file_get_contents(resource_path('views/pages/admin/clips/index.blade.php'));
        foreach (['Clip title', 'User or email', 'Status', 'Visibility', 'Type'] as $filter) {
            self::assertStringContainsString($filter, $clips);
        }
        foreach (['<th>Clip</th>', '<th>User</th>', '<th>Type</th>', '<th>Status</th>', '<th>Visibility</th>', '<th>Audio</th>', '<th>Cover</th>', '<th>Reel</th>', '<th>Latest Job</th>', '<th>Created</th>', '<th>Open</th>'] as $column) {
            self::assertStringContainsString($column, $clips);
        }
        foreach (['Ready', 'Failed', 'Missing', "route('admin.users.show'", "route('admin.jobs.index'", "route('studio.show'", "route('player.show'"] as $content) {
            self::assertStringContainsString($content, $clips);
        }
        self::assertStringContainsString('$clips->links()', $clips);

        \Illuminate\Support\Facades\Http::preventStrayRequests();
        foreach (glob(database_path('migrations/*.php')) as $file) {
            if (! str_ends_with($file, 'add_uploaded_video_to_media_assets_type.php')) {
                (require $file)->up();
            }
        }
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $user = User::factory()->create(['is_active' => true]);
        $response = $this->actingAs($admin)->get(route('admin.users.index'))->assertOk()
            ->assertSee('id="more-columns"', false)->assertDontSeeText('Open section');
        $dom = new \DOMDocument;
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);
        $table = '//table[contains(@class,"user-list")]';
        $headers = $xpath->query($table.'/thead/tr/th');
        self::assertSame([
            'Name', 'Country', 'Song language', 'Interface language', 'Credits', 'Paid/Free', 'Joined', 'Last active',
            'Most-used song language', 'Browser language at signup', 'Role', 'Clips', 'Failed', 'Verification', 'Status',
        ], array_map(fn ($th) => trim($th->textContent), iterator_to_array($headers)));
        self::assertSame(7, $xpath->query($table.'/thead/tr/th[@class="extra-col"]')->length);
        $cells = $xpath->query($table.'/tbody/tr/td[1][a[@href="'.route('admin.users.show', $user).'"]]');
        self::assertSame(1, $cells->length);
        self::assertStringContainsString($user->email, $cells->item(0)->textContent);
    }

    public function test_shared_layout_is_scoped_away_from_dashboard_and_public_views(): void
    {
        $dashboard = file_get_contents(resource_path('views/pages/admin/dashboard.blade.php'));
        self::assertStringNotContainsString('admin-content--table-list', $dashboard);

        $publicViews = glob(resource_path('views/pages/*.blade.php')) ?: [];
        foreach ($publicViews as $view) {
            self::assertStringNotContainsString('admin-content--table-list', file_get_contents($view));
        }
    }

    public function test_ai_usage_reuses_informational_summary_cards_and_audit_columns_are_separated(): void
    {
        $usage = file_get_contents(resource_path('views/pages/admin/ai-usage/index.blade.php'));
        self::assertStringContainsString('<div class="admin-stats"', $usage);
        self::assertSame(1, substr_count($usage, 'class="sh-card admin-stat"'));
        self::assertStringNotContainsString('role="button"', $usage);
        self::assertStringNotContainsString('onclick=', $usage);

        $audit = file_get_contents(resource_path('views/pages/admin/audit-log/index.blade.php'));
        self::assertStringContainsString('admin-page__table admin-audit-table', $audit);

        foreach ([resource_path('css/shrang.css'), public_path('css/shrang.css')] as $stylesheet) {
            $css = file_get_contents($stylesheet);
            self::assertStringContainsString('.admin-audit-table th:nth-child(3)', $css);
            self::assertStringContainsString('.admin-audit-table th:nth-child(4)', $css);
        }
    }
}
