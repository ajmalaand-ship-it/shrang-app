<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Pashto\WordDictionary;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class PronunciationWordActionsTest extends TestCase
{
    private User $admin;
    private const ACTION = '/admin/pashto-pronunciation/words/actions';
    private const UNDO = '/admin/pashto-pronunciation/words/undo';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        Http::preventStrayRequests();
        config(['cache.default' => 'array', 'app.key' => 'base64:'.base64_encode(str_repeat('x', 32))]);
        $paths = array_filter(glob(database_path('migrations/*.php')),
            fn ($path) => ! str_ends_with($path, '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php'));
        self::assertSame(0, Artisan::call('migrate', ['--path' => array_values(array_map(
            fn ($path) => 'database/migrations/'.basename($path), $paths,
        ))]));
        // Bulk-action fixtures start with an empty dictionary, without the two starter words.
        self::assertSame(2, DB::table('pashto_words')->where('source', 'blocked')->whereIn('word', ['خوله', 'ملا'])->delete());
        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($this->admin);
    }

    public function test_only_guided_words_are_used_and_never_resuggested_in_either_language(): void
    {
        foreach (['pashto' => 'ps', 'dari' => 'fa_af'] as $language => $code) {
            $d = new WordDictionary($code);
            $url = '/admin/'.$language.'-pronunciation/words';
            $page = '/admin/pronunciation/'.$language;
            $word = 'کیتی';
            DB::table($d->table())->insert(['word' => $word, 'base_form' => $word, 'marked' => 'کِیتی', 'source' => 'learned']);
            self::assertSame([], $d->lookup($word));
            $list = $this->get($page.'?source=learned&search='.urlencode($word))->assertOk()
                ->assertSee('Guided (0)')->assertDontSee('Recently added')->assertSee('Correct selected');
            $item = $list->viewData('words')->sole();
            $this->postJson($url.'/actions', ['operation' => 'approve', 'items' => [
                ['word' => $word, 'revision' => $item->revision],
            ]])->assertOk();
            self::assertSame('کِیتی', $d->lookup($word)[$word]['marked']);
            self::assertSame(0, $d->recordAI('test-'.$language, 'کیتی ټ', [['input' => 'كیتی', 'output' => 'كُیتی']]));
            self::assertFalse($d->waiting()->where('candidate.word', $word)->exists());
            $this->assertDatabaseMissing($d->table('word_candidates'), ['word' => $word]);
            $this->postJson($url, ['word' => "كِی\u{200C}تی"])->assertUnprocessable()
                ->assertJsonPath('errors.word.0', 'This word is already in the dictionary')
                ->assertJsonPath('errors.existing_source.0', 'admin');
            $this->post($url, ['word' => 'كِیتی'])->assertSessionHasErrors('word')->assertRedirect(
                route('admin.'.$language.'-pronunciation.index', ['search' => $word, 'source' => 'admin', 'correct' => $word]).'#dictionary');
            $this->get($page.'?source=admin&search='.urlencode($word).'&correct='.urlencode($word))
                ->assertOk()->assertSee('data-edit-word="'.$word.'"', false);
        }
        Http::assertNothingSent();
    }

    public function test_pashto_initial_and_medial_yeh_merge_but_final_yeh_never_does(): void
    {
        $d = new WordDictionary('ps');
        $same = 'بيا/بیا دنيا/دنیا خدايه/خدایه وايه/وایه وايي/وایي تياره/تیاره تيارو/تیارو زړګيه/زړګیه مين/مین مينه/مینه وينم/وینم يا/یا ياره/یاره يم/یم يمه/یمه يو/یو يوه/یوه يوې/یوې پيغام/پیغام';
        $distinct = 'کلي/کلی سړي/سړی شي/شی دي/دی مي/می وي/وی بي/بی چي/چی نوي/نوی شوي/شوی لري/لری کړي/کړی وړي/وړی راوړي/راوړی ستوري/ستوری ستړي/ستړی ملګري/ملګری زړګي/زړګی لالي/لالی پردي/پردی پسرلي/پسرلی ځواني/ځوانی ژوندي/ژوندی ښکلي/ښکلی لیدلي/لیدلی';
        foreach ([$same, $distinct] as $list) {
            foreach (explode(' ', $list) as $pair) {
                [$a, $b] = explode('/', $pair);
                self::assertSame($list === $same, $d->baseForm($a) === $d->baseForm($b), $pair);
                foreach ([$a, $b] as $word) {
                    DB::table($d->table())->insert(['word' => $word, 'base_form' => $word,
                        'marked' => $word.'َ', 'source' => $word === $b ? 'admin' : 'learned']);
                }
            }
        }
        self::assertSame('یِم يِ', $d->comparison('يِم يِ'));
        $migration = require database_path('migrations/2026_12_20_020000_group_dictionary_readings.php');
        self::assertSame(['merged' => 19, 'review' => 0], $migration->regroup($d));
        self::assertSame(44, DB::table($d->table())->where('source', 'admin')->count());
        self::assertSame(25, DB::table($d->table())->where('source', 'learned')->count());
        $this->postJson('/admin/pashto-pronunciation/words', ['word' => 'بيا'])->assertUnprocessable()
            ->assertJsonPath('errors.existing_word.0', 'بیا');
        self::assertSame(0, $d->recordAI('guided', 'يم ټ', [['input' => 'يم', 'output' => 'يَمَ']]));
        $job = \App\Models\GenerationJob::create(['user_id' => $this->admin->id, 'job_class' => \App\Jobs\GenerateSongJob::class, 'status' => 'done']);
        $d->recordAI($job->id, 'ير ټ', [['input' => 'یر', 'output' => 'يَرَ']]);
        $this->assertDatabaseHas('pashto_word_songs', ['word' => 'یر', 'marked' => 'یَرَ']);
    }

    public function test_pashto_yehs_remain_separate_after_add_and_merge(): void
    {
        $d = new WordDictionary('ps');
        $url = '/admin/pashto-pronunciation/words';
        $words = ['کلی', 'کلي', 'کلې', 'کلۍ', 'کلئ', 'کله', 'کلۀ'];
        foreach ($words as $word) {
            $this->postJson($url, ['word' => $word])->assertOk();
        }
        $this->postJson($url, ['word' => "كـَل\u{200C}ي"])->assertUnprocessable()
            ->assertJsonPath('errors.existing_word.0', 'کلي');
        $migration = require database_path('migrations/2026_12_20_020000_group_dictionary_readings.php');
        $migration->up();
        self::assertSame(['merged' => 0, 'review' => 0], $migration->counts['ps']);
        self::assertSame($words, array_keys($d->lookup(implode(' ', $words))));
        self::assertSame('کلی', (new WordDictionary('fa_af'))->baseForm('كلي'));
    }

    public function test_merge_preserves_use_totals_and_resolves_one_conflict_in_each_language(): void
    {
        $job = \App\Models\GenerationJob::create(['user_id' => $this->admin->id, 'job_class' => \App\Jobs\GenerateSongJob::class, 'status' => 'done']);
        foreach (['ps', 'fa_af'] as $code) {
            $d = new WordDictionary($code);
            foreach ([['كیت', 'كِیت', 'learned'], ['کیت', 'کِیت', 'admin'], ['رـیه', 'رِـیه', 'admin'], ['ریه', 'رُیه', 'admin']] as [$word, $marked, $source]) {
                DB::table($d->table())->insert(compact('word', 'marked', 'source') + ['base_form' => $word]);
                DB::table($d->table('word_songs'))->insert(['word' => $word, 'generation_job_id' => $job->id, 'used' => true]);
            }
        }
        $migration = require database_path('migrations/2026_12_20_020000_group_dictionary_readings.php');
        $migration->up();
        foreach (['pashto' => 'ps', 'dari' => 'fa_af'] as $language => $code) {
            $d = new WordDictionary($code);
            self::assertSame(['merged' => 1, 'review' => 1], $migration->counts[$code]);
            self::assertSame('admin', $d->lookup('کیت')['کیت']['source']);
            $url = '/admin/pronunciation/'.$language;
            self::assertSame(2, (int) $this->get($url.'?search='.urlencode('كیت'))->viewData('words')->sole()->used_in_songs);
            self::assertSame([], $d->lookup('ریه'));
            $versions = $this->get($url.'?source=review')->assertOk()->assertSee('Duplicates to review (1)')
                ->assertSee('رِـیه')->assertSee('رُیه')->viewData('duplicates')->get('ریه');
            $this->deleteJson(route('admin.'.$language.'-pronunciation.words.keep'), [
                'confirmed' => 1, 'snapshot' => WordDictionary::snapshot($versions), 'source' => 'admin', 'word' => 'رـیه',
            ])->assertOk();
            self::assertSame('رِـیه', $d->lookup('ریه')['ریه']['marked']);
            self::assertCount(0, $d->duplicateGroups());
            self::assertSame(1, DB::table($d->table())->where('base_form', 'ریه')->count());
        }
    }

    private function items(string $source = 'admin', string $language = 'pashto'): array
    {
        $page = $this->get("/admin/pronunciation/{$language}?source={$source}")->assertOk()
            ->assertSee('Select all on this page')->assertDontSee('Confirm removal');
        return $page->viewData('words')->getCollection()->map(fn ($row) => [
            'word' => $row->word, 'revision' => $row->revision,
        ])->values()->all();
    }

    private function auditCount(string $action): int
    {
        return AuditLog::where('action', 'pashto_pronunciation.word.'.$action)->count();
    }

    public function test_bulk_remove_restores_exact_readings_once_and_only_for_the_same_admin_and_language(): void
    {
        $dictionary = new WordDictionary;
        $dictionary->save('غر', 'غَر', singAs: 'غار');
        DB::table('pashto_words')->insert(['word' => 'شپه', 'source' => 'learned', 'marked' => 'شُپه']);
        $dictionary->save('شپه', 'شَپه', 'شپه');
        $before = DB::table('pashto_words')->orderBy('word')->get();
        $items = $this->items();
        $token = $this->postJson(self::ACTION, ['operation' => 'remove', 'items' => $items])->assertOk()->json('undo');
        $this->assertDatabaseCount('pashto_words', 0);
        self::assertSame(2, $this->auditCount('removed'));
        $this->postJson('/admin/dari-pronunciation/words/undo', compact('token'))->assertUnprocessable();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]))
            ->postJson(self::UNDO, compact('token'))->assertUnprocessable();
        $this->actingAs($this->admin)->postJson(self::UNDO, compact('token'))->assertOk();
        self::assertEquals($before, DB::table('pashto_words')->orderBy('word')->get());
        self::assertSame(2, $this->auditCount('undo_removal'));
        $this->postJson(self::UNDO, compact('token'))->assertUnprocessable();
        $token = $this->postJson(self::ACTION, ['operation' => 'remove', 'items' => $items])->assertOk()->json('undo');
        $this->travel(11)->seconds();
        $this->postJson(self::UNDO, compact('token'))->assertUnprocessable();
        $this->assertDatabaseCount('pashto_words', 0);
    }

    public function test_waiting_votes_require_a_valid_choice_and_bulk_changes_are_atomic(): void
    {
        DB::table('pashto_word_candidates')->insert([
            ['word' => 'غر', 'marked' => 'غَر', 'song_count' => 1],
            ['word' => 'غر', 'marked' => 'غُر', 'song_count' => 1],
            ['word' => 'کور', 'marked' => 'کُور', 'song_count' => 2],
        ]);
        $items = $this->items('waiting');
        $token = $this->postJson(self::ACTION, ['operation' => 'remove', 'items' => $items])->assertOk()->json('undo');
        self::assertSame(0, (new WordDictionary)->waiting()->count());
        $this->postJson(self::UNDO, compact('token'))->assertOk();
        self::assertSame(3, (new WordDictionary)->waiting()->count());
        $this->postJson(self::ACTION, ['operation' => 'approve', 'items' => $items])->assertUnprocessable();
        foreach ($items as $i => $item) {
            $items[$i]['marked'] = $item['word'] === 'غر' ? 'غُر' : 'کور';
        }
        $this->postJson(self::ACTION, ['operation' => 'approve', 'items' => $items])->assertUnprocessable();
        self::assertSame(0, $this->auditCount('approved'));
        $this->assertDatabaseCount('pashto_words', 0);
        $items[array_search('کور', array_column($items, 'word'), true)]['marked'] = 'کُور';
        $this->postJson(self::ACTION, ['operation' => 'approve', 'items' => $items])->assertOk();
        self::assertSame(2, $this->auditCount('approved'));
        $this->assertDatabaseHas('pashto_words', ['word' => 'غر', 'marked' => 'غُر', 'source' => 'admin']);
        $this->postJson(self::ACTION, ['operation' => 'block', 'items' => $items])->assertUnprocessable();
        $this->postJson(self::ACTION, ['operation' => 'block', 'items' => $this->items()])->assertOk();
        self::assertSame(2, $this->auditCount('not_guided'));
        self::assertSame([], (new WordDictionary)->lookup('غر کور'));
    }

    public function test_approval_and_stale_changes_cannot_overwrite_a_correction(): void
    {
        $dictionary = new WordDictionary;
        $dictionary->save('غر', 'غَر');
        DB::table('pashto_words')->insert(['word' => 'کور', 'source' => 'learned', 'marked' => 'کُور']);
        $items = $this->items('learned');
        $this->postJson(self::ACTION, ['operation' => 'approve', 'items' => $items])->assertOk();
        self::assertSame(1, $this->auditCount('approved'));
        $this->assertDatabaseHas('pashto_words', ['word' => 'کور', 'source' => 'admin', 'learned_marked' => 'کُور']);
        $this->postJson(self::ACTION, ['operation' => 'remove', 'items' => $items])->assertUnprocessable();
        self::assertSame(0, $this->auditCount('removed'));
        $items = $this->items();
        $token = $this->postJson(self::ACTION, ['operation' => 'remove', 'items' => $items])->assertOk()->json('undo');
        $dictionary->save('غر', 'غُر');
        $this->postJson(self::UNDO, compact('token'))->assertUnprocessable();
        $this->assertDatabaseHas('pashto_words', ['word' => 'غر', 'source' => 'admin', 'marked' => 'غُر']);
        $this->actingAs(User::factory()->create(['role' => 'user', 'is_active' => true]))
            ->postJson(self::ACTION, ['operation' => 'remove', 'items' => $items])->assertForbidden();
    }

    public function test_dari_inline_correction_uses_the_same_word_and_promotes_suggestions(): void
    {
        $url = '/admin/dari-pronunciation/words/actions';
        $item = $this->items('suggest', 'dari')[0];
        $this->postJson($url, ['operation' => 'correct', 'items' => [$item + ['marked' => 'ناسم']]])->assertUnprocessable();
        $result = $this->postJson($url, ['operation' => 'correct', 'items' => [$item + ['sing_as' => 'کِتاب']]])
            ->assertOk()->assertJsonPath('updates.0.source', 'admin')->json('updates.0');
        $this->postJson($url, ['operation' => 'approve', 'items' => [$result]])->assertOk();
        $this->assertDatabaseHas('dari_words', ['word' => $item['word'], 'sing_as' => 'کِتاب', 'source' => 'admin']);
        self::assertSame(1, DB::table('dari_words')->where('word', $item['word'])->count());
        $this->assertDatabaseCount('pashto_words', 0);
    }

    public function test_fifty_readings_on_one_page_leave_the_next_page_and_audit_count_intact(): void
    {
        $letters = array_combine(range(0, 9), mb_str_split('ابتجدرکسلم'));
        foreach (range(1, 51) as $i) {
            $word = 'ب'.strtr((string) $i, $letters);
            DB::table('pashto_word_candidates')->insert(['word' => $word, 'marked' => $word, 'song_count' => 2]);
        }
        $items = $this->items('waiting');
        self::assertCount(50, $items);
        foreach ($items as $i => $item) {
            $items[$i]['marked'] = $item['word'];
        }
        $this->postJson(self::ACTION, ['operation' => 'approve', 'items' => [...$items, $items[0]]])->assertUnprocessable();
        $this->postJson(self::ACTION, ['operation' => 'approve', 'items' => $items])->assertOk();
        self::assertSame(50, $this->auditCount('approved'));
        self::assertCount(1, $this->items('waiting'));
        $this->assertDatabaseCount('pashto_words', 50);
    }

    public function test_inline_save_rejects_a_stale_reading_and_keeps_the_admin_spelling(): void
    {
        $dictionary = new WordDictionary;
        $dictionary->save('غر', 'غَر');
        $items = $this->items();
        $items[0]['marked'] = 'غُر';
        $items[0]['sing_as'] = 'غار';
        $this->postJson(self::ACTION, ['operation' => 'correct', 'items' => $items])->assertOk()
            ->assertJsonPath('updates.0.sing_as', 'غار');
        $items[0]['marked'] = 'غَر';
        $this->postJson(self::ACTION, ['operation' => 'correct', 'items' => $items])->assertUnprocessable();
        self::assertSame(1, $this->auditCount('corrected'));
        self::assertSame('غُر', $dictionary->existing('غر')->marked);
        self::assertSame('غار', $dictionary->existing('غر')->sing_as);
    }

    public function test_arabic_script_readings_keep_spelling_and_reach_jobs(): void
    {
        foreach (['pashto' => 'ps', 'dari' => 'fa_af'] as $tab => $language) {
            $url = "/admin/$tab-pronunciation/words";
            $dictionary = new WordDictionary($language);
            $this->postJson($url, ['word' => 'کړے', 'marked' => 'کَړے', 'sing_as' => 'کِړے'])->assertSuccessful();
            $this->postJson($url, ['word' => 'كې‌ښود', 'marked' => 'كې‌ښُود'])->assertSuccessful();
            $this->assertDatabaseHas($dictionary->table(), ['typed_word' => 'كې‌ښود', 'marked' => 'كې‌ښُود']);
            $this->assertDatabaseHas($dictionary->table(), ['typed_word' => 'کړے', 'marked' => 'کَړے', 'sing_as' => 'کِړے']);
            $this->postJson($url, ['word' => 'ڈے', 'marked' => "ڈ\u{0659}ے"])->assertSuccessful();
            $prepared = app(\App\Services\Pashto\SingingPipeline::class)->prepare('کړے، ڈے', 60, '', null, [],
                language: $language, offline: new \App\Services\Pashto\PronunciationTrace);
            self::assertStringContainsString('کَړے', $prepared['after_dictionary']);
            self::assertStringContainsString('کِړے', $prepared['lyrics']);
            self::assertStringContainsString("ڈ\u{0659}ے", $prepared['after_dictionary']);
            $this->view('pages.admin.partials.pashto-dictionary-words', ['entries' => $prepared['dictionary_words']])
                ->assertSee('کړے')->assertSee('کَړے')->assertSee('کِړے');
            $page = $this->get(route("admin.$tab-pronunciation.index", ['search' => 'کړے']))->assertOk()->assertSee('کړے');
            $page->assertSee('id="arabic-keys"', false)->assertSee('data-key="ے"', false);
            $try = $this->postJson("/admin/$tab-pronunciation/try-it", [
                'sample' => 'کړے، ڈے', 'seconds' => 180, 'path' => 'prepared',
            ])->assertOk();
            self::assertStringContainsString('کِړے', $try->json('text'));
        }
        Http::assertNothingSent();
    }

    public function test_arabic_script_validation_and_filter(): void
    {
        foreach (['pashto', 'dari'] as $tab) {
            $url = "/admin/$tab-pronunciation/words";
            foreach (['غر بل' => 'single', 'غر2' => 'numbers', 'غر۵' => 'numbers', 'غرa' => 'latin', 'َ' => 'missing', 'ـ' => 'missing', 'غر؟' => 'letters'] as $input => $error) {
                $this->postJson($url, ['word' => $input])->assertUnprocessable()->assertJsonPath('errors.word.0', __('keyboard.'.$error));
            }
            $this->postJson($url, ['word' => 'ےک', 'marked' => 'ےٙک', 'sing_as' => 'كْے'])->assertOk();
            $this->get(route("admin.$tab-pronunciation.index", ['letter' => 'ے']))->assertOk()->assertSee('ےٙک');
            $this->postJson($url, ['word' => 'ڤل', 'marked' => 'ڤُل'])->assertOk();
            $this->get(route("admin.$tab-pronunciation.index", ['letter' => 'ڤ']))->assertOk()->assertSee('ڤُل');
            foreach (\App\Services\Pashto\ArabicScript::GROUPS as $group) {
                $this->postJson($url, ['word' => $group, 'marked' => $group.'ٙ', 'sing_as' => $group])->assertOk();
                self::assertSame([$group], WordDictionary::words($group));
            }
        }
        Http::assertNothingSent();
    }

    public function test_marked_letter_rules_only_match_the_requested_mark(): void
    {
        foreach (['pashto' => 'ps', 'dari' => 'fa_af'] as $tab => $language) {
            $rows = \App\Services\Pashto\SingingLetters::rows([], $language);
            $row = ['letter' => 'ٹِ', 'action' => $tab === 'pashto' ? 'preset' : 'replace', 'position' => 'any',
                'after' => '', 'except' => 'كٹِ', 'enabled' => true, 'order' => 1, 'example' => '', 'note' => '',
                'eastern' => 'ڈٙ', 'kandahari' => 'ڈٙ'];
            $this->postJson("/admin/$tab-pronunciation/sounds", [
                'revision' => hash('sha256',json_encode($rows)), 'rows' => json_encode([$row]),
            ])->assertOk();
            $count = 0;
            foreach (['ٹِب' => 'ڈٙب', 'ٹَب' => 'ٹَب', 'کٹِ' => 'کٹِ'] as $input => $output) {
                self::assertSame($output, \App\Services\Pashto\SingingLetters::transform(
                    $input, WordDictionary::key($input, $language), [$row], null, $count, $tab === 'pashto' ? 'eastern' : 'dari'));
            }
        }
    }

    public function test_only_an_approved_alternate_spelling_overrides_cleanup(): void
    {
        $dictionary = new WordDictionary;
        $raw = 'کړے، کړې بلے';
        $clean = \App\Services\Pashto\Clean::apply($raw);
        self::assertSame('کړې، کړې بلې', $clean);
        $dictionary->save('کړې', 'کُړې');
        self::assertSame($clean, $dictionary->preserveReadings($raw, $clean, []));
        $dictionary->save('کړے', 'کَړے');
        $selected = $dictionary->preserveReadings($raw, $clean, []);
        self::assertSame('کَړے، کُړې بلې', $dictionary->apply($selected, $dictionary->lookup($selected)));
        Http::assertNothingSent();
    }

    public function test_saved_lines_follow_the_owner_and_yield_to_dictionary_and_rule_edits(): void
    {
        $user = $this->admin->id;
        $read = static fn ($user, $rules = [], $entries = []) => new \App\Services\Pashto\LineReadings(
            "غر\nکور", 'ps', ['user_id'=>$user,'generation_job_id'=>'next'], $rules, new WordDictionary, $entries, []);
        $original = $read($user);
        $original->finish("غَر\nکُور");
        DB::table('generation_jobs')->insert(['id'=>(string) \Illuminate\Support\Str::uuid(),
            'job_class'=>\App\Jobs\GenerateSongJob::class,'status'=>'done','user_id'=>$user,
            'request_metadata'=>json_encode(['pashto_singing'=>['line_readings'=>$original->snapshot]])]);
        self::assertSame("غَر\nکُور", $read($user)->finish("غُر\nکور"));
        self::assertSame("غُر\nکُور", $read($user, [], ['غر'=>['marked'=>'غُر']])->finish("غُر\nکور"));
        self::assertSame("غُر\nکور", $read($user, ['changed'])->finish("غُر\nکور"));
        self::assertSame("غُر\nکور", $read(User::factory()->create()->id)->finish("غُر\nکور"));
        Http::assertNothingSent();
    }
}
