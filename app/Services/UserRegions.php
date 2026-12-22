<?php

namespace App\Services;

use App\Jobs\GenerateSongJob;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\AcceptHeader;

final class UserRegions
{
    public function __construct(private GeoLiteCountry $geo) {}

    public function signup(Request $request, User $user): array
    {
        if (! Schema::hasColumn('users', 'signup_country')) {
            return [];
        }

        $country = $this->geo->forRequest($request);

        $restricted = (new CheckoutLocation($this->geo))->restrictedRegion($request);

        return [
            ...(Schema::hasColumn('users', 'sync_song_interface') ? ['sync_song_interface' => true] : []),
            'signup_restricted_region' => $restricted,
            'last_restricted_region' => $restricted,
            'signup_country' => $country,
            'last_country' => $country,
            'country_checked_on' => now('UTC')->toDateString(),
            'interface_language' => $user->preferredLocale(),
            ...(Schema::hasColumn('users', 'signup_interface_language') ? ['signup_interface_language' => $user->preferredLocale()] : []),
            'browser_language' => $this->browserLanguage($request),
        ];
    }

    private function browserLanguage(Request $request): ?string
    {
        // Keep one preferred language tag, never the full header or quality list.
        $header = substr((string) $request->header('Accept-Language'), 0, 1024);
        foreach (AcceptHeader::fromString($header)->all() as $item) {
            $tag = $item->getValue();
            if ($item->getQuality() > 0 && preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/iD', $tag) && strlen($tag) <= 35) {
                return str_replace('_', '-', \Locale::canonicalize($tag));
            }
        }

        return null;
    }

    public function visit(Request $request, User $user, string $locale): void
    {
        if (! array_key_exists('country_checked_on', $user->getAttributes())) {
            return;
        }

        if ($user->interface_language !== $locale) {
            DB::table('users')->where('id', $user->id)->update(['interface_language' => $locale]);
            $user->interface_language = $locale;
            $user->syncOriginalAttribute('interface_language');
        }

        $today = now('UTC')->toDateString();
        if ($user->country_checked_on === $today) {
            return;
        }
        $values = ['country_checked_on' => $today];
        if ($country = $this->geo->forRequest($request)) {
            $values['last_country'] = $country;
            $values['last_restricted_region'] = (new CheckoutLocation($this->geo))->restrictedRegion($request);
        }
        // A second concurrent page load must not overwrite today's result.
        if (DB::table('users')->where('id', $user->id)
            ->where(fn ($q) => $q->whereNull('country_checked_on')->orWhere('country_checked_on', '<', $today))
            ->update($values)) {
            $user->forceFill($values)->syncOriginalAttributes(array_keys($values));
        }
    }

    public function mainLanguages(array $users): array
    {
        // Regenerating audio for the same song does not create another song.
        $rows = DB::table('clips as c')->join('generation_jobs as j', 'j.clip_id', '=', 'c.id')
            ->whereColumn('j.user_id', 'c.user_id')->whereIn('c.user_id', $users)
            ->where('j.job_class', GenerateSongJob::class)->where('j.status', 'done')
            ->whereIn('c.language', LanguageService::SUPPORTED)
            ->select('c.user_id')->selectRaw("CASE WHEN c.language = 'fa' THEN 'fa_af' ELSE c.language END AS song_language")
            ->groupBy('c.user_id', 'song_language')
            ->orderByRaw('COUNT(DISTINCT c.id) DESC, MAX(c.created_at) DESC')->orderBy('song_language')->get();

        $main = [];
        foreach ($rows as $row) {
            $main[$row->user_id] ??= $row->song_language;
        }

        return $main;
    }

    public function refreshMainLanguage(string $id): void
    {
        if (Schema::hasColumn('users', 'main_song_language') && ($language = $this->mainLanguages([$id])[$id] ?? null)) {
            DB::table('users')->where('id', $id)->update(['main_song_language' => $language]);
        }
    }
}
