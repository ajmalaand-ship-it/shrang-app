<?php

namespace Tests\Feature;

use App\Services\Pashto\SingingPipeline;
use App\Services\Pashto\WordDictionary;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PronunciationVotesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Schema::create('generation_jobs', function ($t) {
            $t->uuid('id')->primary();
            $t->json('request_metadata')->nullable();
        });
        foreach (['2026_05_24_133852', '2026_12_04_100000', '2026_12_05_120000', '2026_12_06_230000', '2026_12_11_220000', '2026_12_16_010000'] as $date) {
            (require glob(database_path("migrations/$date*.php"))[0])->up();
        }
    }

    private function migrateVotes(): object
    {
        $migration = require database_path('migrations/2026_12_16_020000_unify_pronunciation_votes.php');
        $migration->up();

        return $migration;
    }

    public function test_split_evidence_exclude_ambiguity_and_restore_every_table(): void
    {
        foreach (['pashto', 'dari'] as $prefix) {
            DB::table('admin_settings')->insert(['key' => $prefix.'_pronunciation', 'label' => 'test', 'value' => '{}']);
        }
        foreach (['admin', 'learned'] as $i => $source) {
            DB::table('pashto_words')->insert(['word' => 'ده', 'base_form' => 'ده', 'marked' => $i ? 'دَه' : 'دَهْ', 'source' => $source, 'legacy_slot' => $i]);
            DB::table('dari_words')->insert(['word' => 'که', 'base_form' => 'که', 'marked' => 'کَه', 'source' => $source, 'legacy_slot' => $i]);
        }
        foreach (['به', 'بۀ', 'به بۀ', null] as $i => $original) {
            DB::table('generation_jobs')->insert(['id' => $i, 'request_metadata' => json_encode(['pashto_singing' => compact('original')])]);
            DB::table('pashto_word_songs')->insert(['generation_job_id' => $i, 'word' => 'به', 'marked' => 'بۀ', 'used' => false, 'poem_fingerprint' => hash('sha256', (string) $i)]);
        }
        DB::table('pashto_word_candidates')->insert(['word' => 'به', 'marked' => 'بۀ', 'song_count' => 4]);
        $snapshot = function () {
            $data = [];
            foreach (['pashto_words', 'dari_words', 'pashto_word_candidates', 'dari_word_candidates', 'pashto_word_songs', 'dari_word_songs', 'admin_settings'] as $t) {
                $data[$t] = DB::table($t)->get();
            }

            return json_encode($data);
        };
        $before = $snapshot();
        $m = $this->migrateVotes();
        self::assertSame(1, $m->counts['ps']['conflicts']);
        self::assertSame(1, $m->counts['fa_af']['copies']);
        self::assertSame(1, $m->counts['ps']['excluded']);
        self::assertSame(1, $m->counts['ps']['fallback']);
        self::assertCount(0, (new WordDictionary)->duplicateGroups());
        $this->assertDatabaseHas('pashto_word_candidates', ['word' => 'بۀ', 'song_count' => 2]);
        $this->assertDatabaseHas('pashto_word_candidates', ['word' => 'به', 'song_count' => 1]);
        $this->assertDatabaseHas('pashto_word_songs', ['vote_excluded' => true, 'poem_fingerprint' => hash('sha256', '2')]);
        (new WordDictionary)->recountWord('به');
        $this->assertDatabaseHas('pashto_word_candidates', ['word' => 'به', 'song_count' => 1]);
        DB::table('admin_settings')->update(['value' => 'changed']);
        $file = tempnam(sys_get_temp_dir(), 'vote');
        try {
            file_put_contents($file, gzencode($before));
            self::assertSame(0, Artisan::call('shrang:restore-pronunciation', ['snapshot' => $file, 'sha256' => hash('sha256', $before), '--force' => true]));
            self::assertSame($before, $snapshot());
        } finally {
            unlink($file);
        }
    }

    public function test_votes_update_one_entry_and_stop_at_admin_or_blocked(): void
    {
        $this->migrateVotes();
        foreach (['ps', 'fa_af'] as $language) {
            $d = new WordDictionary($language);
            foreach (['غَر', 'غَر', 'غَر', 'غُر', 'غُر', 'غُر', 'غُر'] as $i => $reading) {
                $id = $language.$i;
                DB::table('generation_jobs')->insert(['id' => $id]);
                $d->recordAI($id, "غر ټ $i", [['input' => 'غر', 'output' => $reading]]);
                if ($i === 2) {
                    self::assertSame('غَر', $d->lookup('غ‌ر')['غر']['marked']);
                }
            }
            self::assertSame('غُر', $d->lookup('غر')['غر']['marked']);
            $d->save('غر', 'غِر', 'غَر');
            foreach (['admin', 'blocked'] as $status) {
                $id = $language.$status;
                DB::table('generation_jobs')->insert(['id' => $id]);
                if ($status === 'blocked') {
                    $d->removeGuidance('غ‌ر');
                }
                self::assertSame(0, $d->recordAI($id, "غر ټ $id", [['input' => 'غر', 'output' => 'غَر']]));
                $this->assertDatabaseCount($d->table(), 1);
                $this->assertDatabaseHas($d->table(), ['source' => $status]);
                self::assertNotNull($d->importWord('غَر', 'غَر', 'غَر'));
            }
            self::assertSame(7, (int) DB::table($d->table('word_candidates'))->sum('song_count'));
            $d->restoreGuidance('غـر');
            $d->approve('غ‌ر', 'غُر');
            foreach ([fn () => $d->approve('غَر', 'غَر'), fn () => $d->save('غَر', 'غَر')] as $save) {
                try {
                    $save();
                    self::fail('Expected duplicate refusal');
                } catch (ValidationException $e) {
                    self::assertSame('غر', $e->errors()['existing_word'][0]);
                }
            }
            self::assertSame(0, $d->waiting()->count());
        }
    }

    public function test_admin_is_final_except_for_preset_swaps(): void
    {
        $this->migrateVotes();
        $d = new WordDictionary;
        foreach (['ده' => 'دَهْ', 'زړه' => 'زړۀ', 'کې' => 'کې', 'عمر' => 'عُمر', 'ښار' => 'ښَار', 'ستونه' => 'سَتُونَه'] as $word => $reading) {
            $d->save($word, $reading);
        }
        $d->save('د', 'دَ', singAs: 'دۀ');
        foreach (['off' => 'ښَار', 'eastern' => 'خَار', 'kandahari' => 'شَار'] as $preset => $expected) {
            cache()->put('admin_setting:pashto_pronunciation', ['letters' => $preset]);
            $p = app(SingingPipeline::class)->prepare('ده د زړه کې عمر ښار ستونه', 60, '', null, []);
            self::assertStringContainsString("دَهْ دۀ زړۀ کې عُمر $expected سَتُونَه", $p['lyrics']);
            self::assertSame([], $p['ai_harakat']);
        }
        $d = new WordDictionary('fa_af');
        $d->save('خانه', 'خانه');
        $d->save('عشق', 'عِشق');
        $p = app(SingingPipeline::class)->prepare('خانه عشق',60,'',null,[],language: 'fa_af');
        self::assertSame('خانه عِشق',$p['lyrics']);
        Http::assertNothingSent();
    }
}
