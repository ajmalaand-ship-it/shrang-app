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
        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($this->admin);
    }

    private function items(string $source = 'recent', string $language = 'pashto'): array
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
        $items = $this->items();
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

    public function test_dari_inline_correction_uses_the_same_word_and_preserves_suggestion_review(): void
    {
        $url = '/admin/dari-pronunciation/words/actions';
        $item = $this->items('suggest', 'dari')[0];
        $this->postJson($url, ['operation' => 'correct', 'items' => [$item + ['marked' => 'ناسم']]])->assertUnprocessable();
        $result = $this->postJson($url, ['operation' => 'correct', 'items' => [$item + ['sing_as' => 'کِتاب']]])
            ->assertOk()->assertJsonPath('updates.0.source', 'suggest')->json('updates.0');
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
}
