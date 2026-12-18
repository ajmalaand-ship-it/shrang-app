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
    protected $signature = 'shrang:live-check';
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
        $this->expectStudio($member);
        $this->authenticated('member', $member, $pages->memberPages($member), $pages);

        // Exercise the Admin's personal Studio too, separately from the Admin dashboard.
        $this->content = [];
        $studio = $this->expectStudio($admin);
        $adminPaths = iterator_to_array($pages->adminPages($member), false);
        if ($studio) {
            $adminPaths[] = $studio;
        }
        $this->authenticated('admin', $admin, $adminPaths, $pages);

        $public = iterator_to_array($pages->publicPages(), false);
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
        $song = Clip::where('user_id', $owner->id)->where('status', 'ready')
            ->whereHas('mediaAssets', fn ($q) => $q->where('type', 'song_audio')
                ->where('is_primary', true)->where('lifecycle_status', 'ready'))
            ->latest()->first();
        if (!$song) {
            $this->error('FAIL Studio content check requires a completed song for '.$owner->role);
            $this->failures++;

            return null;
        }

        $path = route('studio.show', $song, false);
        $this->content[$path] = 'Studio';

        return $path;
    }

    private function authenticated(string $group, User $user, iterable $paths, LivePages $pages): void
    {
        // CLI-only, one disposable file session per role. No login POST or web authentication exception.
        $session = clone app('session')->driver();
        $session->setId(null);
        $session->flush();
        $session->start();
        $session->put(Auth::guard('web')->getName(), $user->getAuthIdentifier());
        $name = $session->getName();
        $prefix = CookieValuePrefix::create($name, app('encrypter')->getKey());
        $cookie = $name.'='.rawurlencode(encrypt($prefix.$session->getId(), false));
        try {
            $session->save();
            $this->check($group, $paths, $pages, ['Cookie' => $cookie]);
        } finally {
            $session->getHandler()->destroy($session->getId());
        }
    }

    private function check(string $group, iterable $paths, LivePages $pages, array $headers = []): void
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
                    $failure = self::contentFailure($page, $response);
                    if (!$failure) {
                        $this->line("CONTENT $group $page PASS");
                    }
                }
                $status = $failure ?? (string) $response->status();
                $this->line(($failure ? 'FAIL' : 'PASS')." $group $status $path");
                if ($failure) {
                    $this->failures++;
                } elseif ($group === 'admin' && !str_contains($path, '?') && $response->ok()) {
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
        $this->line($group.' checked: '.count($seen));
    }

    public static function contentFailure(string $page, Response $response): ?string
    {
        if (!$response->ok() || trim($response->body()) === '') {
            return "$page content unavailable (HTTP ".$response->status().')';
        }

        $document = new \DOMDocument();
        $document->loadHTML($response->body(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $checks = match ($page) {
            'Studio' => [
                'What next heading' => '//h2[@id="studio-next-title" and normalize-space()]',
                'another song or credits action' => '//div[contains(concat(" ", normalize-space(@class), " "), " song-studio-actions ")]'
                    .'/section[@aria-labelledby="studio-next-title" and h2[@id="studio-next-title" and normalize-space()]]'
                    .'/following-sibling::div[contains(concat(" ", normalize-space(@class), " "), " studio-secondary-actions ")]'
                    .'/following-sibling::*[@data-another-song]//a[normalize-space(@href) and normalize-space()'
                    .' and not(ancestor-or-self::*[@hidden or @aria-hidden="true"])]',
            ],
            'Create' => [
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
