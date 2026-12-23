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

    public function test_narration_requires_audio_instead_of_a_song_creation_link(): void
    {
        $heading = '<h2 id="studio-next-title">Next</h2>';
        $audio = '<div class="studio-secondary-actions"><a href="/audio" download>Download</a></div>';
        Http::fakeSequence()->push($heading.$audio)->push($heading)->push($heading.$audio);
        $get = fn () => Http::get('https://example.test/studio');
        self::assertNull(LiveCheck::contentFailure('Narration Studio', $get()));
        self::assertSame('Narration Studio missing audio download', LiveCheck::contentFailure('Narration Studio', $get()));
        self::assertNotNull(LiveCheck::contentFailure('Studio', $get()));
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
        $offer = '<section id="song-offer"><h2>Next song</h2><a data-other-packs href="/credits">Packs</a>'
            .'<form method="POST" action="/credits/buy"><input name="package_id" value="pack"><button>Buy</button></form></section>';
        $cases = [
            ['Create', $offer, null],
            ['Create', $offer.$choice, 'Create missing gated editor'],
            ['Create', str_replace('package_id', 'empty', $offer), 'Create missing buy screen'],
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

    public function test_quick_pages_cover_every_interface_and_both_pronunciation_pages(): void
    {
        $pages = new LivePages;
        $public = iterator_to_array($pages->quickPublicPages());
        $member = iterator_to_array($pages->quickMemberPages('/studio/sample'));
        self::assertCount(39, array_unique($public));
        self::assertCount(3, array_unique($member));
        foreach (array_keys(config('interface.locales')) as $locale) {
            $prefix = $locale === 'en' ? '' : '/'.$locale;
            self::assertContains($prefix ?: '/', $public);
            self::assertContains($prefix.'/pricing', $public);
            self::assertContains($prefix.'/login', $public);
        }
        self::assertContains('/create', $member);
        self::assertContains('/dashboard', $member);
        self::assertContains('/studio/sample', $member);
        self::assertCount(2, iterator_to_array($pages->quickMemberPages(null)));
        self::assertSame(['/admin', '/admin/jobs', '/admin/payments', '/admin/pronunciation/pashto',
            '/admin/pronunciation/dari', '/admin/email'], $pages->quickAdminPages());
        Http::fakeSequence()->push('<html lang="en"></html>');
        $response = Http::get('https://example.test/create');
        self::assertSame('Create language mismatch for ps', LiveCheck::contentFailure('Create', $response, 'ps'));
        $this->artisan('shrang:live-check --quick')->assertFailed();
    }

    public function test_sections_keep_only_safe_navigation_on_the_current_page(): void
    {
        $html = '<a href="/admin/jobs?section=failed_today&amp;refresh=1"></a>'
            .'<a href="/admin/other?section=users"></a><a href="/admin/jobs?section[]=bad"></a>';
        self::assertSame(['/admin/jobs?section=failed_today'],
            iterator_to_array((new LivePages)->sections('/admin/jobs', $html)));
    }
}
