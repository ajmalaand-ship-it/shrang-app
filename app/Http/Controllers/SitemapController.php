<?php

namespace App\Http\Controllers;

use App\Models\Clip;
use App\Models\HelpArticle;
use App\Models\HelpTopic;
use App\Services\HomepageContent;
use App\Services\InterfaceLinks;
use App\Services\LanguageService;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function index(): Response
    {
        $clips = Clip::query()->publiclyAvailable()->withFeaturePermission()
            ->whereDoesntHave('feature', fn ($feature) => $feature->where('is_blocked', true))
            ->where(function ($placements): void {
                $placements->whereHas('feature');
                app(HomepageContent::class)->addSitemapPlacements($placements);
            })
            ->whereNotNull('slug')
            ->orderByDesc('updated_at')
            ->get(['slug', 'updated_at']);

        $pages = [
            ['route' => 'home', 'frequency' => 'weekly', 'priority' => '1.0'],
            ['route' => 'discover', 'frequency' => 'daily', 'priority' => '0.8'],
        ];
        foreach (['pricing', 'about', 'support', 'terms', 'privacy', 'help.index', 'login', 'register'] as $route) {
            $pages[] = ['route' => $route];
        }
        foreach ($clips as $clip) {
            $pages[] = [
                'route' => 'player.show', 'parameters' => $clip->slug,
                'modified' => $clip->updated_at->toAtomString(), 'frequency' => 'monthly', 'priority' => '0.6',
            ];
        }
        foreach (HelpTopic::orderBy('sort_order')->pluck('slug') as $topic) {
            $pages[] = ['route' => 'help.topic', 'parameters' => $topic];
        }

        // Every locale can serve published English articles through the Help controller's fallback.
        foreach (HelpArticle::query()->publicIn('en')->with('topic')->orderBy('sort_order')->get() as $article) {
            $pages[] = ['route' => 'help.article', 'parameters' => [$article->topic, $article->slug]];
        }

        $entries = [];
        foreach (array_keys(app(LanguageService::class)->interfaceLocales()) as $locale) {
            foreach ($pages as $page) {
                $entries[] = $page + ['address' => InterfaceLinks::route($page['route'], $page['parameters'] ?? [], locale: $locale)];
            }
        }

        $content = view('sitemap', compact('entries'))->render();

        return response($content, 200)
            ->header('Content-Type', 'application/xml');
    }
}
