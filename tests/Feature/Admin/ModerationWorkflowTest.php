<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Clip;
use App\Models\ClipReport;
use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

final class ModerationWorkflowTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        self::assertSame('testing', app()->environment());
        self::assertSame('isolated', env('SHRANG_TEST_ENVIRONMENT'));
        self::assertSame('sqlite', config('database.default'));
        self::assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::dropAllTables();
        $this->schema();
        $this->useIsolatedMediaDisks();
    }

    public function test_report_intake_is_authenticated_eligible_validated_and_duplicate_safe(): void
    {
        $owner = $this->user();
        $reporter = $this->user();
        $other = $this->user();
        $clip = $this->clip($owner);
        $url = route('clips.report', $clip->slug);
        $this->post($url, ['reason' => 'spam'])->assertRedirect(route('login'));
        $this->actingAs($owner)->post($url, ['reason' => 'spam'])->assertForbidden();
        foreach (['bogus', ''] as $reason) {
            $this->actingAs($reporter)->post($url, ['reason' => $reason])->assertSessionHasErrors('reason');
        }
        $this->actingAs($reporter)->post($url, ['reason' => 'other', 'details' => '  no '])->assertSessionHasErrors('details');
        $this->actingAs($reporter)->post($url, ['reason' => 'spam', 'details' => str_repeat('x', 1001)])->assertSessionHasErrors('details');
        foreach (['spam', 'abuse_harmful', 'copyright_ownership'] as $i => $reason) {
            $freshClip = $i === 0 ? $clip : $this->clip($owner, ['slug' => 'clip-'.$i]);
            $this->actingAs($reporter)->post(route('clips.report', $freshClip->slug), ['reason' => $reason])->assertSessionHas('success', 'Report submitted for review.');
        }
        $this->actingAs($reporter)->post($url, ['reason' => 'other', 'details' => 'meaningful report'])->assertSessionHasNoErrors();
        self::assertSame(3, ClipReport::count());
        self::assertSame(1, ClipReport::where('reporter_user_id', $reporter->id)->where('reported_clip_id', $clip->id)->count());
        $this->actingAs($other)->post($url, ['reason' => 'spam'])->assertSessionHasNoErrors();
        self::assertSame(2, ClipReport::where('reported_clip_id', $clip->id)->count());
        $report = ClipReport::where('reporter_user_id', $reporter->id)->where('reported_clip_id', $clip->id)->firstOrFail();
        self::assertSame('pending', $report->status);
        self::assertSame(64, strlen($report->open_dedupe_key));
        self::assertNull($report->details);
    }

    public function test_ineligible_targets_fail_closed_and_browser_cannot_supply_identity_or_state(): void
    {
        $owner = $this->user();
        $reporter = $this->user();
        foreach ([['visibility' => 'private'], ['status' => 'processing'], ['moderation_status' => 'hidden']] as $i => $state) {
            $clip = $this->clip($owner, $state + ['slug' => 'closed-'.$i]);
            $this->actingAs($reporter)->post(route('clips.report', $clip->slug), ['reason' => 'spam', 'reporter_user_id' => $owner->id, 'status' => 'resolved'])->assertNotFound();
        }
        $this->actingAs($reporter)->post('/player/not-a-real-clip/report', ['reason' => 'spam'])->assertNotFound();
        self::assertSame(0, ClipReport::count());
    }

    public function test_report_submission_is_throttled_to_ten_per_hour_per_authenticated_user(): void
    {
        $owner = $this->user();
        $reporter = $this->user();
        for ($i = 0; $i < 10; $i++) {
            $clip = $this->clip($owner, ['slug' => 'throttle-'.$i]);
            $this->actingAs($reporter)->post(route('clips.report', $clip->slug), ['reason' => 'spam'])->assertSessionHasNoErrors();
        }
        $blocked = $this->clip($owner, ['slug' => 'throttle-blocked']);
        $this->actingAs($reporter)->post(route('clips.report', $blocked->slug), ['reason' => 'spam'])->assertStatus(429);
        self::assertSame(10, ClipReport::count());
    }

    public function test_admin_queue_authorization_filtering_and_missing_relations_are_safe(): void
    {
        $admin = $this->user(['role' => 'admin']);
        $user = $this->user();
        $owner = $this->user();
        $clip = $this->clip($owner);
        $report = $this->report($user, $clip);
        $this->actingAs($user)->get(route('admin.moderation.reports'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.moderation.reports', ['status' => 'pending', 'reason' => 'spam', 'search' => substr($clip->id, 0, 8)]))->assertOk()->assertSee('Moderation')->assertDontSee('storage/');
        DB::table('clips')->where('id', $clip->id)->delete();
        DB::table('users')->where('id', $user->id)->delete();
        $this->actingAs($admin)->get(route('admin.moderation.reports'))->assertOk()->assertSee('Content unavailable')->assertSee('User unavailable');
        self::assertNotNull(ClipReport::find($report->id));
    }

    public function test_review_dismiss_and_new_report_lifecycle_are_audited(): void
    {
        $admin = $this->user(['role' => 'admin']);
        $owner = $this->user();
        $reporter = $this->user();
        $clip = $this->clip($owner);
        $report = $this->report($reporter, $clip);
        $this->actingAs($admin)->post(route('admin.moderation.review', $report))->assertSessionHasNoErrors();
        $reviewed = $report->fresh();
        self::assertSame('in_review', $reviewed->status);
        self::assertSame($admin->id, $reviewed->reviewed_by_admin_id);
        self::assertNotNull($reviewed->reviewed_at);
        $this->actingAs($admin)->post(route('admin.moderation.review', $report))->assertSessionHas('success', 'Report is already in review.');
        $this->actingAs($admin)->post(route('admin.moderation.dismiss', $report), ['moderator_note' => 'no violation'])->assertSessionHasNoErrors();
        $dismissed = $report->fresh();
        self::assertSame('dismissed', $dismissed->status);
        self::assertSame('dismissed', $dismissed->decision);
        self::assertNull($dismissed->open_dedupe_key);
        self::assertSame('active', $clip->fresh()->moderation_status);
        self::assertSame(2, AuditLog::where('target_id', $report->id)->count());
        $this->actingAs($reporter)->post(route('clips.report', $clip->slug), ['reason' => 'spam'])->assertSessionHasNoErrors();
        self::assertSame(2, ClipReport::where('reporter_user_id', $reporter->id)->where('reported_clip_id', $clip->id)->count());
    }

    public function test_hide_enforces_public_routes_preserves_visibility_and_restore_preserves_evidence(): void
    {
        $admin = $this->user(['role' => 'admin']);
        $owner = $this->user();
        $reporter = $this->user();
        $clip = $this->clip($owner);
        $report = $this->report($reporter, $clip);
        $this->actingAs($admin)->post(route('admin.moderation.hide', $report), ['moderator_note' => 'confirmed violation'])->assertSessionHasNoErrors();
        $hidden = $clip->fresh();
        $resolved = $report->fresh();
        self::assertSame('hidden', $hidden->moderation_status);
        self::assertSame('public', $hidden->visibility);
        self::assertSame($report->id, $hidden->moderation_report_id);
        self::assertSame('resolved', $resolved->status);
        self::assertSame('hidden', $resolved->decision);
        self::assertNull($resolved->open_dedupe_key);
        $this->get(route('player.show', $clip->slug))->assertNotFound();
        foreach (['discover.play', 'discover.like', 'discover.unlike', 'discover.download'] as $route) {
            $this->post(route($route, $clip->slug))->assertNotFound();
        }
        $this->actingAs($owner)->patch(route('studio.visibility', $clip), ['visibility' => 'public'])->assertSessionHas('error', 'This clip is currently restricted by moderation and cannot be published.');
        $originalResolvedAt = $resolved->resolved_at;
        $originalReason = $resolved->moderator_note;
        $this->actingAs($admin)->post(route('admin.moderation.restore', $report), ['restore_reason' => 'restriction removed'])->assertSessionHasNoErrors();
        $restored = $report->fresh();
        self::assertSame('active', $clip->fresh()->moderation_status);
        self::assertSame('public', $clip->fresh()->visibility);
        self::assertNotNull($restored->restored_at);
        self::assertSame($originalReason, $restored->moderator_note);
        self::assertTrue($originalResolvedAt->equalTo($restored->resolved_at));
        self::assertSame(2, AuditLog::where('target_id', $report->id)->count());
    }

    public function test_structured_audit_failure_rolls_back_material_state(): void
    {
        $admin = $this->user(['role' => 'admin']);
        $owner = $this->user();
        $reporter = $this->user();
        $clip = $this->clip($owner);
        $report = $this->report($reporter, $clip);
        AuditLog::creating(fn () => throw new RuntimeException('forced audit failure'));
        try {
            $this->actingAs($admin)->post(route('admin.moderation.hide', $report), ['moderator_note' => 'confirmed violation']);
        } catch (RuntimeException) {
        }
        self::assertSame('pending', $report->fresh()->status);
        self::assertSame('active', $clip->fresh()->moderation_status);
        self::assertSame(0, AuditLog::count());
    }

    // FPM-POOL-01 Plan B (T2-T4): hiding a clip takes its files off the public disk.

    public function test_hide_moves_every_file_to_private_and_restore_brings_live_files_back(): void
    {
        [$admin, $owner, $clip, $report] = $this->hideFixture();
        $audio = $this->mediaFor($clip, 'public', 'audio/h1.mp3', 'song_audio');
        $cover = $this->mediaFor($clip, 'public', 'covers/h1.png', 'cover_image');
        $retired = $this->mediaFor($clip, 'media_private', 'covers/h1-old.png', 'cover_image', 'retired');

        $this->actingAs($admin)->post(route('admin.moderation.hide', $report), ['moderator_note' => 'confirmed violation'])->assertSessionHasNoErrors();

        foreach ([$audio, $cover] as $asset) {
            self::assertSame('media_private', $asset->fresh()->storage_disk);
            self::assertSame('ready', $asset->fresh()->lifecycle_status);
            Storage::disk('public')->assertMissing($asset->storage_key);
            Storage::disk('media_private')->assertExists($asset->storage_key);
            self::assertSame(hash('sha256', 'synthetic-media-content'), $asset->fresh()->checksum_sha256);
        }
        self::assertSame('retired', $retired->fresh()->lifecycle_status);
        self::assertSame('hidden', $clip->fresh()->moderation_status);
        self::assertSame([], Storage::disk('public')->allFiles());

        $this->actingAs($admin)->post(route('admin.moderation.restore', $report), ['restore_reason' => 'restriction removed'])->assertSessionHasNoErrors();

        foreach ([$audio, $cover] as $asset) {
            self::assertSame('public', $asset->fresh()->storage_disk);
            Storage::disk('public')->assertExists($asset->storage_key);
            Storage::disk('media_private')->assertMissing($asset->storage_key);
        }
        self::assertSame('media_private', $retired->fresh()->storage_disk, 'a retired version never returns to the public disk');
        self::assertSame('retired', $retired->fresh()->lifecycle_status);
        self::assertSame('active', $clip->fresh()->moderation_status);
    }

    public function test_restore_leaves_a_clip_that_is_private_by_the_owners_choice_private(): void
    {
        [$admin, $owner, $clip, $report] = $this->hideFixture();
        $asset = $this->mediaFor($clip, 'public', 'audio/h2.mp3', 'song_audio');
        $this->actingAs($admin)->post(route('admin.moderation.hide', $report), ['moderator_note' => 'confirmed violation'])->assertSessionHasNoErrors();
        $clip->forceFill(['visibility' => 'private'])->save();

        $this->actingAs($admin)->post(route('admin.moderation.restore', $report), ['restore_reason' => 'restriction removed'])->assertSessionHasNoErrors();

        self::assertSame('active', $clip->fresh()->moderation_status);
        self::assertSame('media_private', $asset->fresh()->storage_disk);
        Storage::disk('public')->assertMissing('audio/h2.mp3');
        Storage::disk('media_private')->assertExists('audio/h2.mp3');
    }

    public function test_a_failed_file_move_rolls_the_hide_back_and_shows_an_error(): void
    {
        [$admin, $owner, $clip, $report] = $this->hideFixture();
        $first = $this->mediaFor($clip, 'public', 'audio/h3-a.mp3', 'song_audio');
        $second = $this->mediaFor($clip, 'public', 'covers/h3-b.png', 'cover_image');
        // A different file already sits at the second destination, so that move cannot be verified.
        Storage::disk('media_private')->put('covers/h3-b.png', 'a different file');

        $this->actingAs($admin)->post(route('admin.moderation.hide', $report), ['moderator_note' => 'confirmed violation'])
            ->assertSessionHas('error');

        self::assertSame('active', $clip->fresh()->moderation_status);
        self::assertSame('pending', $report->fresh()->status);
        self::assertSame(0, AuditLog::count());
        foreach ([$first, $second] as $asset) {
            self::assertSame('public', $asset->fresh()->storage_disk);
            Storage::disk('public')->assertExists($asset->storage_key);
        }
        Storage::disk('media_private')->assertMissing('audio/h3-a.mp3', 'the copy made before the failure is removed');
        self::assertSame('a different file', Storage::disk('media_private')->get('covers/h3-b.png'));
    }

    public function test_a_clip_whose_file_is_already_missing_can_still_be_hidden(): void
    {
        [$admin, $owner, $clip, $report] = $this->hideFixture();
        $present = $this->mediaFor($clip, 'public', 'audio/h4-a.mp3', 'song_audio');
        $gone = $this->mediaFor($clip, 'public', 'covers/h4-gone.png', 'cover_image');
        Storage::disk('public')->delete('covers/h4-gone.png');

        $this->actingAs($admin)->post(route('admin.moderation.hide', $report), ['moderator_note' => 'confirmed violation'])->assertSessionHasNoErrors();

        self::assertSame('hidden', $clip->fresh()->moderation_status);
        self::assertSame('media_private', $present->fresh()->storage_disk);
        self::assertSame('public', $gone->fresh()->storage_disk, 'nothing exists to serve or move');
    }

    public function test_a_private_clip_can_be_hidden_without_touching_its_files(): void
    {
        $admin = $this->user(['role' => 'admin']);
        $clip = $this->clip($this->user(), ['visibility' => 'private']);
        $report = $this->report($this->user(), $clip);
        $asset = $this->mediaFor($clip, 'media_private', 'audio/h5.mp3', 'song_audio');

        $this->actingAs($admin)->post(route('admin.moderation.hide', $report), ['moderator_note' => 'confirmed violation'])->assertSessionHasNoErrors();

        self::assertSame('hidden', $clip->fresh()->moderation_status);
        self::assertSame('media_private', $asset->fresh()->storage_disk);
    }

    public function test_a_failed_cleanup_of_the_old_public_copy_keeps_the_hide_and_warns_the_admin(): void
    {
        [$admin, $owner, $clip, $report] = $this->hideFixture();
        $asset = $this->mediaFor($clip, 'public', 'audio/h6.mp3', 'song_audio');
        // A read-only folder: the verified private copy is made, but the old public copy cannot be removed.
        $folder = dirname(Storage::disk('public')->path('audio/h6.mp3'));
        chmod($folder, 0555);
        try {
            $response = $this->actingAs($admin)->post(route('admin.moderation.hide', $report), ['moderator_note' => 'confirmed violation']);
        } finally {
            chmod($folder, 0755);
        }

        $response->assertSessionHas('success')->assertSessionHas('warning');
        self::assertStringContainsString('do not treat the clip as fully hidden', session('warning'));
        self::assertSame('hidden', $clip->fresh()->moderation_status);
        self::assertSame('media_private', $asset->fresh()->storage_disk);
        Storage::disk('public')->assertExists('audio/h6.mp3');
        $this->get(route('admin.moderation.reports'))->assertOk()->assertSee('do not treat the clip as fully hidden');
    }

    /** @return array{0: User, 1: User, 2: Clip, 3: ClipReport} */
    private function hideFixture(): array
    {
        $admin = $this->user(['role' => 'admin']);
        $owner = $this->user();
        $clip = $this->clip($owner);

        return [$admin, $owner, $clip, $this->report($this->user(), $clip)];
    }

    private function mediaFor(Clip $clip, string $disk, string $key, string $type, string $lifecycle = 'ready'): MediaAsset
    {
        Storage::disk($disk)->put($key, 'synthetic-media-content');

        return MediaAsset::create([
            'clip_id' => $clip->id, 'user_id' => $clip->user_id, 'type' => $type, 'storage_disk' => $disk, 'storage_key' => $key,
            'lifecycle_status' => $lifecycle, 'is_primary' => $lifecycle === 'ready', 'is_temp' => false,
        ]);
    }

    private function user(array $overrides = []): User
    {
        return User::create($overrides + ['name' => 'User '.Str::random(5), 'email' => Str::uuid().'@example.test', 'password' => 'secret-password', 'role' => 'user', 'is_active' => true]);
    }

    private function clip(User $owner, array $overrides = []): Clip
    {
        return Clip::create($overrides + ['user_id' => $owner->id, 'title' => 'Safe target', 'language' => 'en', 'script_direction' => 'ltr', 'status' => 'ready', 'visibility' => 'public', 'slug' => (string) Str::uuid(), 'allow_download' => true, 'moderation_status' => 'active']);
    }

    private function report(User $reporter, Clip $clip): ClipReport
    {
        return ClipReport::create(['reporter_user_id' => $reporter->id, 'reported_clip_id' => $clip->id, 'reason' => 'spam', 'status' => 'pending', 'open_dedupe_key' => hash('sha256', $reporter->id.'|'.$clip->id)]);
    }

    private function schema(): void
    {
        Schema::create('users', fn (Blueprint $t) => $this->userSchema($t));
        Schema::create('clips', fn (Blueprint $t) => $this->clipSchema($t));
        Schema::create('clip_reports', fn (Blueprint $t) => $this->reportSchema($t));
        // Hide/restore now re-places a clip's media files, so the real media_assets table must exist.
        Schema::create('media_assets', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('clip_id');
            $t->uuid('user_id')->nullable();
            $t->string('type')->default('cover_image');
            $t->string('storage_disk')->default('public');
            $t->string('storage_key');
            $t->string('cdn_url')->nullable();
            $t->string('lifecycle_status')->default('ready');
            $t->string('deletion_error')->nullable();
            $t->unsignedBigInteger('file_size_bytes')->default(0);
            $t->string('checksum_sha256', 64)->nullable();
            $t->boolean('is_primary')->default(false);
            $t->boolean('is_temp')->default(false);
            $t->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->uuid('actor_id')->nullable();
            $t->string('actor_type');
            $t->string('action');
            $t->string('target_type')->nullable();
            $t->uuid('target_id')->nullable();
            $t->json('before')->nullable();
            $t->json('after')->nullable();
            $t->string('ip_address')->nullable();
            $t->string('user_agent')->nullable();
            $t->timestamp('created_at');
        });
    }

    private function userSchema(Blueprint $t): void
    {
        $t->uuid('id')->primary();
        $t->string('name');
        $t->string('email')->unique();
        $t->string('password');
        $t->string('role')->default('user');
        $t->boolean('is_active')->default(true);
        $t->string('preferred_language')->default('en');
        $t->string('locale')->default('en');
        $t->integer('credit_balance')->default(0);
        $t->timestamp('email_verified_at')->nullable();
        $t->rememberToken();
        $t->timestamps();
    }

    private function clipSchema(Blueprint $t): void
    {
        $t->uuid('id')->primary();
        $t->uuid('user_id');
        $t->string('title');
        $t->text('lyrics_input')->nullable();
        $t->string('language');
        $t->string('script_direction');
        $t->string('status');
        $t->string('visibility');
        $t->json('ai_metadata')->nullable();
        $t->string('cover_image_key')->nullable();
        $t->string('slug')->unique();
        $t->boolean('allow_download')->default(true);
        $t->boolean('lyrics_public')->default(false);
        $t->string('moderation_status')->default('active');
        $t->uuid('moderation_report_id')->nullable();
        $t->uuid('moderated_by_admin_id')->nullable();
        $t->string('moderation_reason', 1000)->nullable();
        $t->timestamp('moderated_at')->nullable();
        $t->timestamps();
    }

    private function reportSchema(Blueprint $t): void
    {
        $t->uuid('id')->primary();
        $t->uuid('reporter_user_id');
        $t->uuid('reported_clip_id');
        $t->string('reason');
        $t->text('details')->nullable();
        $t->string('status')->default('pending');
        $t->string('open_dedupe_key', 64)->nullable()->unique();
        $t->uuid('reviewed_by_admin_id')->nullable();
        $t->timestamp('reviewed_at')->nullable();
        $t->uuid('resolved_by_admin_id')->nullable();
        $t->timestamp('resolved_at')->nullable();
        $t->string('decision')->nullable();
        $t->text('moderator_note')->nullable();
        $t->uuid('restored_by_admin_id')->nullable();
        $t->timestamp('restored_at')->nullable();
        $t->string('restore_reason', 1000)->nullable();
        $t->timestamps();
    }
}
