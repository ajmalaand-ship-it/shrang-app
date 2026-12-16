<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class RestorePronunciation extends Command
{
    protected $signature = 'shrang:restore-pronunciation {snapshot} {sha256} {--force}';

    protected $description = 'Restore the pre-unification dictionary and settings during maintenance with workers stopped';

    public const MIGRATION = '2026_12_16_020000_unify_pronunciation_votes';

    public function handle(): int
    {
        if (! $this->option('force') || (app()->isProduction() && ! app()->isDownForMaintenance())) {
            $this->error('Requires --force and production maintenance mode.');

            return self::FAILURE;
        }
        $raw = gzdecode(file_get_contents($this->argument('snapshot')));
        if (! $raw || ! hash_equals(hash('sha256', $raw), $this->argument('sha256'))) {
            throw new RuntimeException('Snapshot checksum failed.');
        }
        $data = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        $keys = ['pashto_pronunciation', 'dari_pronunciation'];
        $tables = [];
        foreach (['pashto', 'dari'] as $prefix) {
            foreach (['words', 'word_candidates', 'word_songs'] as $suffix) {
                $table = $prefix.'_'.$suffix;
                $tables[] = $table;
                if (! is_array($data[$table] ?? null)) {
                    throw new RuntimeException('Incomplete snapshot.');
                }
                if ($suffix === 'word_songs') {
                    foreach (array_chunk(array_unique(array_column($data[$table], 'generation_job_id')), 400) as $ids) {
                        if (DB::table('generation_jobs')->whereIn('id', $ids)->count() !== count($ids)) {
                            throw new RuntimeException('Snapshot references missing songs.');
                        }
                    }
                }
            }
        }
        $settings = collect($data['admin_settings'])->keyBy('key');
        if ($settings->count() !== 2 || array_diff($keys, $settings->keys()->all())) {
            throw new RuntimeException('Incomplete settings.');
        }
        foreach (['pashto_words', 'dari_words'] as $table) {
            if (Schema::hasIndex($table, ['base_form'], 'unique')) {
                Schema::table($table, fn ($t) => $t->dropUnique(['base_form']));
            }
        }
        DB::transaction(function () use ($tables, $data, $settings) {
            foreach ($tables as $table) {
                DB::table($table)->delete();
                foreach (array_chunk($data[$table], 70) as $batch) {
                    DB::table($table)->insert($batch);
                }
            }
            foreach ($settings as $key => $row) {
                DB::table('admin_settings')->updateOrInsert(['key' => $key], $row);
            }
            if (Schema::hasTable('migrations')) {
                DB::table('migrations')->where('migration', self::MIGRATION)->delete();
            }
        });
        foreach (['pashto_word_songs', 'dari_word_songs'] as $table) {
            if (Schema::hasColumn($table, 'vote_excluded')) {
                Schema::table($table, fn ($t) => $t->dropColumn('vote_excluded'));
            }
        }
        foreach ($keys as $key) {
            Cache::forget('admin_setting:'.$key);
        }
        $this->info('Snapshot restored. Use the matching pre-unification application before resuming traffic.');

        return self::SUCCESS;
    }
}
