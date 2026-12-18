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

    public function test_content_checks_reject_incomplete_success_pages_and_redirects(): void
    {
        $heading = '<section aria-labelledby="studio-next-title"><h2 id="studio-next-title">What next?</h2>';
        $card = '<div data-another-song><a href="/create?lang=ps">Make another song</a></div>';
        $group = '<div class="song-studio-actions">';
        $downloads = '<div class="studio-secondary-actions"></div>';
        $actions = $group.$heading.'</section>'.$downloads;
        $missing = 'Studio missing another song or credits action';
        $choice = '<div data-choice-screen><button data-choice="have">Lyrics</button></div>';
        $steps = implode('', array_map(fn ($n) => '<section data-step="'.$n.'"></section>', range(1, 6)));
        $pack = '<div class="sh-card credits-package"><div class="credits-package__name">Starter</div>';
        $price = '<div class="credits-package__price">$5</div>';
        $cases = [
            ['Studio', $actions.$card.'</div>', null],
            ['Studio', $actions.'</div>', $missing],
            ['Studio', $actions.str_replace('<div ', '<div hidden ', $card).'</div>', $missing],
            ['Studio', $actions.str_replace('<a ', '<a hidden ', $card).'</div>', $missing],
            ['Studio', $actions.str_replace('/create?lang=ps', '', $card).'</div>', $missing],
            ['Studio', $actions.'</div>'.$card, $missing],
            ['Studio', $group.$heading.$card.'</section>'.$downloads.'</div>', $missing],
            ['Studio', $group.$heading.'</section>'.$card.$downloads.'</div>', $missing],
            ['Studio', $card, 'Studio missing What next heading'],
            ['Create', $choice.$steps, null],
            ['Create', $choice, 'Create missing steps'],
            ['Create', $steps, 'Create missing choice'],
            ['Pricing', $pack.$price.'</div>', null],
            ['Pricing', $pack.'</div>', 'Pricing missing package name and price'],
        ];
        $sequence = Http::fakeSequence();
        foreach ($cases as [, $body]) {
            $sequence->push($body);
        }
        $sequence->push('', 302, ['Location' => '/']);
        $get = fn () => Http::withoutRedirecting()->get('https://example.test/page');
        foreach ($cases as [$page, , $expected]) {
            self::assertSame($expected, LiveCheck::contentFailure($page, $get()));
        }
        self::assertNotNull(LiveCheck::contentFailure('Studio', $get()));
    }

    public function test_sections_keep_only_safe_navigation_on_the_current_page(): void
    {
        $html = '<a href="/admin/jobs?section=failed_today&amp;refresh=1"></a>'
            .'<a href="/admin/other?section=users"></a><a href="/admin/jobs?section[]=bad"></a>';
        self::assertSame(['/admin/jobs?section=failed_today'],
            iterator_to_array((new LivePages)->sections('/admin/jobs', $html)));
    }
}
