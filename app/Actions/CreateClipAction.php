<?php

namespace App\Actions;

use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Services\LanguageService;
use Illuminate\Support\Str;

class CreateClipAction
{
    public function __construct(private readonly LanguageService $languageService) {}

    public function execute(array $data): array
    {
        $language = $data['language'] ?? 'en';
        $direction = $this->languageService->getDirection($language)->value;
        $base = $data['job_class'] === GenerateSongJob::class
            ? $this->songSlug($data['title'] ?? '')
            : (Str::slug($data['title'] ?? 'clip') ?: 'clip');
        $slug = $base;
        $i = 2;
        while (Clip::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }
        $clip = Clip::create([
            'user_id' => $data['user_id'],
            'title' => $data['title'] ?? 'Untitled',
            'lyrics_input' => $data['lyrics'] ?? '',
            'language' => $language,
            'script_direction' => $direction,
            'slug' => $slug,
            'status' => 'processing',
            'visibility' => 'private',
            'ai_metadata' => isset($data['narration'])
                ? ['narration' => $data['narration'], 'creation_visibility' => $data['visibility'] ?? 'private',
                    'owner_public' => ($data['visibility'] ?? '') === 'public']
                : ($data['job_class'] === GenerateSongJob::class && isset($data['visibility'])
                ? ['creation_visibility' => $data['visibility'], 'owner_public' => $data['visibility'] === 'public']
                : null),
        ]);
        $job = new GenerationJob([
            'user_id' => $data['user_id'],
            'clip_id' => $clip->id,
            'job_class' => $data['job_class'],
            'ai_provider' => $data['ai_provider'] ?? 'lyria',
            'status' => 'pending',
            'credits_reserved' => $data['credits_reserved'] ?? 0,
            'progress_pct' => 0,
            'progress_stage' => 'queued',
        ]);
        if (isset($data['job_id'])) {
            $job->id = $data['job_id'];
        }
        $job->save();

        return [
            'clip' => $clip,
            'job' => $job,
        ];
    }

    private function songSlug(string $title): string
    {
        // ICU covers scripts that Str::slug can discard, including Hangul and kana.
        if (function_exists('transliterator_transliterate')) {
            $title = transliterator_transliterate('Any-Latin; Latin-ASCII', strtr($title, [
                'ښ' => 'kh', 'ږ' => 'zh', 'ں' => 'n', 'ھ' => 'h', "\u{200C}" => ' ',
            ])) ?: $title;
        }

        // Leave room for the uniqueness suffix when transliteration expands the title.
        $slug = rtrim(substr(Str::slug($title), 0, 240), '-');

        return $slug === '' ? 'clip' : $slug;
    }
}
