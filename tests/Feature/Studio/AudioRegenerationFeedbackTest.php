<?php

namespace Tests\Feature\Studio;

use App\Jobs\GenerateSongJob;
use App\Models\AdminSetting;
use App\Models\Clip;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\GenerationTerminalService;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;
use UnexpectedValueException;

class AudioRegenerationFeedbackTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->rebuildIsolatedMediaSchema();
        $this->useIsolatedMediaDisks();
        $this->addBillingSchema();
        (require base_path('database/migrations/2026_12_06_060000_add_legal_acceptance_and_feature_permission.php'))->up();
        AdminSetting::create([
            'key' => 'credit_cost_song_60',
            'value' => '13',
            'cast' => 'int',
            'group' => 'credits',
        ]);
        AdminSetting::create(['key' => 'credit_cost_bed', 'value' => '5', 'cast' => 'int', 'group' => 'credits']);
    }

    public function test_language_preview_and_song_submission_use_the_same_decision(): void
    {
        Schema::table("users", fn (Blueprint $table) => $table->string("song_language")->nullable());
        \Illuminate\Support\Facades\Queue::fake();
        $user = User::factory()->create(['role'=>'user','song_language'=>'en','is_active'=>true,'credit_balance'=>200]);
        $input = ['language'=>'en', 'lyrics'=>'د سهار رڼا'];
        $this->actingAs($user)->postJson(route('create.lyrics.language'), $input)
            ->assertOk()->assertJson(['language'=>'ps','ask'=>false]);
        $this->post(route('create.song'), $input + [
            'visibility'=>'private','submission_token'=>(string)Str::uuid(),'style'=>'acoustic',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $job = \App\Models\GenerationJob::sole();
        self::assertSame('en',$user->fresh()->song_language);
        self::assertSame('ps',$job->clip->language);
        self::assertSame('ps',$job->retry_request['input']['language']);
        self::assertSame('',$job->retry_request['input']['style']);
        self::assertSame('en',$job->request_metadata['poem_language']['selected']);
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\GenerateSongJob::class);
    }

    public function test_another_version_uses_the_words_without_changing_the_source(): void
    {
        Bus::fake();
        [$user, $clip] = $this->readySong(100);
        $clip->update(['lyrics_input'=>'د سهار رڼا']);
        $this->actingAs($user)->post(route('studio.audio.regenerate', $clip), [
            'submission_token'=>(string) Str::uuid(), 'style'=>'acoustic', 'song_length'=>60,
        ])->assertSessionHasNoErrors()->assertRedirect();
        self::assertSame('en', $clip->fresh()->language);
        $child = Clip::where('user_id',$user->id)->where('id','!=',$clip->id)->sole();
        self::assertSame('ps', $child->language);
        self::assertSame('rtl', $child->getRawOriginal('script_direction'));
        self::assertSame('ps', $child->generationJobs()->sole()->request_metadata['poem_language']['language']);
    }

    public function test_insufficient_regeneration_is_visible_and_financially_fail_closed(): void
    {
        Bus::fake();
        [$user, $clip, $audio] = $this->readySong(4);

        $response = $this->actingAs($user)->followingRedirects()->post(route('studio.audio.regenerate', $clip), [
            'submission_token' => (string) Str::uuid(),
            'lyrics' => 'Synthetic lyrics',
            'voice' => 'no_preference',
        ]);

        $response
            ->assertOk()
            ->assertSeeText('Insufficient credits. You need 13 credits but have 4.');

        $this->assertDatabaseCount('generation_jobs', 0);
        $this->assertDatabaseCount('credit_reservations', 0);
        $this->assertDatabaseCount('credit_transactions', 0);
        $this->assertDatabaseHas('media_assets', [
            'id' => $audio->id,
            'is_primary' => 1,
            'lifecycle_status' => 'ready',
        ]);
        Bus::assertNothingDispatched();
    }

    public function test_studio_supplies_dynamic_cost_and_spendable_balance_to_existing_form(): void
    {
        [$user, $clip] = $this->readySong(20);

        $studioResponse = $this->actingAs($user)->get(route('studio.show', $clip));
        $studioResponse
            ->assertOk()
            ->assertViewHas('regenerationCost', 13)
            ->assertViewHas('regenerationSpendable', 20)
            ->assertSee('data-regeneration-cost="13"', false)
            ->assertSee('data-spendable-balance="20"', false)
            ->assertSeeText(__('song_edit.help'))
            ->assertSee('name="quoted_cost" value="13"',false)
            ->assertSeeText('13 credits')
            ->assertSeeText('Your balance')
            ->assertSeeText('20 credits')
            ->assertSee('id="audio-regeneration-open" type="submit"',false)
            ->assertSee('data-panel-back',false)
            ->assertDontSee('confirmAudioRegeneration', false)
            ->assertDontSee('window.confirm', false)
            ->assertDontSee('window.alert', false);
    }

    public function test_insufficient_dialog_uses_existing_credit_page_without_starting_work(): void
    {
        Bus::fake();
        [$user, $clip, $audio] = $this->readySong(4);

        $studioResponse = $this->actingAs($user)->get(route('studio.show', $clip));
        $studioResponse
            ->assertOk()
            ->assertSee('id="audio-regeneration-open" type="submit" disabled',false)
            ->assertSeeText('13 credits')
            ->assertSeeText('4 credits')
            ->assertSee('href="'.route('credits').'"', false)
            ->assertSeeText('Get More Credits')
            ->assertSee('data-panel-back',false)
            ->assertDontSee('type="submit" form="audio-regeneration-form"', false)
            ->assertDontSee('name="package_id"', false);
        self::assertSame(1, substr_count($studioResponse->getContent(), 'id="audio-regeneration-form"'));

        $this->get(route('credits'))->assertOk()->assertSeeText('Buy credits');

        $this->assertDatabaseCount('generation_jobs', 0);
        $this->assertDatabaseCount('credit_reservations', 0);
        $this->assertDatabaseCount('credit_transactions', 0);
        $this->assertDatabaseHas('media_assets', ['id' => $audio->id, 'is_primary' => 1, 'lifecycle_status' => 'ready']);
        Bus::assertNothingDispatched();
    }

    public function test_version_panel_is_hidden_dismissible_and_prices_lengths(): void
    {
        [$user, $clip] = $this->readySong(20);

        $this->actingAs($user)->get(route('studio.show', $clip))
            ->assertOk()
            ->assertSee('data-change-panel  hidden', false)
            ->assertSee('data-change-card="studio-audio-regenerate"',false)
            ->assertSee('data-panel-back',false)
            ->assertSee('name="song_length"',false)
            ->assertSee('data-price-label',false)
            ->assertDontSee('id="audio-regeneration-dialog"',false);
    }

    public function test_bed_regeneration_uses_the_bed_cost_without_hardcoding_policy(): void
    {
        AdminSetting::updateOrCreate(['key' => 'credit_cost_bed'], [
            'value' => '7',
            'cast' => 'int',
            'group' => 'credits',
        ]);
        [$user, $clip, $audio] = $this->readySong(12);
        $audio->update(['type' => 'bed_audio']);

        $this->actingAs($user)->get(route('studio.show', $clip))
            ->assertOk()
            ->assertViewHas('regenerationCost', 7)
            ->assertViewHas('regenerationSpendable', 12)
            ->assertSee('data-regeneration-cost="7"', false)
            ->assertSee('data-spendable-balance="12"', false);
    }

    public function test_completion_and_failure_use_one_time_existing_studio_notices(): void
    {
        [$user, $clip] = $this->readySong(20);
        $clip->generationJobs()->create([
            'user_id' => $user->id,
            'job_class' => GenerateSongJob::class,
            'ai_provider' => 'lyria',
            'status' => 'running',
            'progress_pct' => 0,
            'credits_reserved' => 13,
        ]);

        $this->actingAs($user)->get(route('studio.show', $clip))
            ->assertOk()
            ->assertSeeText('Your regenerated audio is ready.')
            ->assertSeeText('Audio regeneration could not be completed. Your existing audio is still available.')
            ->assertSee('window.sessionStorage.getItem(key)', false)
            ->assertSee("result === 'done'", false)
            ->assertSee("result === 'failed'", false)
            ->assertSee('window.sessionStorage.removeItem(key)', false)
            ->assertSee('id="audio-regeneration-ready" class="sh-notice sh-notice--success studio-notice" style="display:none;"', false);
    }

    public function test_ordinary_studio_load_does_not_activate_a_completion_notice(): void
    {
        [$user, $clip] = $this->readySong(20);

        $this->actingAs($user)->get(route('studio.show', $clip))
            ->assertOk()
            ->assertSee('id="audio-regeneration-ready" class="sh-notice sh-notice--success studio-notice" style="display:none;"', false)
            ->assertDontSee('window.sessionStorage.setItem(resultKey, d.status)', false);
    }

    public function test_studio_uses_only_current_primary_audio_without_changing_retained_audio(): void
    {
        [$user, $clip, $current] = $this->readySong(20);
        $old = MediaAsset::create([
            'clip_id' => $clip->id,
            'user_id' => $user->id,
            'type' => 'song_audio',
            'storage_disk' => 'media_private',
            'storage_key' => 'audio/old-retained.mp3',
            'mime_type' => 'audio/mpeg',
            'file_size_bytes' => 2048,
            'is_primary' => false,
            'is_temp' => false,
            'lifecycle_status' => 'retired',
        ]);

        $this->actingAs($user)->get(route('studio.show', $clip))
            ->assertOk()
            ->assertSee($current->delivery_url, false)
            ->assertDontSee($old->delivery_url, false)
            ->assertDontSee('Use this version');

        $this->assertDatabaseHas('media_assets', ['id' => $old->id, 'is_primary' => 0, 'lifecycle_status' => 'retired']);
        $this->assertDatabaseHas('media_assets', ['id' => $current->id, 'is_primary' => 1, 'lifecycle_status' => 'ready']);
    }

    public function test_non_owner_cannot_open_studio(): void
    {
        [$owner, $clip] = $this->readySong(20);
        $other = User::factory()->create(['credit_balance' => 20, 'is_active' => true]);

        $this->actingAs($other)->get(route('studio.show', $clip))->assertForbidden();
    }

    public function test_create_keeps_the_shared_insufficient_credit_message_and_does_not_dispatch(): void
    {
        Bus::fake();
        $user = User::factory()->create(['credit_balance' => 10, 'is_active' => true]);

        $response = $this->actingAs($user)->followingRedirects()->post(route('create.song'), ['visibility' => 'private',
            'submission_token' => (string) Str::uuid(),
            'title' => 'Synthetic title',
            'lyrics' => 'Synthetic lyrics',
            'language' => 'en',
            'voice' => 'no_preference',
            'visibility' => 'private',
            'legal' => '1',
        ]);

        $response
            ->assertOk()
            ->assertSeeText('Insufficient credits. You need 13 credits but have 10.');
        $this->assertDatabaseHas('generation_jobs', ['status' => 'failed']);
        $this->assertDatabaseHas('clips', ['status' => 'failed']);
        $this->assertDatabaseMissing('generation_jobs', ['status' => 'pending']);
        $this->assertDatabaseMissing('clips', ['status' => 'processing']);
        $this->assertDatabaseCount('credit_reservations', 0);
        $this->assertDatabaseCount('credit_transactions', 0);
        Bus::assertNothingDispatched();
    }

    public function test_create_insufficient_credit_lifecycle_survives_diagnostic_logger_failure(): void
    {
        Bus::fake();
        Log::shouldReceive('warning')->once()->andThrow(new UnexpectedValueException('Synthetic logger failure'));
        $user = User::factory()->create(['credit_balance' => 10, 'is_active' => true]);

        $response = $this->actingAs($user)->post(route('create.song'), ['visibility' => 'private',
            'submission_token' => (string) Str::uuid(),
            'title' => 'Synthetic title',
            'lyrics' => 'Synthetic lyrics',
            'language' => 'en',
            'voice' => 'no_preference',
            'visibility' => 'private',
            'legal' => '1',
        ]);

        $response
            ->assertRedirect(route('create'))
            ->assertSessionHasErrors(['credits' => 'Insufficient credits. You need 13 credits but have 10.']);
        $this->assertDatabaseHas('generation_jobs', ['status' => 'failed']);
        $this->assertDatabaseHas('clips', ['status' => 'failed']);
        $this->assertDatabaseCount('credit_reservations', 0);
        $this->assertDatabaseCount('credit_transactions', 0);
        Bus::assertNothingDispatched();
    }

    public function test_create_bed_keeps_insufficient_credit_submission_fail_closed(): void
    {
        Bus::fake();
        $user = User::factory()->create(['credit_balance' => 10, 'is_active' => true]);

        app(\App\Services\AdminSettingsService::class)->set('credit_cost_bed', 12);
        $response = $this->actingAs($user)->post(route('create.bed'), [
            'submission_token' => (string) Str::uuid(),
            'title' => 'Synthetic background music',
            'description' => 'Synthetic instrumental direction',
            'language' => 'en',
            'visibility' => 'private',
        ]);

        $response
            ->assertRedirect(route('create'))
            ->assertSessionHasErrors(['credits' => 'Insufficient credits. You need 12 credits but have 10.']);
        $this->assertDatabaseHas('generation_jobs', ['status' => 'failed']);
        $this->assertDatabaseHas('clips', ['status' => 'failed']);
        $this->assertDatabaseCount('credit_reservations', 0);
        $this->assertDatabaseCount('credit_transactions', 0);
        Bus::assertNothingDispatched();
    }

    public function test_terminal_lifecycle_does_not_swallow_database_failures(): void
    {
        Schema::drop('generation_jobs');

        $this->expectException(QueryException::class);

        app(GenerationTerminalService::class)->fail('synthetic-missing-job', 'synthetic_database_failure');
    }

    public function test_create_page_uses_existing_credit_purchase_flow_for_zero_balance(): void
    {
        $user = User::factory()->create(['credit_balance' => 0, 'is_active' => true]);

        $response = $this->actingAs($user)->get(route('create'));

        $response
            ->assertOk()
            ->assertViewHas('songSpendable', 0)
            ->assertDontSee('data-mode="song"', false)
            ->assertDontSee('data-mode="bed"', false)
            ->assertSeeText(__('offer.title'))
            ->assertSee('href="'.route('credits', ['from' => 'create']).'"', false)
            ->assertSeeText(__('offer.packs'))
            ->assertSeeText(__('offer.later'))
            ->assertDontSee('name="package_id"', false)
            ->assertDontSee('window.confirm', false)
            ->assertDontSee('window.alert', false);

        self::assertSame(1, substr_count($response->getContent(), 'id="song-offer"'));
    }

    public function test_create_page_keeps_sufficient_credit_submission_usable_and_transparent(): void
    {
        $user = User::factory()->create(['credit_balance' => 20, 'is_active' => true]);

        $this->actingAs($user)->get(route('create'))
            ->assertOk()
            ->assertViewHas('songCost', 13)
            ->assertViewHas('songSpendable', 20)
            ->assertDontSeeText('Your balance: 20 credits')
            ->assertSee('type="submit" class="sh-btn sh-btn--primary sh-btn--full create-submit-btn"', false)
            ->assertSee('<dialog id="song-offer"', false);
    }

    public function test_create_entry_compares_each_action_cost_against_the_same_spendable_balance(): void
    {
        AdminSetting::updateOrCreate(['key' => 'credit_cost_bed'], [
            'value' => '7',
            'cast' => 'int',
            'group' => 'credits',
        ]);
        $user = User::factory()->create(['credit_balance' => 10, 'is_active' => true]);

        $response = $this->actingAs($user)->get(route('create'));

        $response
            ->assertOk()
            ->assertViewHas('songCost', 13)
            ->assertViewHas('bedCost', 7)
            ->assertViewHas('songSpendable', 10)
            ->assertSee('data-mode="song"', false)
            ->assertSee('data-action-cost="13"', false)
            ->assertSee('data-credit-eligible="false"', false)
            ->assertSee('data-insufficient-description="Creating a song requires 13 credits. You currently have 10 credits."', false)
            ->assertSee('data-mode="bed"', false)
            ->assertSee('data-action-cost="7"', false)
            ->assertSee('data-credit-eligible="true"', false)
            ->assertSee("card.getAttribute('data-credit-eligible') !== 'true'", false)
            ->assertSee('selectCreateMode(', false);
    }

    public function test_exact_action_cost_is_eligible_for_song_and_bed(): void
    {
        AdminSetting::updateOrCreate(['key' => 'credit_cost_bed'], [
            'value' => '13',
            'cast' => 'int',
            'group' => 'credits',
        ]);
        $user = User::factory()->create(['credit_balance' => 13, 'is_active' => true]);

        $response = $this->actingAs($user)->get(route('create'));

        $response->assertOk();
        self::assertSame(2, substr_count($response->getContent(), 'data-credit-eligible="true"'));
    }

    public function test_create_has_no_separate_direct_get_form_routes(): void
    {
        $user = User::factory()->create(['credit_balance' => 20, 'is_active' => true]);

        $this->actingAs($user)->get('/create')->assertOk();
        $this->actingAs($user)->get('/create/song')->assertStatus(405);
        $this->actingAs($user)->get('/create/bed')->assertStatus(405);
    }

    private function readySong(int $credits): array
    {
        $user = User::factory()->create(['credit_balance' => $credits, 'is_active' => true]);
        $clip = Clip::create([
            'user_id' => $user->id,
            'title' => 'Synthetic ready song',
            'lyrics_input' => 'Synthetic lyrics',
            'language' => 'en',
            'script_direction' => 'ltr',
            'status' => 'ready',
            'visibility' => 'private',
            'slug' => 'synthetic-ready-'.strtolower((string) Str::ulid()),
        ]);
        $audio = MediaAsset::create([
            'clip_id' => $clip->id,
            'user_id' => $user->id,
            'type' => 'song_audio',
            'storage_disk' => 'media_private',
            'storage_key' => 'audio/'.$clip->id.'.mp3',
            'mime_type' => 'audio/mpeg',
            'file_size_bytes' => 2048,
            'duration_seconds' => 60,
            'is_primary' => true,
            'is_temp' => false,
            'lifecycle_status' => 'ready',
        ]);

        return [$user, $clip, $audio];
    }

    private function addBillingSchema(): void
    {
        Schema::table('generation_jobs', function (Blueprint $table): void {
            $table->string('ai_provider')->nullable();
            $table->integer('credits_reserved')->default(0);
            $table->integer('credits_charged')->nullable();
            $table->string('provider_job_id')->nullable();
            $table->json('provider_response')->nullable();
            $table->json('request_metadata')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('started_at')->nullable();
        });
        Schema::create('credit_reservations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('generation_job_id')->unique();
            $table->integer('amount');
            $table->string('status');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('committed_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
        });
        Schema::create('credit_transactions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('payment_order_id')->nullable();
            $table->string('type');
            $table->integer('amount');
            $table->string('reason');
            $table->uuid('reference_id')->nullable();
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('ai_usage_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id')->nullable();
            $table->uuid('generation_job_id')->nullable();
            $table->string('provider');
            $table->string('capability');
            $table->decimal('provider_cost_usd', 10, 4)->nullable();
            $table->string('status')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }
}
