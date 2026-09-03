<?php

namespace Tests\Feature\Studio;

use App\Jobs\GenerateSongJob;
use App\Models\AdminSetting;
use App\Models\Clip;
use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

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
        AdminSetting::create([
            'key' => 'credit_cost_song',
            'value' => '13',
            'cast' => 'int',
            'group' => 'credits',
        ]);
    }

    public function test_insufficient_regeneration_is_visible_and_financially_fail_closed(): void
    {
        Bus::fake();
        [$user, $clip, $audio] = $this->readySong(4);

        $response = $this->actingAs($user)->followingRedirects()->post(route('studio.audio.regenerate', $clip), [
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

        $this->actingAs($user)->get(route('studio.show', $clip))
            ->assertOk()
            ->assertViewHas('regenerationCost', 13)
            ->assertViewHas('regenerationSpendable', 20)
            ->assertSee('data-regeneration-cost="13"', false)
            ->assertSee('data-spendable-balance="20"', false)
            ->assertSee("return window.confirm('Regenerate this audio? This will use ' + cost + ' credits", false)
            ->assertSee("You don't have enough credits to regenerate this audio. You need", false)
            ->assertSee('return false;', false);
    }

    public function test_bed_regeneration_uses_the_bed_cost_without_hardcoding_policy(): void
    {
        AdminSetting::create([
            'key' => 'credit_cost_bed',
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
            ->assertSee("window.sessionStorage.setItem(resultKey, d.status)", false)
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
        $user = User::factory()->create(['credit_balance' => 4, 'is_active' => true]);

        $response = $this->actingAs($user)->followingRedirects()->post(route('create.song'), [
            'title' => 'Synthetic title',
            'lyrics' => 'Synthetic lyrics',
            'language' => 'en',
            'voice' => 'no_preference',
            'visibility' => 'private',
            'legal' => '1',
        ]);

        $response
            ->assertOk()
            ->assertSeeText('Insufficient credits. You need 13 credits but have 4.');
        $this->assertDatabaseCount('credit_reservations', 0);
        $this->assertDatabaseCount('credit_transactions', 0);
        Bus::assertNothingDispatched();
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
            'slug' => 'synthetic-ready-'.strtolower((string) \Illuminate\Support\Str::ulid()),
        ]);
        $audio = MediaAsset::create([
            'clip_id' => $clip->id,
            'user_id' => $user->id,
            'type' => 'song_audio',
            'storage_disk' => 'media_private',
            'storage_key' => 'audio/'.$clip->id.'.mp3',
            'mime_type' => 'audio/mpeg',
            'file_size_bytes' => 2048,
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
