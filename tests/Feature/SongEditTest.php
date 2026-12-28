<?php

namespace Tests\Feature;

use App\Jobs\GenerateSongJob;
use App\Jobs\SingLine;
use App\Models\GenerationJob;
use App\Models\User;
use App\Services\OwnerSongs;
use App\Services\SongTakes;
use App\Services\Reels\ClipLyricTiming;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Tests\TestCase;

final class SongEditTest extends TestCase
{
    private User $owner;
    private bool $blocked = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->prepareFixtureOwner();
        Http::preventStrayRequests();
        $audio = base64_encode((new \Symfony\Component\Process\Process(['/usr/bin/ffmpeg','-v','error','-f','lavfi',
            '-i','anullsrc=r=48000:cl=stereo','-t','6','-f','mp3','pipe:1']))->mustRun()->getOutput());
        Http::fake([
            'https://api.openai.com/*' => fn ($r) => Http::response(['output'=>[['content'=>[
                ['text'=>json_encode(['marked_lyrics'=>str_replace('کتاب','کِتاب',$r['input'])])],
            ]]]]),
            '*/v1beta/interactions' => function ($r) use ($audio) {
                if ($this->blocked) {
                    return Http::response(['error'=>['code'=>'content_blocked']],400);
                }
                return Http::response(['id'=>isset($r['previous_interaction_id']) ? 'child' : 'base',
                    'steps'=>[['type'=>'model_output','content'=>[['type'=>'text','text'=>'private-plan'],['type'=>'audio','data'=>$audio]]]]]);
            },
        ]);
    }

    private function createSong(string $language = 'ps', bool $enabled = false, int $seconds = 60, string $text = "  کتاب\nکتاب  "): GenerationJob
    {
        $this->post(route('create.song'), ['visibility'=>'private','submission_token'=>(string)Str::uuid(),
            'language'=>$language,'song_length'=>$seconds,'lyrics'=>$text,'pronounce'=>(int)$enabled,
            'style'=>$language==='ps' ? 'romantic' : '', 'voice'=>'male',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $worker = Queue::pushed(GenerateSongJob::class)->last();
        $job = GenerationJob::whereJobClass(GenerateSongJob::class)->whereStatus('pending')->sole();
        app()->call([$worker,'handle']);
        self::assertSame('done',$job->refresh()->status);
        self::assertSame(app(\App\Services\AdminSettingsService::class)->songCreditCost($seconds), (int) $job->credits_charged);
        self::assertSame($enabled,$job->clip->ai_metadata['owner_pronounce']);
        return $job;
    }

    public function test_dari_fix_lines_uses_the_poem_even_when_the_singer_receives_open_vowels(): void
    {
        app(\App\Services\AdminSettingsService::class)->updatePashtoPronunciation($this->owner->id,
            fn ($saved) => ['kabuli_vowels'=>'yeh', 'kabuli_small_words'=>'everyone'] + $saved, 'fa_af');
        $original = "به پیش امید دیر هیچ کتاب\nپیش امید دیر هیچ کتاب";
        $job = $this->createSong('fa_af', true, 300, $original);
        $sent = $job->request_metadata['song_outbound_attempts'][0];
        self::assertSame(8, substr_count($sent['lyrics'], 'ے'));
        self::assertStringContainsString('بَپےش', $sent['lyrics']);
        self::assertDoesNotMatchRegularExpression('/Persian|Farsi|Iranian|Tehran/i', $sent['prompt']);
        self::assertSame(1, substr_count($sent['prompt'], \App\Services\Pashto\KabuliDari::SINGER));
        self::assertSame($original, $job->clip->lyrics_input);
        self::assertSame($original, ClipLyricTiming::lyrics($job->clip));
        $panel = SongTakes::panel($job->clip, SongTakes::primary($job->clip));
        self::assertSame(explode("\n", $original), array_column($panel['lines'], 'text'));
        $this->get(route('studio.show', $job->clip))->assertOk()
            ->assertSee('به پیش امید دیر هیچ')->assertDontSee('اُمّےد')->assertDontSee('پےش');
    }

    public function test_switches_and_five_minute_stanzas(): void
    {
        foreach (['ps','fa_af','fa_ir'] as $language) {
            foreach ([false,true] as $enabled) {
                $job = $this->createSong($language,$enabled);
                $sent = $job->request_metadata['song_outbound_attempts'][0];
                self::assertSame('lyria-4',$sent['mode']['model']);
                if (!$enabled) {
                    self::assertSame("  کتاب\nکتاب  ",$sent['lyrics']);
                    self::assertStringEndsWith($sent['lyrics'],$sent['prompt']);
                } else {
                    self::assertMatchesRegularExpression('/\p{M}/u',$sent['lyrics']);
                }
            }
        }
        $first = trim(str_repeat('word ',298))."\nend";
        $job = $this->createSong('ps',false,300,$first."\n\ntwo\nthree");
        self::assertSame(300,$job->request_metadata['requested_duration']);
        self::assertSame($first,$job->request_metadata['song_outbound_attempts'][0]['lyrics']);
        self::assertSame($first,ClipLyricTiming::lyrics($job->clip));
        self::assertSame(1000 - 6 * 8 - 15, $this->owner->refresh()->credit_balance);
    }

    public function test_five_minute_admin_price_is_editable_and_matches_the_charge(): void
    {
        $key = 'credit_cost_song_300';
        $this->get(route('admin.settings.index'))->assertOk()->assertSee($key);
        $this->getJson(route('create.pricing'))->assertJsonPath("prices.$key", 15);
        $this->post(route('admin.settings.update'), ['key'=>$key, 'value'=>17])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('admin_settings', ['key'=>$key, 'value'=>'17', 'group'=>'pricing']);
        $this->getJson(route('create.pricing'))->assertJsonPath("prices.$key", 17);
        $this->get('/create')->assertOk()->assertSee('"300":17', false);
        $this->post(route('create.song'), [
            'visibility'=>'private', 'submission_token'=>(string) Str::uuid(), 'language'=>'ps',
            'song_length'=>300, 'lyrics'=>'کتاب', 'quoted_cost'=>15,
        ])->assertSessionHasErrors('credits');
        $job = $this->createSong('ps', false, 300);
        self::assertSame(17, (int) $job->credits_charged);
        self::assertSame(983, $this->owner->refresh()->credit_balance);
        $this->get(route('studio.show', $job->clip))->assertOk()->assertSee('value="300" data-cost="17"', false);
        $this->actingAs(User::factory()->create(['role'=>'user', 'is_active'=>true, 'credit_balance'=>100]))
            ->getJson(route('create.pricing'))->assertJsonMissingPath("prices.$key");
        $this->post(route('create.song'), ['song_length'=>300, 'quoted_cost'=>17])->assertForbidden();
    }

    public function test_preview_another_version_rejects_zero_and_reserves_the_displayed_price(): void
    {
        $clip = $this->createSong()->clip;
        $this->get(route('studio.show', $clip))->assertOk()->assertSee('value="60" data-cost="8"', false);
        $url = route('studio.audio.regenerate', $clip);
        $data = ['submission_token'=>(string) Str::uuid(), 'song_length'=>60, 'style'=>'romantic'];
        $this->post($url, $data + ['quoted_cost'=>0])->assertSessionHasErrors('credits');
        $response = $this->post($url, $data + ['quoted_cost'=>8])->assertSessionHasNoErrors()->assertRedirect();
        $id = basename($response->headers->get('Location'));
        $this->assertDatabaseHas('credit_reservations', [
            'generation_job_id'=>$id, 'amount'=>8, 'status'=>'held',
        ]);
    }

    public function test_only_admin_and_no_everyone_or_expired_edit(): void
    {
        $this->get('/create')->assertOk()->assertSee('Shrang pronunciation')->assertSee('5 minutes');
        $job = $this->createSong();
        $clip = $job->clip;
        $audio = SongTakes::primary($clip);
        $url = route('studio.line.sing',$clip);
        $data = ['token'=>(string)Str::uuid(),'audio'=>$audio->id,'index'=>0,'words'=>'example'];
        $member = User::factory()->create(['role'=>'user','is_active'=>true,'credit_balance'=>100,'email_verified_at'=>now()]);
        $this->actingAs($member)->get('/create')->assertOk()->assertDontSee('Shrang pronunciation')->assertDontSee('name="pronounce"',false);
        $this->post(route('create.song'),['song_length'=>300])->assertForbidden();
        $this->post(route('create.song'),['pronounce'=>0])->assertForbidden();
        $this->post($url,$data)->assertForbidden();
        $this->post(route('studio.line.keep',$clip))->assertForbidden();
        $this->actingAs($this->owner);
        foreach ([OwnerSongs::CREATE,OwnerSongs::FIX] as $key) {
            $this->postJson(route('admin.ai.update'),compact('key')+['value'=>'everyone'])->assertUnprocessable();
            $this->post(route('admin.ai.update'),compact('key')+['value'=>'off'])->assertRedirect();
            self::assertFalse(OwnerSongs::enabled($this->owner,$key));
        }
        $this->post($url,$data)->assertForbidden();
        $this->post(route('admin.ai.update'),['key'=>OwnerSongs::FIX,'value'=>'admins'])->assertRedirect();
        $this->get(route('studio.show',$clip))->assertOk()->assertSee('data-change-card="fix-line"',false)->assertSeeText(__('song_edit.fix'))->assertDontSee('private-plan');
        $this->travel(55)->days();
        $this->get(route('studio.show',$clip))->assertOk()->assertDontSee('data-change-card="fix-line"',false)->assertDontSeeText(__('song_edit.fix'));
        $this->post($url,$data)->assertNotFound();
        Queue::assertNotPushed(SingLine::class);
    }

    public function test_compare_keep_undo_replay_and_failure(): void
    {
        $job = $this->createSong();
        $clip = $job->clip;
        $old = SongTakes::primary($clip);
        $sing = route('studio.line.sing',$clip);
        $keep = route('studio.line.keep',$clip);
        Process::fake(function ($process) {
            file_put_contents(last($process->command),json_encode([
                ['line_id'=>1,'start'=>0.5,'end'=>3],['line_id'=>2,'start'=>3.5,'end'=>5.5],
            ]));
            return Process::result();
        });
        foreach (['old','new','blocked'] as $i=>$choice) {
            $audio = SongTakes::primary($clip)->id;
            $data = ['audio'=>$audio,'words'=>'replacement','index'=>0,'token'=>(string)Str::uuid()];
            $this->post($sing,$data)->assertSessionHasNoErrors()->assertRedirect();
            $this->post($sing,$data)->assertRedirect();
            Queue::assertPushed(SingLine::class,$i+1);
            $this->blocked = $choice === 'blocked';
            app()->call([Queue::pushed(SingLine::class)->last(),'handle']);
            $state = $job->refresh()->request_metadata['line_fix'];
            self::assertSame($audio,SongTakes::primary($clip)->id);
            if ($this->blocked) {
                self::assertSame('failed',$state['status']);
                break;
            }
            self::assertSame('ready',$state['status']);
            $this->get(route('studio.show',$clip))->assertOk()->assertSee('Keep the new one');
            $this->post($keep,compact('choice','audio')+['version'=>$state['candidate']])->assertRedirect();
            if ($choice==='old') {
                self::assertSame($old->id,SongTakes::primary($clip)->id);
            } else {
                self::assertSame($state['candidate'],SongTakes::primary($clip)->id);
                self::assertStringContainsString('replacement',$clip->refresh()->lyrics_input);
                self::assertStringContainsString('replacement',ClipLyricTiming::lyrics($clip));
                self::assertFileExists(app(\App\Services\MediaStorageService::class)->path($old));
            }
        }
        Http::assertSent(fn ($r) => ($r['previous_interaction_id'] ?? null)==='child');
        $this->post($keep,['audio'=>$audio,'choice'=>'back','version'=>$old->id])->assertRedirect();
        self::assertSame($old->id,SongTakes::primary($clip)->id);
        self::assertSame("  کتاب\nکتاب  ",$clip->refresh()->lyrics_input);
    }
    private function prepareFixtureOwner(): User
    {
        $this->assertIsolatedTestDatabase();
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('x', 32)),
            'ai.pashto.openai_enabled' => true, 'ai.pashto.providers' => ['main' => 'openai', 'backup' => 'gemini'],
            'ai.pashto.openai_key' => 'synthetic', 'ai.gemini.api_key' => 'synthetic',
        ]);
        // SQLite's original media enum already covers song and bed output for this fixture.
        $migrations = array_filter(glob(database_path('migrations/*.php')),
            fn ($path) => ! str_ends_with($path, '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php'));
        self::assertSame(0, Artisan::call('migrate', ['--path' => array_values(array_map(
            fn ($path) => 'database/migrations/'.basename($path), $migrations
        ))]));
        Queue::fake();

        $owner = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email_verified_at' => now(), 'credit_balance' => 1000]);
        $this->actingAs($owner);

        return $owner;
    }
}
