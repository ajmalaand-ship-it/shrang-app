<?php

namespace App\Support;

use App\Models\AdminNote;
use App\Models\Clip;
use App\Models\CreditGift;
use App\Models\CreditPackage;
use App\Models\GenerationJob;
use App\Models\HelpArticle;
use App\Models\HelpTopic;
use App\Models\MusicLabSong;
use App\Models\PaymentOrder;
use App\Models\SupportMessage;
use App\Models\User;
use App\Services\DiscoverService;
use App\Services\GenerationErrorCatalog;
use App\Services\InterfaceLinks;
use Illuminate\Support\Facades\Route;

final class LivePages
{
    public function quickPublicPages(): iterable
    {
        foreach (array_keys(config('interface.locales')) as $locale) {
            foreach (['home', 'pricing', 'login'] as $name) {
                yield InterfaceLinks::route($name, [], false, $locale);
            }
        }
    }

    public function quickMemberPages(?string $studio): iterable
    {
        yield '/dashboard';
        yield '/create';
        if ($studio) {
            yield $studio;
        }
    }

    public function quickAdminPages(): array
    {
        return ['/admin', '/admin/jobs', '/admin/payments', '/admin/pronunciation/pashto',
            '/admin/pronunciation/dari', '/admin/email'];
    }

    public function publicPages(): iterable
    {
        yield '/faq';
        yield '/sitemap.xml';
        $topics = HelpTopic::all();
        $articles = HelpArticle::published()->with('topic')->get();
        $players = Clip::publiclyAvailable()->whereNotNull('slug')->get()
            ->filter(fn ($clip) => app(DiscoverService::class)->isInShowcase($clip))->pluck('slug');

        foreach (array_keys(config('interface.locales')) as $locale) {
            $url = fn ($name, $args = []) => InterfaceLinks::route($name, $args, false, $locale);
            foreach (['home', 'about', 'pricing', 'help.index', 'terms', 'privacy', 'support', 'discover',
                'login', 'register', 'password.request'] as $name) {
                yield $url($name);
            }
            // This GET only renders the form. Never read or submit a real reset link.
            yield $url('password.reset', 'live-check-placeholder');
            foreach ($topics as $topic) {
                yield $url('help.topic', $topic);
            }
            foreach ($articles as $article) {
                if (in_array($article->locale, ['en', $locale], true)) {
                    yield $url('help.article', [$article->topic, $article->slug]);
                }
            }
            foreach (array_keys(GenerationErrorCatalog::MESSAGES) as $key) {
                yield $url('help.error', $key);
            }
            foreach ($players as $slug) {
                yield $url('player.show', $slug);
            }
        }
    }

    public function memberPages(User $member): iterable
    {
        foreach (['/dashboard', '/dashboard?filter=all', '/dashboard?filter=failed', '/create', '/account',
            '/credits', '/create/pricing', '/email/verify', '/fa-ir/dashboard', '/fa-ir/create', '/fa-ir/account'] as $path) {
            yield $path;
        }
        foreach (Clip::where('user_id', $member->id)->get() as $clip) {
            yield route('studio.show', $clip, false);
            yield route('interface.fa-ir.studio.show', $clip, false);
        }
        $jobs = GenerationJob::where('user_id', $member->id)->whereHas('clip');
        if ($job = (clone $jobs)->latest()->first()) {
            yield route('progress.show', $job, false);
        }
        if ($failed = $jobs->where('status', 'failed')->whereNotNull('retry_request')->latest()->first()) {
            yield route('progress.edit', $failed, false);
        }
        if (CreditGift::available()) {
            foreach (CreditPackage::where('is_active', true)->get() as $package) {
                yield '/credits/gift/pack/'.$package->id;
            }
            foreach (CreditGift::where('buyer_id', $member->id)->pluck('id') as $id) {
                yield '/credits/gift/'.$id;
            }
        }
    }

    public function adminPages(User $member): iterable
    {
        // Parameter-free Admin GET pages, including the old navigation redirects.
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->getName() ?? '', 'admin.') && in_array('GET', $route->methods(), true)
                && !$route->parameterNames()) {
                yield '/'.$route->uri();
            }
        }
        yield route('admin.users.show', $member, false);
        foreach (['paid', 'pending', 'not_completed'] as $status) {
            yield '/admin/payments?status='.$status;
        }
        foreach (PaymentOrder::orderByRaw('user_id IS NULL DESC')->latest()->get()->unique('status') as $order) {
            yield route('admin.payments.show', $order, false);
        }
        foreach ([
            'admin.notes.edit' => AdminNote::query(),
            'admin.help.articles.edit' => HelpArticle::current(),
            'admin.support.messages.show' => SupportMessage::query(),
            'admin.music-lab.show' => MusicLabSong::library(),
        ] as $name => $query) {
            if ($record = $query->first()) {
                yield route($name, $record, false);
            }
        }
    }

    /** Only same-page navigation, never follow arbitrary links from rendered content. */
    public function sections(string $path, string $html): iterable
    {
        if ($html === '') {
            return;
        }
        $document = new \DOMDocument;
        @$document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        foreach ($xpath->query('//*[@data-panel or @data-pashto-panel]') as $panel) {
            $id = $panel->getAttribute('id');
            if (preg_match('/^[a-z0-9_-]+$/iD', $id)) {
                yield $path.'#'.$id;
            }
        }
        foreach ($xpath->query('//a[@href]') as $link) {
            $href = $link->getAttribute('href');
            if (parse_url($href, PHP_URL_PATH) !== $path) {
                continue;
            }
            parse_str((string) parse_url($href, PHP_URL_QUERY), $query);
            if (in_array($query['source'] ?? null, ['waiting', 'suggest'], true)) {
                yield $path.'?source='.$query['source'];
            }
            if (($query['not_answered'] ?? null) === '1') {
                yield $path.'?not_answered=1';
            }
            if (is_string($query['section'] ?? null) && preg_match('/^[a-z0-9_-]+$/iD', $query['section'])) {
                yield $path.'?section='.$query['section'];
            }
        }
    }
}
