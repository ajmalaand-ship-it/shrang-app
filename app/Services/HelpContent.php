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

    // Replace the old published defaults while allowing subsequent Admin edits.
    private const LEGACY_ARTICLE_HASHES = [
        'pronunciation-tips' => '4d0c01b91b91004fab16aed5c8abbd70da737ee6066d8821fc2aba056ccdfb00',
        'file-retention' => '6dc05a9d5e7f0bd94aaf38641a29443d220a271e40e75bd404871518aef36183',
        'what-is-shrang' => '6a344258096a060fb4a6aae744e4c1704e11790d2134fa9ff968019b2b16b9ce',
        'buying-credits' => 'eb4a645cc395d1afa4c901d4563088ba6288178f8d29aa338ea54ae82681d502',
        'your-data-and-privacy' => '9d761f5aba524458ce0f78e7d6c5938f48fd32c6cbe34de9e93509c2c8947e84',
        'create-your-first-song' => '14d585721efc9e7c57d827aaf246f32a76e223d5a0b8139756555ab81112469b',
        'free-credits' => 'a2c4edb02eb006ab54307edc62b497fbc964c237af2f531bcf0dada42ee86d9b',
        'write-for-me' => 'dfac1329c4381aed82fbb72ae2cf54d95d148db9965212c1774aff75a49329db',
        'credit-costs' => '11b2d2a8597c5c6868e8a1a9948da7495b812930d24e4a84f9a307012ed934ec',
        'cover-art' => '384dac57dee5b2fda9a2b4e23da27eb2acc099a6e02627f355aafa1a671aa22e',
        'deleting-your-account' => '25a78d1c79f85d27317bb0230ec4f95aee5cc0fafcb603ba06fa74a973bfb8ef',
    ];

    private const BEFORE_PUBLICATION = [
        'pronunciation-tips' => 'd8f7fdad3322a4a6c069795fec83f0ba0c4d7742f019d27cd766077f94b25c4f',
        'file-retention' => '4551fd47f24299ef312839e3456162a879fb72e824be2012d0755ecd3a9e035a',
        'what-is-shrang' => '3cc87bf0f4bb869d4f16c4eb19b1d9d6e7591bc5a190cfc3350a60a801a5eab7',
    ];

    private const PREVIOUS_RETENTION_COPY = [
        'file-retention' => '1a05c85f956a753951fb4c17266b1ffceb5b1cc4470e88836a99a033566a6470',
        'buying-credits' => '27a13ba890ad087376ecb1ce043698cda1e6111a3a59b85469dfd9f96d6b3629',
        'deleting-your-account' => 'caf20e639b904cf1c4b92b0825835baa3c8ba2266e88655e8e879f70a5a9d98f',
    ];

    public const COMMON_ERRORS = ['provider_rejected', 'timeout', 'no_image', 'unexpected_error'];

    public function locale(): string
    {
        return str_replace('_', '-', strtolower(app()->getLocale()));
    }

    public function published(?HelpTopic $topic = null): Builder
    {
        $locale = $this->locale();
        $base = HelpArticle::query()->when($topic, fn ($q) => $q->where('help_topic_id', $topic->id));
        return $base->published()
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
            'known_work' => 'lyrics-not-accepted',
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
        $translation = 'help.articles.'.$article->slug.'.title';
        if ($this->usesTranslatedFallback($article) && \Illuminate\Support\Facades\Lang::hasForLocale($translation, app()->getLocale())) {
            return __($translation);
        }

        if ($article->locale === 'en' && $article->slug === 'write-for-me' && $article->title === 'Let Shrang write the lyrics (Write for me)') {
            return 'Let Shrang write the lyrics';
        }

        return match ($article->title) {
            'How to paste your poem correctly' => __('create_start.lyrics'),
            'Background music (Bed Music)' => __('ui.product.help_background_title'),
            'Cover art' => __('ui.product.help_cover_title'),
            default => $article->title,
        };
    }

    public function body(HelpArticle $article): string
    {
        $body = $this->currentLanguageCopy($this->articleBody($article));

        if ($article->slug === 'paste-your-poem') {
            $body = str_replace('Paste only the words you want sung.', 'Type or paste only the words you want sung.', $body);
            $body .= "\n\n".__('create_start.format_help');
        }

        if ($article->slug === 'style-and-voice') {
            $body .= "\n\n**".__('style_descriptions.pashto_language')."**";
            foreach (['ps_modern_emotional' => 'modern_emotional', 'ps_soft_pop' => 'ps_soft_pop'] as $name => $description) {
                $body .= "\n\n**".__('ui.music_style_labels.'.$name).'** · '.__('style_descriptions.'.$description);
            }
        }

        if ($article->slug === 'song-languages') {
            $body .= "\n\n".implode(' · ', array_column(app(LanguageService::class)->generationLanguages(), 'english'));
        }

        return $article->slug === 'lyrics-not-accepted'
            ? __('known_work.help')."\n\n".$body
            : $body;
    }

    private function articleBody(HelpArticle $article): string
    {
        $key = 'pages.studio_help.'.$article->slug;

        if ($this->usesTranslatedFallback($article)) {
            $translation = __('help.articles.'.$article->slug.'.body');
            if ($translation !== '' && $translation !== 'help.articles.'.$article->slug.'.body') {
                return $translation;
            }
        }

        if ($article->locale === 'en' && in_array(hash('sha256', trim($article->body)), [
            self::LEGACY_ARTICLE_HASHES[$article->slug] ?? null,
            self::BEFORE_PUBLICATION[$article->slug] ?? null,
            self::PREVIOUS_RETENTION_COPY[$article->slug] ?? null,
        ], true)) {
            $articles = require database_path('data/help-center.php');

            return array_column($articles['articles'], 4, 1)[$article->slug];
        }

        if (! in_array($article->slug, ['downloading-your-song', 'making-a-reel', 'song-privacy', 'error-message'], true)) {
            return $article->body;
        }

        if ($article->locale !== 'en' && ! \Illuminate\Support\Facades\Lang::hasForLocale($key, $article->locale)) {
            return $article->body;
        }

        return __($key);
    }

    public function articleLocale(HelpArticle $article): string
    {
        return $this->usesTranslatedFallback($article)
            && \Illuminate\Support\Facades\Lang::hasForLocale('help.articles.'.$article->slug.'.title', app()->getLocale())
            ? app()->getLocale() : $article->locale;
    }

    public function translatedMatches(string $query): array
    {
        if (! \Illuminate\Support\Facades\Lang::hasForLocale('help.articles', app()->getLocale())) {
            return [];
        }

        return array_keys(array_filter(__('help.articles'), function (array $article, string $slug) use ($query): bool {
            $body = $article['body'] ?: __('pages.studio_help.'.$slug);

            return mb_stripos($article['title']."
".$body, $query) !== false;
        }, ARRAY_FILTER_USE_BOTH));
    }

    private function usesTranslatedFallback(HelpArticle $article): bool
    {
        return \App\Services\LanguageService::usesTranslatedInterface() && $article->locale === 'en';
    }

    // Published English articles and raw Admin previews can still contain the former guidance.
    public function currentLanguageCopy(string $body): string
    {
        return strtr($body, [
            ' Some languages are marked Experimental — see the next article.' => '',
            ', especially in Experimental languages and in long songs.' => '.',
            ', especially in Experimental languages.' => '.',
        ]);
    }

    public function html(string $body): string
    {
        $body = $this->currentLanguageCopy($body);

        if (\App\Services\LanguageService::usesTranslatedInterface()) {
            $body = str_replace('](/privacy)', ']('.InterfaceLinks::route('privacy', absolute: false).')', $body);
        }

        $body = strtr($body, [
            "Shrang uses Google's music AI. Google officially supports singing in a few languages." => __('ui.product.experimental_music_ai'),
            '{{experimental_music_ai}}' => __('ui.product.experimental_music_ai'),
            'Bed Music' => __('ui.product.help_background_title'),
            'cover art' => __('ui.product.help_cover_lower'),
            'Create song' => __('ui.product.create_song'),
        ]);
        if (preg_match('/\{\{[a-z0-9_]+\}\}/', $body)) {
            $pricing = app(PricingService::class)->context();
            // Already published articles may still use the original token with a separate unit.
            $body = str_replace([
                '{{reel_cost}} credits', '{{reel_cost}} کریډیټ', '{{reel_cost}} کریڈٹس',
                '{{reel_cost}} کریدیت', '{{reel_cost}}',
            ], '{{reel_price}}', $body);
            $reelPrice = $pricing['credit_cost_reel'] === 0
                ? __('ui.pricing_live.free')
                : ArabicCount::label('ui.pricing_live.credits', ['credits' => $pricing['credit_cost_reel']]);
            $words = app(AdminSettingsService::class)->lyricWordLimits();
            $values = [
                '{{song_30}}' => $pricing['credit_cost_song_30'], '{{song_60}}' => $pricing['credit_cost_song_60'],
                '{{song_180}}' => $pricing['credit_cost_song_180'], '{{bed_music}}' => $pricing['credit_cost_bed'],
                '{{new_cover}}' => $pricing['credit_cost_cover_new'], '{{reel_price}}' => $reelPrice, '{{reels_per_day}}' => $pricing['reel_daily_limit'],
                '{{signup_bonus}}' => $pricing['free_tier_bonus'], '{{keep_days}}' => 90,
                '{{words_30}}' => $words[30], '{{words_60}}' => $words[60], '{{words_180}}' => $words[180],
            ];
            if (app()->isLocale('ar')) {
                $units = [
                    'song_30' => 'points', 'song_60' => 'points', 'song_180' => 'points',
                    'bed_music' => 'points', 'new_cover' => 'points',
                    'reels_per_day' => 'reels', 'signup_bonus' => 'free_points_object',
                    'keep_days' => 'days',
                    'words_30' => 'words', 'words_60' => 'words', 'words_180' => 'words',
                ];
                foreach ($units as $token => $unit) {
                    $key = '{{'.$token.'}}';
                    $values[$key] = ArabicCount::phrase($unit, (int) $values[$key]);
                }
            }
            if (LanguageService::interfaceProfile()['localized_counts'] ?? false) {
                foreach ($values as $token => $value) {
                    if (is_numeric($value)) {
                        $values[$token] = InterfaceFormat::number((int) $value);
                    }
                }
            }
            if (str_contains($body, '{{packages}}')) {
                $values['{{packages}}'] = CreditPackage::activePacks()
                    ->map(fn (CreditPackage $package) => '- '.(\Illuminate\Support\Facades\Lang::hasForLocale('help.package_price', app()->getLocale())
                        ? \App\Services\ArabicCount::label('help.package_price', [
                            'credits' => InterfaceFormat::number($package->credits),
                            'price' => InterfaceFormat::price($package->price_cents, $package->currency),
                        ])
                        : __('ui.help.credit_package', [
                            'credits' => $package->credits, 'currency' => strtoupper($package->currency),
                            'price' => number_format($package->price_cents / 100, 2),
                        ])))->implode("\n") ?: __('ui.help.no_packages');
            }
            $body = InterfaceFormat::agreeWithCounts(strtr($body, $values));
        }

        return Str::markdown($body, [
            'html_input' => 'strip', 'allow_unsafe_links' => false,
            'max_nesting_level' => 16, 'max_delimiters_per_line' => 1000,
        ]);
    }
}
