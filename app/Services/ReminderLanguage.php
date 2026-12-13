<?php

namespace App\Services;

use App\Jobs\GenerateSongJob;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ReminderLanguage
{
    public static function forUser(User $user): string
    {
        // English is also a valid interface choice. Never infer language from a name.
        if ($locale = self::supported($user->interface_language)) {
            return $locale;
        }

        $lastSong = DB::table('generation_jobs as j')
            ->join('clips as c', 'j.clip_id', '=', 'c.id')
            ->whereColumn('c.user_id', 'j.user_id')
            ->where('j.user_id', $user->id)
            ->where('j.job_class', GenerateSongJob::class)
            ->where('j.status', 'done')
            ->orderByRaw('COALESCE(j.completed_at, j.created_at) DESC')
            ->orderByDesc('j.id')
            ->value('c.language');
        if ($locale = self::supported($lastSong)) {
            return $locale;
        }

        $guess = json_decode($user->reminder_location_guess ?? '', true);
        $country = $user->last_country ?: $user->signup_country ?: ($guess['country'] ?? null);

        return match ($country) {
            'AF' => 'ps',
            'PK' => 'ur',
            'IR' => 'fa-ir',
            'IN' => 'hi',
            'SA', 'AE', 'QA', 'BH', 'OM', 'KW', 'EG', 'IQ', 'JO', 'LB', 'SY', 'YE', 'PS', 'LY', 'SD', 'MA', 'TN', 'DZ', 'MR' => 'ar',
            'ES', 'MX', 'CO', 'AR', 'PE', 'VE', 'CL', 'EC', 'GT', 'CU', 'BO', 'DO', 'HN', 'PY', 'SV', 'NI', 'CR', 'PA', 'UY', 'PR' => 'es',
            'PT', 'BR', 'AO', 'MZ', 'CV', 'GW', 'ST' => 'pt',
            'FR', 'MC', 'SN', 'CI', 'CD', 'CG', 'GA', 'BF', 'ML', 'NE', 'TG', 'BJ', 'GN' => 'fr',
            'DE', 'AT', 'LI' => 'de',
            'JP' => 'ja',
            'KR', 'KP' => 'ko',
            default => 'en',
        };
    }

    private static function supported(?string $code): ?string
    {
        $locale = strtolower(str_replace('_', '-', trim($code ?? '')));
        if ($locale === 'fa-af') {
            $locale = 'fa';
        }

        return isset(config('interface.locales')[$locale]) ? $locale : null;
    }
}
