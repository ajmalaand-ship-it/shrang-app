<?php

namespace App\Console\Commands;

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

        $this->authenticated('member', $member, $pages->memberPages($member), $pages);
        $this->authenticated('admin', $admin, $pages->adminPages($member), $pages);
        $this->check('public', $pages->publicPages(), $pages);
        $this->line("Failures: {$this->failures}");

        return $this->failures ? self::FAILURE : self::SUCCESS;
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
        $this->line($group.' checked: '.count($seen));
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
