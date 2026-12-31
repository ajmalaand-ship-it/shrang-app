<?php

namespace App\Console\Commands;

use App\Models\Clip;
use App\Models\User;
use App\Support\LivePages;
use Illuminate\Console\Command;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response as Status;
use Throwable;

final class LiveCheck extends Command
{
    protected $signature = 'shrang:live-check {--quick : Check only key localized, member and Admin pages}';
    protected $description = 'Check public, test member and Admin pages on the live site with GET only';

    private const ORIGIN = 'https://shrang.com';

    private int $failures = 0;

    private array $content = [];

    public function handle(LivePages $pages): int
    {
        if (!app()->isProduction() || rtrim(config('app.url'), '/') !== self::ORIGIN || config('session.driver') !== 'file') {
            $this->error('Run on the live Shrang installation with file sessions.');

            return self::FAILURE;
        }
        $this->failures = 0;
        $users = User::where('is_active', true)->whereNotNull('email_verified_at')->whereNull('deletion_started_at');
        $member = (clone $users)->where('role', 'user')->where('is_test', true)->sole();
        $admin = $users->where('role', 'admin')->sole();

        $this->content = ['/create' => 'Create'];
        $quick = $this->option('quick');
        $memberStudio = $this->expectStudio($member);
        $memberPaths = $quick ? $pages->quickMemberPages($memberStudio) : $pages->memberPages($member);
        $this->authenticated('member', $member, $memberPaths, $pages);

        if ($quick) {
            // Most workspace languages share /create. Preview in disposable sessions without changing preferences.
            $this->content = ['/create' => 'Create'];
            foreach (array_keys(config('interface.locales')) as $locale) {
                $this->authenticated('admin', $admin, ['/create'], $pages, $locale);
            }
        }

        // Exercise the Admin's personal Studio too, separately from the Admin dashboard.
        $this->content = [];
        $this->expectStudio($admin);
        $adminPaths = $quick ? $pages->quickAdminPages() : iterator_to_array($pages->adminPages($member), false);
        array_push($adminPaths, ...array_keys($this->content));
        $this->authenticated('admin', $admin, $adminPaths, $pages);

        $public = iterator_to_array($quick ? $pages->quickPublicPages() : $pages->publicPages(), false);
        $this->content = ['/pricing' => 'Pricing'];
        foreach ($public as $path) {
            if (str_ends_with($path, '/pricing')) {
                $this->content[$path] = 'Pricing';
            }
        }
        $this->check('public', $public, $pages);
        $this->line("Failures: {$this->failures}");

        return $this->failures ? self::FAILURE : self::SUCCESS;
    }

    private function expectStudio(User $owner): ?string
    {
        $recordings = Clip::where('user_id', $owner->id)->where('status', 'ready')
            ->whereNull('ai_metadata->studio_draft') // Draft URLs redirect to their parent until the owner decides.
            ->whereHas('mediaAssets', fn ($q) => $q->where('type', 'song_audio')
                ->where('is_primary', true)->where('lifecycle_status', 'ready'))
            ->latest();
        // Narrations also have primary song_audio, but deliberately omit song-only actions.
        $song = (clone $recordings)->whereNull('ai_metadata->narration')->first();
        if ($owner->isAdmin() && ($reading = $recordings->whereNotNull('ai_metadata->narration')->first())) {
            $this->content[route('studio.show', $reading, false)] = 'Narration Studio';
        }
        if (!$song) {
            $this->error('FAIL Studio content check requires a completed song for '.$owner->role);
            $this->failures++;

            return null;
        }

        $path = route('studio.show', $song, false);
        $this->content[$path] = 'Studio';

        return $path;
    }

    private function authenticated(string $group, User $user, iterable $paths, LivePages $pages, ?string $preview = null): void
    {
        // CLI-only, one disposable file session per role. No login POST or web authentication exception.
        $session = clone app('session')->driver();
        $session->setId(null);
        $session->flush();
        $session->start();
        $session->put(Auth::guard('web')->getName(), $user->getAuthIdentifier());
        if ($user->isAdmin()) {
            // Keep ordinary Admin probes out of language and region tracking too.
            $session->put('interface_preview', $preview ?? $user->preferredLocale());
        }
        $name = $session->getName();
        $prefix = CookieValuePrefix::create($name, app('encrypter')->getKey());
        $cookie = $name.'='.rawurlencode(encrypt($prefix.$session->getId(), false));
        try {
            $session->save();
            $this->check($group, $paths, $pages, ['Cookie' => $cookie], $preview);
        } finally {
            $session->getHandler()->destroy($session->getId());
        }
    }

