<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\OwnerSongs;
use App\Services\SongControls;
use App\Services\SongOpening;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class SongControlsTest extends TestCase
{
    public function test_admin_controls_are_independent_and_audited(): void
    {
        $this->assertIsolatedTestDatabase();
        Http::preventStrayRequests();
        $migrations = array_filter(glob(database_path('migrations/*.php')),
            fn ($path) => ! str_ends_with($path, '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php'));
        self::assertSame(0, Artisan::call('migrate', ['--path' => array_values(array_map(
            fn ($path) => 'database/migrations/'.basename($path), $migrations
        ))]));
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email_verified_at' => now()]);
        $this->actingAs($admin);
        $url = route('admin.song-controls');
        $this->get($url)->assertOk()->assertSee('Old singer')->assertSee('New singer')->assertSee('harakat_minimum')->assertSee('lyria_song_mode');
        $this->get($url.'?language=fa_af')->assertOk()->assertSee('My dictionary');
        $this->get($url.'?language=en')->assertOk()->assertDontSee('My dictionary');
        $this->get(route('admin.ai.index'))->assertOk()->assertSee('Moved to Songs')->assertDontSee('intro_seconds');
        $save = fn ($key, $value) => $this->post($url, compact('key', 'value') + ['language' => 'ps', 'singer' => 'four'])->assertSessionHasNoErrors()->assertRedirect();
        $songs = app(SongControls::class);
        $this->get($url)->assertSee('New version')->assertSee('Approved version');
        $this->get($url.'?language=fa_af')->assertDontSee('Approved version');
        foreach (SongControls::VERSIONS as $style) {
            self::assertFalse($songs->approved($style));
            $save($style, 'approved');
            foreach (SongControls::VERSIONS as $other) {
                self::assertSame($style === $other, $songs->approved($other));
            }
            $save($style, 'new');
            self::assertFalse($songs->approved($style));
        }
        self::assertNull($songs->intro(30));
        $save('intro.30', '0');
        self::assertSame(0, $songs->intro(30));
        $save('intro.30', '2');
        self::assertSame(2, $songs->intro(30));
        self::assertNull($songs->intro(60));
        $this->postJson($url, ['language' => 'ps', 'key' => 'intro.30', 'value' => '16'])->assertUnprocessable();
        $save('preset', 'plain');
        self::assertSame([], array_filter($songs->profile('ps', true)));
        self::assertNull($songs->profile('ps', false));
        $save('dictionary', '1');
        self::assertSame(['dictionary' => true], array_filter($songs->profile('ps', true)));
        self::assertSame(8, AuditLog::where('action', 'ai.settings.updated')->count());
        $save('audience', 'everyone');
        self::assertFalse($songs->useFour('ps', 300, false, true));
        self::assertTrue($songs->useFour('ps', 300, true, false));
        $save('audience', 'off');
        self::assertFalse($songs->useFour('ps', 300, true, true));
        $this->post(route('create.song'), ['language' => 'ps', 'song_length' => 300, 'visibility' => 'private', 'lyrics' => str_repeat('ټ ', 12)])->assertForbidden();
        $save('button', '0');
        self::assertTrue(OwnerSongs::enabled($admin));
        $save('five', '0');
        self::assertFalse(OwnerSongs::enabled($admin));
        $save('button', '1');
        self::assertTrue(OwnerSongs::enabled($admin));
        $this->actingAs(User::factory()->create(['role' => 'user', 'is_active' => true, 'email_verified_at' => now()]))->postJson($url, ['key' => 'button', 'value' => '0', 'language' => 'ps'])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_opening_only_changes_when_set(): void
    {
        $lyrics = "[Intro]\n\n[Verse]\nabc";
        $prompt = "Start singing the first line within the first 2–3 seconds.\nLyrics:\n".$lyrics;
        self::assertSame([$prompt, $lyrics], SongOpening::apply($prompt, $lyrics, null));
        foreach ([0, 2, 15] as $n) {
            [$text,$body] = SongOpening::apply($prompt, $lyrics, $n);
            self::assertSame(1, substr_count($text, SongOpening::direction($n)));
            self::assertStringNotContainsString('2–3', $text);
            self::assertSame((int) ($n > 0),substr_count($body,'[Intro]'));
            self::assertStringEndsWith($body,$text);
        }
    }
}
