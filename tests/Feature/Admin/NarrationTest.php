<?php

namespace Tests\Feature\Admin;

use App\Models\MusicLabSong;
use App\Models\User;
use App\Services\Narration;
use App\Services\AdminSettingsService;
use App\Models\GenerationJob;
use App\Jobs\GenerateSongJob;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

final class NarrationTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    private const URL = 'https://generativelanguage.googleapis.com/v1beta/interactions';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['ai.gemini.api_key' => 'fake', 'ai.pashto.openai_key' => 'fake',
            'ai.pashto.providers' => ['main' => 'openai', 'backup' => null]]);
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (!str_ends_with($path, 'add_uploaded_video_to_media_assets_type.php')) {
                (require $path)->up();
            }
        }
        $this->useIsolatedMediaDisks();
        $this->travelTo(now()->setDate(2026, 12, 22));
    }

    private function input(): array
    {
        return ['submission_token' => (string) Str::uuid(), 'language' => 'ps', 'reading' => 'poem',
            'feeling' => 'deep', 'voice' => 'firm', 'lyrics' => "  سهار\nرڼا  ", 'visibility' => 'private',
            'music' => 'none', 'quoted_cost' => 6];
    }

    public function test_choices_approval_and_estimate_boundaries(): void
    {
        foreach (array_keys(config('interface.locales')) as $locale) {
            self::assertSame(array_keys(__('narration', [], 'en')), array_keys(require lang_path($locale.'/narration.php')));
        }
        foreach (Narration::RATES as $language => $rates) {
            foreach ($rates as $type => $rate) {
                foreach ([1 => 30, $rate => 60, 3*$rate => 180, 3*$rate+1 => 180] as $words => $tier) {
                    $quote = Narration::estimate(str_repeat("سلام ", $words), $language, $type);
                    self::assertSame($tier, $quote['tier']);
                    self::assertSame(max(0, $words-3*$rate), $quote['remove']);
                }
            }
        }
        $admin = User::factory()->create(['role'=>'admin','is_active'=>true,'credit_balance'=>20]);
        $member = User::factory()->create(['role'=>'user','is_active'=>true,'credit_balance'=>20]);
        $this->actingAs($member)->get('/admin/narration')->assertForbidden();
        $this->post('/create/narration', $this->input())->assertForbidden();
        $this->get('/create/sample/ps/deep')->assertNotFound();
        $this->actingAs($admin)->get('/admin/narration')->assertOk()->assertSee('Narration')->assertDontSee('Algenib');
        self::assertCount(15,Narration::settings()['voices']['ps']);
        self::assertEmpty(Narration::settings()['voices']['fa_af'] ?? []);
        $this->post('/create/narration', ['reading'=>'news']+$this->input())->assertSessionHasErrors('feeling');
        $this->post('/admin/narration', ['everyone'=>1])->assertRedirect();
        self::assertSame([], Narration::choices($member));
        $this->post('/admin/narration', ['everyone'=>1, 'voices'=>['ps'=>['steady']], 'types'=>['ps'=>['poem']]])->assertSessionHasNoErrors();
        self::assertSame(['steady'], Narration::choices($member)['ps']['voices']);
        self::assertCount(3, Narration::choices($admin));
        $this->actingAs($member)->post('/create/narration', $this->input())->assertSessionHasErrors('voice');
        $this->actingAs($admin)->post('/create/narration', ['lyrics'=>str_repeat('سلام ',400)]+$this->input())->assertSessionHasErrors('lyrics');
        $this->post('/create/narration', ['quoted_cost'=>1]+$this->input())->assertSessionHasErrors('credits');
        $this->assertDatabaseCount('credit_reservations',0);
        Http::assertNothingSent();
    }

    public function test_create_quotes_match_song_and_narration_charges_for_both_roles(): void
    {
        Queue::fake();
        \App\Models\AdminSetting::create(['key'=>'create_v2_enabled','value'=>'1','cast'=>'bool','label'=>'Create']);
        $admin = User::factory()->create(['role'=>'admin', 'is_active'=>true, 'credit_balance'=>100]);
        $member = User::factory()->create(['role'=>'user', 'is_active'=>true, 'credit_balance'=>100]);
        $this->actingAs($admin)->post('/admin/narration', [
            'everyone'=>1, 'voices'=>['ps'=>['steady']], 'types'=>['ps'=>['poem']],
        ])->assertSessionHasNoErrors();
        foreach ([$admin, $member] as $user) {
            $html = $this->actingAs($user)->get('/create')->assertOk()->getContent();
            $doc = new \DOMDocument;
            $doc->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $root = $doc->getElementById('create-v2');
            self::assertSame($user->isAdmin(), $root->hasAttribute('data-owner-preview'));
            $prices = json_decode($root->getAttribute('data-length-costs'), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame($user->isAdmin(), isset($prices[300]));
            $rate = Narration::RATES['ps']['poem'];
            foreach ([30=>1, 60=>$rate, 180=>2*$rate] as $tier => $words) {
                $cost = $prices[$tier];
                self::assertSame(AdminSettingsService::SONG_LENGTH_COSTS[$tier], $cost);
                $song = ['song_length'=>$tier, 'language'=>'ps', 'lyrics'=>'کتاب', 'visibility'=>'private'];
                if ($user->isAdmin()) {
                    $song['owner_preview'] = 1;
                }
                $reading = ['voice'=>'steady', 'lyrics'=>str_repeat('کتاب ', $words)] + $this->input();
                foreach ([route('create.song')=>$song, '/create/narration'=>$reading] as $url=>$data) {
                    $data['submission_token'] = (string) Str::uuid();
                    $data['quoted_cost'] = $cost;
                    $balance = (int) $user->refresh()->credit_balance;
                    $response = $this->post($url, $data)->assertSessionHasNoErrors()->assertRedirect();
                    $job = GenerationJob::findOrFail(basename($response->headers->get('Location')));
                    $this->assertDatabaseHas('credit_reservations', [
                        'generation_job_id'=>$job->id, 'status'=>'held', 'amount'=>$cost,
                    ]);
                    $key = 'synthetic/'.$job->id.'.mp3';
                    Storage::disk('media_private')->put($key, 'fixture');
                    \App\Models\MediaAsset::create([
                        'user_id'=>$user->id, 'clip_id'=>$job->clip_id, 'generation_job_id'=>$job->id,
                        'type'=>'song_audio', 'storage_disk'=>'media_private', 'storage_key'=>$key,
                        'file_size_bytes'=>7, 'is_temp'=>false, 'is_primary'=>true, 'lifecycle_status'=>'ready',
                    ]);
                    app(\App\Services\GenerationBillingService::class)->completeAfterDurableOutput($job->id, 'song_audio');
                    self::assertSame($cost, (int) $job->refresh()->credits_charged);
                    self::assertSame($balance - $cost, (int) $user->refresh()->credit_balance);
                }
            }
        }
        Http::assertNothingSent();
    }

    private function submit(string $music = 'none', string $visibility = 'private'): array
    {
        Queue::fake();
        $admin = User::factory()->create(['role'=>'admin','is_active'=>true,'credit_balance'=>20]);
        $data = compact('music','visibility') + $this->input();
        $this->actingAs($admin)->post('/create/narration', $data)->assertSessionHasNoErrors();
        $this->post('/create/narration', $data)->assertSessionHasNoErrors();
        $job = GenerationJob::sole();
        self::assertTrue($job->clip->isNarration());
        self::assertSame($data['lyrics'], $job->clip->lyrics_input);
        $this->get(route('progress.show',$job))->assertOk()->assertSee('Creating your narration');
        $this->assertDatabaseHas('credit_reservations',['amount'=>6,'status'=>'held']);
        Queue::assertPushed(GenerateSongJob::class,1);
        $worker = Queue::pushed(GenerateSongJob::class)->first();
        app()->call([$worker,'handle']);

        return [$job->fresh(), $admin->fresh()];
    }

    public function test_failed_read_releases_the_only_reservation(): void
    {
        Http::fake([self::URL=>Http::response([],500)]);
        [$job, $user] = $this->submit();
        Http::assertSentCount(1);
        self::assertSame('failed',$job->status);
        self::assertSame(20,(int)$user->credit_balance);
        foreach (['en','ps','fa','fa-ir'] as $locale) {
            app(\App\Services\LanguageService::class)->setInterfaceEnabled($locale, true);
            $user->forceFill(['preferred_language'=>$locale])->save();
            $response = $this->actingAs($user)->get(route('progress.show',$job))->assertOk();
            $response->assertSee(__('narration.failed', [], $locale))->assertDontSee('ui.progress.');
            if ($directory = getenv('SHRANG_WIZARD_BROWSER_DIR')) file_put_contents("$directory/fail-$locale.html",$response->getContent());
        }
        $this->assertDatabaseHas('credit_reservations',['status'=>'released']);
    }

    public function test_one_read_unchanged_text_and_one_charge(): void
    {
        $wav = 'RIFF'.pack('V', 48036).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 24000, 48000, 2, 16)
            .'data'.pack('V', 48000).str_repeat("\0", 48000);
        Http::fake([self::URL => Http::response(['status' => 'completed',
            'usage' => ['total_input_tokens' => 40, 'total_output_tokens' => 25],
            'steps' => [['type' => 'model_output', 'content' => [['type' => 'audio', 'data' => base64_encode($wav)]]]]])]);
        [$job, $user] = $this->submit();
        Http::assertSentCount(1);
        Http::assertSent(fn ($req) => $req['input'][0]['content'][0]['text'] === $this->input()['lyrics']);
        self::assertSame('done',$job->status);
        self::assertSame($job->clip->lyrics_input,decrypt($job->request_metadata['narration_sent']));
        self::assertSame(14,(int)$user->credit_balance);
        $this->assertDatabaseCount('music_lab_songs',0);
        $this->assertDatabaseHas('credit_reservations',['amount'=>6,'status'=>'committed']);
        $this->assertDatabaseHas('media_assets',['type'=>'song_audio','is_primary'=>true]);
        $response = $this->get(route('studio.show',$job->clip))->assertOk()->assertSee('Narration')->assertDontSee('New version');
        if ($directory = getenv("SHRANG_WIZARD_BROWSER_DIR")) file_put_contents("$directory/nstudio.html",$response->getContent());
        $this->get(route('dashboard'))->assertOk()->assertSee('Narration');
    }

    public function test_instrumental_mix_is_one_product_and_can_be_shared(): void
    {
        $tone = static fn ($hz, $length, $format) => (new \Symfony\Component\Process\Process([
            '/usr/bin/ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', "sine=frequency=$hz:duration=$length:sample_rate=24000",
            '-af', $hz === 800 ? "volume=0:enable='between(t,1,3)'" : 'anull', '-f', $format, 'pipe:1',
        ]))->mustRun()->getOutput();
        $wav = $tone(800, 4, 'wav');
        $mp3 = $tone(220, 2, 'mp3');
        Http::fake([
            self::URL => Http::response(['status' => 'completed', 'steps' => [
                ['type' => 'model_output', 'content' => [['type' => 'audio', 'data' => base64_encode($wav)]]],
            ]]),
            '*/v1beta/models/lyria-*' => Http::response(['candidates' => [['content' => ['parts' => [
                ['inlineData' => ['data' => base64_encode($mp3)]],
            ]]]]]),
        ]);
        [$job, $user] = $this->submit('rubab', 'public');
        self::assertSame('public', $job->clip->visibility);
        Http::assertSent(fn ($req) => str_contains(strtolower($req['contents'][0]['parts'][0]['text'] ?? ''), 'rubab'));
        Http::assertSentCount(2);
        self::assertSame('done',$job->status);
        self::assertSame(14,(int)$user->credit_balance);
        self::assertGreaterThan(9,$job->clip->mediaAssets()->where('type','song_audio')->sole()->duration_seconds);
        self::assertSame([],Storage::disk(config('media.private_disk'))->files('admin/music-lab'));
    }

    public function test_spoken_override_is_private_and_visible_in_jobs(): void
    {
        $owner = User::factory()->create(['role'=>'admin','is_active'=>true]);
        $this->actingAs($owner)->postJson('/admin/narration', ['everyone'=>0,'method'=>'PLAIN',
            'words'=>['ps'=>[['word'=>'سهار','say'=>'/sahar/']]]])->assertNoContent();
        Http::fake([self::URL=>Http::response([],500)]);
        [$job] = $this->submit();
        $original = $this->input()['lyrics'];
        $sent = str_replace('سهار','/sahar/',$original);
        Http::assertSent(fn ($req) => $req['input'][0]['content'][0]['text'] === $sent);
        self::assertSame($original,$job->clip->lyrics_input);
        self::assertSame($sent,decrypt($job->request_metadata['narration_sent']));
        $this->get(route('admin.jobs.index'))->assertOk()->assertSee('Original text')->assertSee($sent);
    }

    public function test_only_speech_uses_language_specific_readings(): void
    {
        $admin = User::factory()->create(['role'=>'admin','is_active'=>true]);
        $page = $this->actingAs($admin)->get('/admin/narration')->assertOk();
        if ($dir=getenv('SHRANG_WIZARD_BROWSER_DIR')) file_put_contents("$dir/admin.html",$page->getContent());
        self::assertSame(45,substr_count($page->getContent(),'data-play='));
        $this->postJson('/admin/narration', ['everyone'=>0,'method'=>'DZ',
            'words'=>['ps'=>[['word'=>'ځای','say'=>'زای']]]])->assertNoContent();
        self::assertSame('زای، دزوان', Narration::spoken('ځای، ځوان','ps'));
        self::assertSame('ځای، ځوان', Narration::spoken('ځای، ځوان','fa_af'));
        self::assertSame('slow poetry reading, natural pauses, deeply emotional',Narration::direction('ps','poem','deep'));
        self::assertSame('clear, steady news reading, calm and quiet',Narration::direction('ps','news','calm'));
        self::assertSame('natural storytelling, warm and natural',Narration::direction('fa_ir','story','warm'));
        self::assertSame('friendly conversation, warm and natural',Narration::direction('fa_af','podcast','warm'));
        self::assertSame('/d͡z/وان /t͡s/ه /x/ه /ɡ/ /ʈ/ /ɖ/ /ɽ/ /ɳ/',\App\Support\SpokenText::prepare('ځوان څه ښه ږ ټ ډ ړ ڼ','LETTERS'));
        self::assertSame('/d͡zwan/، ځوانان',\App\Support\SpokenText::prepare('ځوان، ځوانان','WORDS'));
    }
}
