<?php

namespace App\Http\Controllers;

use App\Models\Clip;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function index(): Response
    {
        $clips = Clip::query()->publiclyAvailable()->withFeaturePermission()
            ->whereDoesntHave('feature', fn ($feature) => $feature->where('is_blocked', true))
            ->where(function ($placements): void {
                $placements->whereHas('feature');
                app(\App\Services\HomepageContent::class)->addSitemapPlacements($placements);
            })
            ->whereNotNull('slug')
            ->orderByDesc('updated_at')
            ->get(['slug', 'updated_at']);

        $localized = [];
        foreach (array_diff(array_keys(app(\App\Services\LanguageService::class)->interfaceLocales()), ['en']) as $locale) {
            foreach (['home', 'discover', 'pricing', 'help.index', 'about', 'support', 'terms', 'privacy', 'login', 'register'] as $page) {
                $localized[] = \App\Services\InterfaceLinks::route($page, locale: $locale);
            }
            foreach ($clips as $clip) {
                $localized[] = \App\Services\InterfaceLinks::route('player.show', $clip->slug, locale: $locale);
            }
            $articles = \App\Models\HelpArticle::query()->where('published', true)->whereIn('locale', ['en', $locale])->with('topic')->get()
                ->unique(fn ($article) => $article->help_topic_id.'-'.$article->slug);
            foreach ($articles->pluck('topic.slug')->unique() as $topic) {
                $localized[] = \App\Services\InterfaceLinks::route('help.topic', $topic, locale: $locale);
            }
            foreach ($articles as $article) {
                $localized[] = \App\Services\InterfaceLinks::route('help.article', [$article->topic, $article->slug], locale: $locale);
            }
        }

        $content = view('sitemap', compact('clips', 'localized'))->render();

        return response($content, 200)
            ->header('Content-Type', 'application/xml');
    }
}
