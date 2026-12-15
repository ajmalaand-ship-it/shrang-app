<?php

namespace Tests\Feature;

use App\Console\Commands\LiveCheck;
use App\Support\LivePages;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class LiveCheckTest extends TestCase
{
    public function test_live_check_flags_server_errors_and_rejected_sessions_without_printing_bodies(): void
    {
        Http::fakeSequence()->push('private body', 500)->pushStatus(200)
            ->push('', 302, ['Location' => '/login'])->push('', 301, ['Location' => '/help']);
        $get = fn () => Http::withoutRedirecting()->get('https://example.test/page');
        self::assertSame('500 Internal Server Error', LiveCheck::failure($get(), false));
        self::assertNull(LiveCheck::failure($get(), true));
        self::assertSame('Unexpected login redirect', LiveCheck::failure($get(), true));
        self::assertNull(LiveCheck::failure($get(), false));
        self::assertNotNull(LiveCheck::failure(new \RuntimeException('sensitive'), false));
        $this->artisan('shrang:live-check')->assertFailed();
        Http::assertSentCount(4);
    }

    public function test_sections_keep_only_safe_navigation_on_the_current_page(): void
    {
        $html = '<a href="/admin/jobs?section=failed_today&amp;refresh=1"></a>'
            .'<a href="/admin/other?section=users"></a><a href="/admin/jobs?section[]=bad"></a>';
        self::assertSame(['/admin/jobs?section=failed_today'],
            iterator_to_array((new LivePages)->sections('/admin/jobs', $html)));
    }
}
