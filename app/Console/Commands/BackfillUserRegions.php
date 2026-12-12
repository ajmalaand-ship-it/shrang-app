<?php

namespace App\Console\Commands;

use App\Models\PaymentOrder;
use App\Services\GeoLiteCountry;
use App\Services\LanguageService;
use App\Services\SignupBonusService;
use App\Services\UserRegions;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class BackfillUserRegions extends Command
{
    protected $signature = 'users:backfill-regions {--apply : Fill unknown values}';
    protected $description = 'Fill missing user countries and languages from existing account evidence';

    public function handle(UserRegions $regions, LanguageService $languages, GeoLiteCountry $geo, SignupBonusService $bonus): int
    {
        $counts = array_fill_keys(['signup_country', 'last_country', 'interface_language', 'main_song_language', 'browser_language'], 0);
        $total = 0;
        DB::table('users')->select(['id', 'signup_bonus_ip_hash', 'preferred_language', ...array_keys($counts)])
            ->chunkById(250, function ($users) use ($regions, $languages, $geo, $bonus, &$counts, &$total) {
                $ids = $users->pluck('id')->all();
                $main = $regions->mainLanguages($ids);
                $hashes = $users->pluck('signup_bonus_ip_hash', 'id');
                $signup = $latest = $times = $countries = [];
                $observe = static function ($id, $time, $code) use (&$latest, &$times) {
                    if (is_string($code) && preg_match('/^[A-Z]{2}$/D', $code) && $time > ($times[$id] ?? 0)) {
                        $times[$id] = $time;
                        $latest[$id] = $code;
                    }
                };

                $key = PaymentOrder::CHECKOUT_CONTEXT_KEY;
                foreach (DB::table('payment_orders')->whereIn('user_id', $ids)
                    ->select(['user_id', 'created_at', "stripe_response->{$key}->country as country"])->get() as $row) {
                    $observe($row->user_id, strtotime($row->created_at), $row->country);
                }

                // Only use the actor's own records. Never infer signup location from a later purchase.
                foreach (['sessions' => 'user_id', 'clip_likes' => 'user_id', 'audit_logs' => 'actor_id'] as $table => $actor) {
                    $date = $table === 'sessions' ? 'last_activity' : 'created_at';
                    $records = DB::table($table)->whereIn($actor, $ids)->whereNotNull('ip_address')
                        ->select([$actor, 'ip_address', $date])->cursor();
                    foreach ($records as $record) {
                        $id = $record->$actor;
                        $ip = $record->ip_address;
                        $hash = $bonus->ipHash($ip);
                        if (! $hash) {
                            continue;
                        }
                        if (! array_key_exists($hash, $countries)) {
                            $countries[$hash] = $geo->lookup($ip);
                        }
                        $code = $countries[$hash];
                        if ($code && $hashes[$id] && hash_equals($hashes[$id], $hash)) {
                            $signup[$id] = $code;
                        }
                        $observe($id, $table === 'sessions' ? $record->$date : strtotime($record->$date), $code);
                    }
                }

                foreach ($users as $user) {
                    $total++;
                    $values = [
                        'signup_country' => $signup[$user->id] ?? null,
                        'last_country' => $latest[$user->id] ?? $user->signup_country,
                        'interface_language' => $user->preferred_language ? $languages->resolveInterface($user->preferred_language) : null,
                        'main_song_language' => $main[$user->id] ?? null,
                    ];
                    foreach (array_filter($values) as $field => $value) {
                        if ($user->$field === null && $this->option('apply')) {
                            DB::table('users')->where('id', $user->id)->whereNull($field)->update([$field => $value]);
                        }
                    }
                    foreach ($counts as $field => $count) {
                        if ($user->$field ?? $values[$field] ?? null) {
                            $counts[$field]++;
                        }
                    }
                }
            });
        $this->info($this->option('apply') ? 'Backfill complete' : 'Preview only');
        foreach ($counts as $field => $count) {
            $this->line("$field $count known, ".($total - $count).' unknown');
        }

        return self::SUCCESS;
    }
}
