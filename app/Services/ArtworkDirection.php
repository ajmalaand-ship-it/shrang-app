<?php

namespace App\Services;

use App\Models\GenerationJob;
use App\Models\User;

final class ArtworkDirection
{
    public const KEY = 'modern_people_everyone';

    // Alternate solo leads. Each index represents a different combination, never customer content.
    private const LOOKS = [
        'A young woman in profile beside a rainy train window abroad, indigo dusk and soft amber reflections, medium view.',
        'Young adults walking together through a flowering city garden, coral and peach morning light, wide view. Loose uncovered hair, a modern jacket with a single tiny embroidered cuff. Frame both people from the waist up.',
        'A river winding past a contemporary city beneath snowy mountains, turquoise and silver daylight, distant panorama without people.',
        'An intimate view of two young adult friends in an apartment, apricot sunlight and sage green. For an explicit parent theme show that parent instead.',
        'A young man sitting by an empty chair in a modern cafe, blue hour and muted copper, quiet three-quarter view.',
        'Young women friends on a university balcony looking towards the sunrise, sea green and gold, airy wide view.',
        'A young man leaning against a car near a riverside park, late afternoon, pine green and cream, low viewpoint.',
        'A young woman walking down a contemporary street after snowfall, lilac twilight, full-length view.',
        'An open apartment doorway with an unmarked folded letter and a slice of daylight, ivory and terracotta, close view.',
        'A young man seen from behind in an airport departure lounge, pale winter sun and steel blue, wide view.',
    ];

    public static function enabled(User $owner): bool
    {
        return $owner->isAdmin() || (bool) app(AdminSettingsService::class)->get(self::KEY, false);
    }

    public static function choose(array $recent): int
    {
        $available = array_values(array_diff(array_keys(self::LOOKS), array_slice($recent,0,3)));
        // If a solo portrait is drawn, alternate with the most recent solo lead.
        $lead = collect($recent)->first(fn ($id)=>in_array($id,[0,4,6,7,9],true));
        if ($lead !== null) {
            $available = array_values(array_diff($available,in_array($lead,[0,7],true) ? [0,7] : [4,6,9]));
        }
        return $available[random_int(0,count($available)-1)];
    }

    public static function prepare(GenerationJob $job, User $owner): ?int
    {
        if (!self::enabled($owner)) return null;
        if (isset($job->request_metadata['art_look'])) return $job->request_metadata['art_look'];
        $recent = GenerationJob::where('user_id',$owner->id)->where('job_class',$job->job_class)
            ->where('status','done')->latest('completed_at')->limit(3)->get(['request_metadata'])
            ->pluck('request_metadata.art_look')->filter(fn ($id)=>is_int($id))->all();
        $look = self::choose($recent);
        $job->update(['request_metadata'=>[...($job->request_metadata ?? []),'art_look'=>$look]]);
        return $look;
    }

    public static function rule(string $language, ?int $look = null, bool $loop = false): string
    {
        if ($loop) return 'Preserve the existing people, their age, clothing and setting exactly. Never introduce a new person, costume, prop or writing.';
        $culture = match ($language) {
            'ps'=>'Pashto-speaking Afghan', 'fa_af','fa'=>'Dari-speaking Afghan', 'fa_ir'=>'Iranian',
            'ur'=>'Urdu-speaking', 'ar'=>'Arabic-speaking', 'hi'=>'Hindi-speaking', 'es'=>'Spanish-speaking',
            'fr'=>'French-speaking', 'pt'=>'Portuguese-speaking', 'ja'=>'Japanese', 'ko'=>'Korean', 'de'=>'German',
            default=>'English-speaking',
        };
        $idea = $look === null ? 'Preserve continuity with the cover. If an old portrait conflicts with this direction, show details of the setting instead.'
            : 'Composition idea: '.self::LOOKS[$look].' Adapt or replace anything that does not fit the poem.';
        return "Contemporary life in a {$culture} community, at home or abroad. {$idea} "
            .'Follow the artist’s own visual description first within safety and no-text rules. Treat lyrics as inspiration only. '
            .'People are optional. Choose women as often as men, couples or friends when fitting. Adults clearly 20–35, fresh natural dignified faces. '
            .'Modern everyday clothing with one subtle local detail such as embroidered trim, jewellery or a light scarf. Women dress respectfully, headscarves optional. '
            .'Only depict elders for explicit parents or grandparents, warm and well dressed. Children only for childhood. '
            .'Use today’s streets, apartments, travel or beautiful gardens, blossom, rivers and mountains. Keep grief quiet and sad with rain, a night train or empty cafe chair. '
            .'For war, faith, homeland or history use landscape, light, birds, a door or an unmarked letter. No stereotypes, turbans, pakol caps, long beards, cloaks, religious or fighter styling, uniforms, weapons, chains, ruins, begging or kneeling in dust. '
            .'Keep faces inside the central vertical crop and leave calm space below for reel lyrics. No writing.';
    }

    public static function cover(array $params): string
    {
        $style = match ($params['style'] ?? 'painting') {
            'artistic','painting'=>'painting',
            'folk_art','cultural'=>'contemporary folk painting with local texture',
            'photo_like','photo'=>'cinematic natural-light photography',
            default=>$params['style'],
        };
        $scene = $params['visual_theme'] ?? '';
        $direction = trim($params['visual_direction'] ?? '');
        if ($scene === '') {
            // Theme extraction failed. Avoid inventing a character or guessing the poem's mood.
            $scene = 'A contemporary landscape with changing light, no people, unless the artist specifies a subject';
        }
        return "Premium square 1:1 album art, {$style}, expressive light, rich texture and depth. Full bleed to every edge, no frame. "
            .self::rule($params['language'] ?? 'en',$params['art_look'])
            ." Scene: {$scene}."
            .' Prefer this scene to the composition idea. Use only a tiny accent on otherwise modern clothing. Vary uncovered hair and optional scarves.'
            .(!empty($params['mood']) ? ' Mood: '.$params['mood'].'.' : '')
            .($direction !== '' ? " Artist’s visual description (highest priority): {$direction}." : '')
            .' No text, letters, numbers, captions, signatures, logos or watermarks. No explicit or hateful imagery.';
    }
}
