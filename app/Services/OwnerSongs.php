<?php

namespace App\Services;

use App\Models\User;
use App\Services\Pashto\Harakat;
use App\Services\Pashto\SingingPipeline;
use Illuminate\Validation\ValidationException;

final class OwnerSongs
{
    public const CREATE = 'song_pronunciation_preview';
    public const FIX = 'song_line_preview';
    public const LIMIT = 300;

    public static function enabled(?User $user, string $key = self::CREATE): bool
    {
        if (!$user?->is_active) return false;
        $controls = app(SongControls::class);
        if ($key === self::FIX) return $controls->permits('fix', $user->isAdmin());
        return StudioAccess::open() || ($user->isAdmin()
            ? ($controls->feature('five') || $controls->feature('button'))
            : $controls->permits('four', false) || $controls->permits('five', false));
    }

    // A five-minute song takes a prefix of complete stanzas, never a partial last stanza.
    public static function whole(string $text): string
    {
        $count = 0;
        $offset = strlen($text);
        foreach (preg_split('/\R\h*\R(?:\h*\R)*/u', $text, -1, PREG_SPLIT_OFFSET_CAPTURE) as [$stanza,$start]) {
            $count += preg_match_all('/\S+/u', $stanza);
            if ($count > self::LIMIT) {
                $offset = $start;
                break;
            }
        }
        return $offset === strlen($text) ? $text : rtrim(substr($text, 0, $offset));
    }

    public static function readings(string $text, string $language, bool $on, string $userId, int $seconds, bool $four = true, bool $admin = false, bool $completeReading = false): string
    {
        $mix = app(SongControls::class)->profile($language, $four);
        if (!$on || ($mix !== null && !array_filter($mix)) || !in_array($language, ['ps','fa_af','fa_ir'], true)) {
            return $text;
        }
        $context = ['user_id' => $userId, 'lab' => true, 'song_preview' => true];
        if ($language === 'ps' && $four && $admin) $context['pashto_admin'] = true;
        if ($completeReading && $four && $admin && $language === 'ps') $context['open_music'] = true;
        if ($language === 'fa_ir') {
            $marking = app(Harakat::class)->tehran($text, $context);
            $words = $marking['text'];
        } else {
            $result = app(SingingPipeline::class)->prepare($text, min($seconds, 180), '', null, $context,
                language: $language, four: $four, styleKey: $completeReading ? Pashto\OpenMusic::QAWWALI : null, socialGuide: app(AdminSettingsService::class)->lyricWordLimits()[min($seconds,180)] ?? 0);
            $words = $result['sung_lines'];
            $marking = $result['marking'];
        }
        foreach ($marking['chunks'] ?? [] as $chunk) {
            if (!$chunk['provider'] && $chunk['attempts']) {
                throw ValidationException::withMessages(['lyrics' => __('song_edit.failed')]);
            }
        }
        return $words;
    }
}