    private function check(string $group, iterable $paths, LivePages $pages, array $headers = [], ?string $preview = null): void
    {
        $pending = array_unique(iterator_to_array($paths, false));
        $seen = [];
        while ($pending) {
            $batch = array_splice($pending, 0, $headers ? 1 : 3);
            $responses = Http::pool(function (Pool $pool) use ($batch, $headers) {
                foreach ($batch as $path) {
                    $pool->as($path)->withoutRedirecting()->withHeaders($headers)->connectTimeout(5)
                        ->timeout(30)->get(self::ORIGIN.$path);
                }
            });
            foreach ($batch as $path) {
                $seen[$path] = true;
                $response = $responses[$path] ?? null;
                $failure = self::failure($response, $group !== 'public');
                if (!$failure && isset($this->content[$path])) {
                    $page = $this->content[$path];
                    $failure = self::contentFailure($page, $response, $preview);
                    if (!$failure) {
                        $this->line("CONTENT $group $page PASS");
                    }
                }
                $status = $failure ?? (string) $response->status();
                $this->line(($failure ? 'FAIL' : 'PASS')." $group $status $path");
                if ($failure) {
                    $this->failures++;
                } elseif (!$this->option('quick') && $group === 'admin' && !str_contains($path, '?') && $response->ok()) {
                    foreach ($pages->sections($path, $response->body()) as $section) {
                        if (str_contains($section, '#')) {
                            $this->line("PANEL admin 200 $section");
                        } elseif (!isset($seen[$section]) && !in_array($section, $pending, true)) {
                            $pending[] = $section;
                        }
                    }
                }
            }
        }
        foreach (array_diff_key($this->content, $seen) as $page) {
            $this->error("FAIL $group $page missing from page list");
            $this->failures++;
        }
        if ($preview !== null) {
            $this->line("Create preview checked: $preview");
        } else {
            $count = count($seen);
            if ($group === 'admin' && $this->option('quick')) {
                $count += count(config('interface.locales'));
            }
            $this->line($group.' checked: '.$count);
        }
    }

    public static function contentFailure(string $page, Response $response, ?string $preview = null): ?string
    {
        if (!$response->ok() || trim($response->body()) === '') {
            return "$page content unavailable (HTTP ".$response->status().')';
        }

        $document = new \DOMDocument();
        $document->loadHTML($response->body(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        if ($preview !== null && $document->documentElement?->getAttribute('lang') !== $preview) {
            return "Create language mismatch for $preview";
        }
        $checks = match ($page) {
            'Narration Studio' => [
                'What next heading' => '//h2[@id="studio-next-title" and normalize-space()]',
                'audio download' => '//div[contains(concat(" ", normalize-space(@class), " "), " studio-secondary-actions ")]'
                    .'/a[@download and not(@data-download-reel) and normalize-space(@href) and normalize-space()]',
            ],
            'Studio' => [
                'What next heading' => '//h2[@id="studio-next-title" and normalize-space()]',
                'another song or credits action' => '//div[contains(concat(" ", normalize-space(@class), " "), " song-studio-actions ")]'
                    .'/section[@aria-labelledby="studio-next-title" and h2[@id="studio-next-title" and normalize-space()]]'
                    .'/following-sibling::div[contains(concat(" ", normalize-space(@class), " "), " studio-secondary-actions ")]'
                    .'/following-sibling::*[@data-another-song]//a[normalize-space(@href) and normalize-space()'
                    .' and not(ancestor-or-self::*[@hidden or @aria-hidden="true"])]',
            ],
            'Create' => $xpath->evaluate('boolean(//section[@id="song-offer"])') ? [
                'buy screen' => '//section[@id="song-offer" and not(@hidden)]'
                    .'[.//h2[normalize-space()] and (.//a[@data-other-packs and @href] or '
                    .'(count(.//div[@data-credit-offer]//input[@name="package_id" and @value]) = 3 and .//a[@class="offer-later" and @href and normalize-space()]))]'
                    .'//form[@method="POST" and @action][.//input[@name="package_id" and @value]]//button[normalize-space()]',
                'gated editor' => 'not(//*[@data-choice-screen or @data-step])',
            ] : [
                'choice' => '//*[@data-choice-screen]//*[@data-choice="have"]',
                'steps' => implode(' and ', array_map(fn ($n) => '//*[@data-step="'.$n.'"]', range(1, 6))),
            ],
            'Pricing' => [
                'package name and price' => '//div[contains(concat(" ", normalize-space(@class), " "), " credits-package ")]'
                    .'[.//*[contains(@class,"credits-package__name") and normalize-space()]]'
                    .'//*[contains(@class,"credits-package__price") and normalize-space()]',
            ],
        };
        foreach ($checks as $label => $query) {
            if (!$xpath->evaluate("boolean($query)")) {
                return "$page missing $label";
            }
        }

        return null;
    }

    public static function failure(mixed $response, bool $authenticated): ?string
    {
        if (!$response instanceof Response) {
            return $response instanceof Throwable ? class_basename($response) : 'No response';
        }
        $code = $response->status();
        $location = $response->header('Location');
        if (in_array($code, [301, 302, 303, 307, 308], true) && $location !== '') {
            return $authenticated && preg_match('~/login/?$~', (string) parse_url($location, PHP_URL_PATH))
                ? 'Unexpected login redirect' : null;
        }

        return $code === 200 ? null : $code.' '.(Status::$statusTexts[$code] ?? 'Unexpected response');
    }
}
