<?php

namespace App\Services;

use App\Models\CreditPackage;
use App\Models\HelpArticle;
use App\Models\HelpTopic;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

final class HelpContent
{
    public const QUICK_LINKS = ['song-failed-credits', 'credit-costs', 'downloading-your-song', 'pronunciation-tips'];

    public const COMMON_ERRORS = ['provider_rejected', 'timeout', 'no_image', 'unexpected_error'];

    public function locale(): string
    {
        return str_replace('_', '-', strtolower(app()->getLocale()));
    }

    public function published(?HelpTopic $topic = null): Builder
    {
        $locale = $this->locale();
        $base = HelpArticle::query()->when($topic, fn ($q) => $q->where('help_topic_id', $topic->id));
        return $base->where('published', true)
            ->where(function (Builder $query) use ($locale): void {
                $query->where('locale', $locale);
                if ($locale !== 'en') {
                    $query->orWhere(function (Builder $fallback) use ($locale): void {
                        $fallback->where('locale', 'en')->whereNotExists(function ($translated) use ($locale): void {
                            $translated->selectRaw('1')->from('help_articles as translated')
                                ->whereColumn('translated.slug', 'help_articles.slug')
                                ->whereColumn('translated.help_topic_id', 'help_articles.help_topic_id')
                                ->where('translated.locale', $locale)->where('translated.published', true);
                        });
                    });
                }
            })->with('topic');
    }

    public function article(HelpTopic $topic, string $slug): HelpArticle
    {
        $query = HelpArticle::where('help_topic_id', $topic->id)->where('slug', $slug)->with('topic');

        return (clone $query)->publicIn($this->locale())->first() ?? $query->publicIn('en')->firstOrFail();
    }

    public function forError(string $key, ?string $output = null): ?HelpArticle
    {
        $canonical = GenerationErrorCatalog::code($key);
        $defaultSlug = match ($canonical) {
            'billing_insufficient_credits' => 'buying-credits',
            'billing_reservation_error' => 'error-message',
            default => $output === 'cover' ? 'cover-art' : null,
        };
        $locales = array_unique([$this->locale(), 'en']);
        if ($defaultSlug !== null) {
            foreach ($locales as $locale) {
                $article = HelpArticle::query()->publicIn($locale)->where('slug', $defaultSlug)->with('topic')->first();
                if ($article !== null) {
                    return $article;
                }
            }
        }
        foreach ($locales as $locale) {
            $query = HelpArticle::query()->publicIn($locale)->with('topic');
            if ($article = $query->whereJsonContains('error_keys', $canonical)
                ->orderByRaw('CASE WHEN slug = ? THEN 1 ELSE 0 END', ['error-message'])
                ->orderBy('sort_order')->orderBy('id')->first()) {
                return $article;
            }
        }

        return HelpArticle::query()->publicIn('en')->where('slug', 'error-message')->with('topic')->first();
    }

    public function articleTitle(HelpArticle $article): string
    {
        return match ($article->title) {
            'Background music (Bed Music)' => __('ui.product.help_background_title'),
            'Cover art' => __('ui.product.help_cover_title'),
            default => $article->title,
        };
    }

    public function body(HelpArticle $article): string
    {
        $key = 'pages.studio_help.'.$article->slug;

        if (! in_array($article->slug, ['downloading-your-song', 'making-a-reel', 'song-privacy', 'error-message'], true)) {
            return $article->body;
        }

        if ($article->locale !== 'en' && ! \Illuminate\Support\Facades\Lang::hasForLocale($key, $article->locale)) {
            return $article->body;
        }

        return __($key);
    }

    public function html(string $body): string
    {
        $body = strtr($body, [
            "Shrang uses Google's music AI. Google officially supports singing in a few languages." => __('ui.product.experimental_music_ai'),
            '{{experimental_music_ai}}' => __('ui.product.experimental_music_ai'),
            'Bed Music' => __('ui.product.help_background_title'),
            'cover art' => __('ui.product.help_cover_lower'),
            'Create song' => __('ui.product.create_song'),
        ]);
        if (preg_match('/\{\{[a-z0-9_]+\}\}/', $body)) {
            $pricing = app(PricingService::class)->context();
            $retention = app(FileRetention::class)->options();
            $words = app(AdminSettingsService::class)->lyricWordLimits();
            $values = [
                '{{song_30}}' => $pricing['credit_cost_song_30'], '{{song_60}}' => $pricing['credit_cost_song_60'],
                '{{song_180}}' => $pricing['credit_cost_song_180'], '{{bed_music}}' => $pricing['credit_cost_bed'],
                '{{new_cover}}' => $pricing['credit_cost_cover_new'], '{{reels_per_day}}' => $pricing['reel_daily_limit'],
                '{{signup_bonus}}' => $pricing['free_tier_bonus'], '{{keep_days}}' => $retention['keep_days'],
                '{{reminder_days}}' => $retention['reminder_days'],
                '{{words_30}}' => $words[30], '{{words_60}}' => $words[60], '{{words_180}}' => $words[180],
            ];
            if (str_contains($body, '{{packages}}')) {
                $values['{{packages}}'] = CreditPackage::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
                    ->map(fn (CreditPackage $package) => '- '.__('ui.help.credit_package', [
                        'credits' => $package->credits, 'currency' => strtoupper($package->currency),
                        'price' => number_format($package->price_cents / 100, 2),
                    ]))->implode("\n") ?: __('ui.help.no_packages');
            }
            $body = strtr($body, $values);
        }

        return Str::markdown($body, [
            'html_input' => 'strip', 'allow_unsafe_links' => false,
            'max_nesting_level' => 16, 'max_delimiters_per_line' => 1000,
        ]);
    }
}
