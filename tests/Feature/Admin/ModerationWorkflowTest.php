<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Clip;
use App\Models\ClipReport;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

final class ModerationWorkflowTest extends TestCase
{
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
        $this->actingAs($user)->get(route('admin.moderation.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.moderation.index', ['status' => 'pending', 'reason' => 'spam', 'search' => substr($clip->id, 0, 8)]))->assertOk()->assertSee('Moderation')->assertDontSee('storage/');
        DB::table('clips')->where('id', $clip->id)->delete();
        DB::table('users')->where('id', $user->id)->delete();
        $this->actingAs($admin)->get(route('admin.moderation.index'))->assertOk()->assertSee('Content unavailable')->assertSee('User unavailable');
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
