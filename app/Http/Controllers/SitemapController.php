<?php

namespace App\Http\Controllers;

use App\Models\HelpArticle;
use App\Models\HelpTopic;
use App\Services\PublicSongIndex;
use App\Services\InterfaceLinks;
use App\Services\LanguageService;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function index(): Response
    {
        $clips = app(PublicSongIndex::class)->sitemap();

        $pages = [
            ['route' => 'home', 'frequency' => 'weekly', 'priority' => '1.0'],
            ['route' => 'discover', 'frequency' => 'daily', 'priority' => '0.8'],
        ];
        foreach (['pricing', 'about', 'support', 'terms', 'privacy', 'help.index'] as $route) {
            $pages[] = ['route' => $route];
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
            $entries[] = ['address' => InterfaceLinks::route('styles.index', locale: $locale)];
            foreach (\App\Services\StyleGuide::catalog($locale) as $slug => $option) {
                $entries[] = ['address' => InterfaceLinks::route('styles.show', $slug, locale: $locale)];
            }
            foreach ($pages as $page) {
                $entries[] = $page + ['address' => InterfaceLinks::route($page['route'], $page['parameters'] ?? [], locale: $locale)];
            }
        }

        foreach ($clips as $clip) {
            $entries[] = [
                'address' => InterfaceLinks::playerCanonical($clip),
                'modified' => $clip->updated_at->toAtomString(), 'frequency' => 'monthly', 'priority' => '0.6',
            ];
        }

        $content = view('sitemap', compact('entries'))->render();

        return response($content, 200)
            ->header('Content-Type', 'application/xml');
    }
}
