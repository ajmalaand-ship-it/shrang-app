<?php

namespace Tests\Feature;

use App\Mail\ShrangTransactionalMail;
use App\Models\GenerationJob;
use App\Models\User;
use App\Services\OwnerAlertMonitor;
use App\Services\OwnerAlertState;
use App\Services\OwnerStorageSignal;
use App\Services\StaleGenerationResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

/** TMP-FULL-01 Fix 5: owner alerts warn earlier and name the disk items and the stuck job. */
final class OwnerAlertDetailTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    private const DISK_BYTES = 4187593113;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rebuildIsolatedMediaSchema();
        Schema::table('generation_jobs', function (Blueprint $t) {
            $t->timestamp('started_at')->nullable();
            $t->json('request_metadata')->nullable();
            $t->integer('credits_reserved')->default(0);
            $t->integer('credits_charged')->nullable();
            $t->string('provider_job_id')->nullable();
        });
        (require base_path('database/migrations/2026_05_24_134033_create_ai_usage_logs_table.php'))->up();
        $this->app->instance(OwnerAlertState::class, new OwnerAlertState(storage_path('framework/testing/owner-alerts-'.Str::uuid())));
        foreach (['public', 'media_private', 'media_temp'] as $disk) {
            config(['filesystems.disks.'.$disk.'.root' => storage_path()]);
        }
        $this->app->instance(OwnerStorageSignal::class, new class extends OwnerStorageSignal
        {
            protected function space(string $path): ?array
            {
                return [1000, 900];
            }
        });
        config(['logging.default' => 'null']);
        Mail::fake();
        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email' => 'owner@example.test']);
        $this->travelTo(Carbon::parse('2026-09-28 23:52:00', 'UTC'));
    }

    private function monitor(array $changes = []): array
    {
        return app(OwnerAlertMonitor::class)->run(array_replace([
            'checked_at' => time(), 'worker' => true, 'redis' => true, 'backup' => 'ok', 'site' => true,
            'disks' => [$this->disk('/tmp', 22), $this->disk('/', 6)],
        ], $changes));
    }

    private function disk(string $mount, int $percent, array $items = [], bool $complete = true): array
    {
        return ['mount' => $mount, 'percent' => $percent, 'used' => intdiv(self::DISK_BYTES * $percent, 100), 'size' => self::DISK_BYTES,
            'items' => $items, 'complete' => $complete, 'scanned_at' => time()];
    }

    private function items(): array
    {
        return [
            ['path' => '/tmp/flutter_tools.ab12', 'bytes' => 2147483648, 'owner' => 'shelf'],
            ['path' => '/tmp/temurin17.tar.gz', 'bytes' => 199229440, 'owner' => 'ajmalaand'],
            ['path' => '/tmp/systemd-private-demo', 'bytes' => 52428800, 'owner' => 'root'],
            ['path' => '/tmp/build-cache', 'bytes' => 10485760, 'owner' => 'shrang'],
            ['path' => '/tmp/session.dat', 'bytes' => 4096, 'owner' => '1007'],
            ['path' => '/tmp/sixth-item', 'bytes' => 1, 'owner' => 'root'],
        ];
    }

    private function job(string $status, string $class, int $minutesAgo, array $extra = []): array
    {
        $at = now()->subMinutes($minutesAgo);
        $job = array_replace(['id' => (string) Str::uuid(), 'user_id' => $this->admin->id, 'clip_id' => (string) Str::uuid(), 'status' => $status,
            'job_class' => $class, 'started_at' => $status === 'running' ? $at : null, 'created_at' => $at, 'updated_at' => $at], $extra);
        DB::table('generation_jobs')->insert($job);

        return $job;
    }

    private function lastHtml(): string
    {
        $html = '';
        Mail::assertSent(ShrangTransactionalMail::class, function ($mail) use (&$html) {
            $html = $mail->render();

            return true;
        });

        return $html;
    }

    public function test_disks_below_the_warning_level_send_nothing(): void
    {
        $this->assertSame([], $this->monitor(['disks' => [$this->disk('/tmp', 79, $this->items()), $this->disk('/', 79)]])['areas']);
        Mail::assertNothingSent();
    }

    public function test_eighty_percent_sends_a_warning_naming_the_five_largest_items(): void
    {
        $result = $this->monitor(['disks' => [$this->disk('/tmp', 80, $this->items()), $this->disk('/', 6)]]);
        $this->assertSame(['storage'], $result['areas']);
        $this->assertTrue($result['sent']);
        $html = $this->lastHtml();
        foreach (['<strong>Storage</strong>', '/tmp is 80% full (3.1 GB of 3.9 GB)', 'Warning level (80%)', 'Largest items in /tmp:',
            '/tmp/flutter_tools.ab12 — 2.0 GB — owner shelf', '/tmp/temurin17.tar.gz — 190.0 MB — owner ajmalaand',
            '/tmp/systemd-private-demo — 50.0 MB — owner root', '/tmp/build-cache — 10.0 MB — owner shrang', '/tmp/session.dat — 4.0 KB — owner 1007'] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
        foreach (['/tmp/sixth-item', 'critical)', 'incomplete'] as $absent) {
            $this->assertStringNotContainsString($absent, $html);
        }
    }

    public function test_ninety_percent_sends_a_critical_alert_inside_the_warning_cooldown(): void
    {
        $this->assertTrue($this->monitor(['disks' => [$this->disk('/tmp', 85, $this->items())]])['sent']);
        $result = $this->monitor(['disks' => [$this->disk('/tmp', 92, $this->items())]]);
        $this->assertSame(['storage_critical'], $result['areas']);
        $this->assertTrue($result['sent']);
        $html = $this->lastHtml();
        $this->assertStringContainsString('<strong>Storage (critical)</strong>: /tmp is 92% full', $html);
        $this->assertStringContainsString('/tmp/flutter_tools.ab12 — 2.0 GB — owner shelf', $html);
        $this->assertFalse($this->monitor(['disks' => [$this->disk('/tmp', 92, $this->items())]])['sent']);
        Mail::assertSentCount(2);
        $this->travel(6)->hours();
        $this->assertTrue($this->monitor(['disks' => [$this->disk('/tmp', 92, $this->items())]])['sent']);
        Mail::assertSentCount(3);
    }

    public function test_each_disk_is_reported_at_its_own_level_and_says_when_the_listing_is_incomplete(): void
    {
        $result = $this->monitor(['disks' => [$this->disk('/tmp', 95), $this->disk('/', 82, $this->items(), false)]]);
        $this->assertEqualsCanonicalizing(['storage', 'storage_critical'], $result['areas']);
        $html = $this->lastHtml();
        $this->assertStringContainsString('<strong>Storage (critical)</strong>: /tmp is 95% full', $html);
        $this->assertStringContainsString('Largest items are not available for this disk.', $html);
        $this->assertStringContainsString('<strong>Storage</strong>: / is 82% full', $html);
        $this->assertStringContainsString('The size listing ran out of time, so these sizes are incomplete.', $html);
    }

    public function test_missing_stale_or_malformed_observer_disks_fall_back_to_the_application_check_of_tmp_by_name(): void
    {
        $this->app->instance(OwnerStorageSignal::class, $signal = new class extends OwnerStorageSignal
        {
            public array $space = [];

            public array $asked = [];

            protected function space(string $path): ?array
            {
                $this->asked[] = $path;

                return $this->space[$path] ?? [1000, 900];
            }
        });
        $signal->space['/tmp'] = [1000, 201];
        $this->assertSame([], $this->monitor(['disks' => null])['areas']);
        $this->assertContains('/tmp', $signal->asked);
        $signal->space['/tmp'] = [1000, 200];
        $this->assertSame(['storage'], $this->monitor(['disks' => 'broken'])['areas']);
        $this->assertStringContainsString('The disk holding /tmp is 80% full', $this->lastHtml());
        $signal->space['/tmp'] = [1000, 100];
        $this->assertSame(['storage_critical'], $this->monitor(['disks' => [['mount' => '/etc', 'percent' => 1, 'used' => 1, 'size' => 1]]])['areas']);
        $html = $this->lastHtml();
        $this->assertStringContainsString('The disk holding /tmp is 90% full', $html);
        $this->assertStringContainsString('Largest items are not available because the server observer did not report this disk.', $html);
        $signal->space['/tmp'] = [1000, 900];
        $this->assertSame(['runtime'], $this->monitor(['checked_at' => time() - 601, 'disks' => [$this->disk('/tmp', 99)]])['areas']);
    }

    public function test_queue_alert_names_the_running_job_and_its_auto_resolve_time(): void
    {
        $job = $this->job('running', 'App\\Jobs\\GenerateBedMusicJob', 41);
        $result = $this->monitor();
        $this->assertSame(['queue'], $result['areas']);
        $html = $this->lastHtml();
        // Last activity 23:11:00 + 600 s job timeout + 30 s + 60 min grace.
        foreach (['1 generation job is stuck.', 'GenerateBedMusicJob job '.$job['id'].', running for 41 min, clip '.$job['clip_id'].'.',
            'Auto-resolve is due about 2026-09-29 00:21 UTC if its safety checks pass.', 'No action is needed'] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
        $this->assertDatabaseHas('generation_jobs', ['id' => $job['id'], 'status' => 'running']);
    }

    public function test_queue_alert_names_the_pending_job_and_its_auto_resolve_time(): void
    {
        $job = $this->job('pending', 'App\\Jobs\\GenerateSongJob', 45);
        $this->assertSame(['queue'], $this->monitor()['areas']);
        $html = $this->lastHtml();
        $this->assertStringContainsString('GenerateSongJob job '.$job['id'].', pending for 45 min, clip '.$job['clip_id'].'.', $html);
        $this->assertStringContainsString('Auto-resolve is due about 2026-09-29 01:07 UTC if its safety checks pass.', $html);
    }

    public function test_queue_alert_says_when_a_job_will_not_auto_resolve(): void
    {
        $provider = $this->job('running', 'App\\Jobs\\GenerateReelJob', 200, ['provider_job_id' => 'synthetic-provider-reference']);
        $unknown = $this->job('pending', 'App\\Jobs\\SomeOtherJob', 300, ['clip_id' => null]);
        $this->assertSame(['queue'], $this->monitor()['areas']);
        $html = $this->lastHtml();
        $this->assertStringContainsString('2 generation jobs are stuck.', $html);
        $this->assertStringContainsString('SomeOtherJob job '.$unknown['id'].', pending for 5 h 0 min, clip none. It will not auto-resolve; manual review needed.', $html);
        $this->assertStringContainsString('GenerateReelJob job '.$provider['id'].', running for 3 h 20 min, clip '.$provider['clip_id'].'. It will not auto-resolve; manual review needed.', $html);
        $this->assertStringNotContainsString('synthetic-provider-reference', $html);
    }

    public function test_job_past_its_auto_resolve_time_alerts_under_its_own_cooldown(): void
    {
        $job = $this->job('running', 'App\\Jobs\\GenerateBedMusicJob', 40);
        $this->assertSame(['queue'], $this->monitor()['areas']);
        Mail::assertSentCount(1);
        // Due 70.5 minutes after last activity; within the ten-minute margin it is still only "due".
        $this->travel(39)->minutes();
        $result = $this->monitor();
        $this->assertSame(['queue'], $result['areas']);
        $this->assertFalse($result['sent']);
        $this->travel(11)->minutes();
        $result = $this->monitor();
        $this->assertSame(['queue_unresolved'], $result['areas']);
        $this->assertTrue($result['sent']);
        Mail::assertSentCount(2);
        $html = $this->lastHtml();
        $this->assertStringContainsString('<strong>Queue (not auto-resolved)</strong>: 1 generation job is stuck and auto-resolve did not clear it.', $html);
        $this->assertStringContainsString('GenerateBedMusicJob job '.$job['id'].', running for 1 h 30 min, clip '.$job['clip_id'].'.', $html);
        $this->assertStringContainsString('Auto-resolve was due 2026-09-29 00:22 UTC and did not clear it', $html);
        $this->assertFalse($this->monitor()['sent']);
        Mail::assertSentCount(2);
        $this->assertDatabaseHas('generation_jobs', ['id' => $job['id'], 'status' => 'running']);
    }

    public function test_only_the_three_oldest_stuck_jobs_are_listed(): void
    {
        $jobs = [];
        foreach ([50, 90, 70, 60, 80] as $minutes) {
            $jobs[$minutes] = $this->job('pending', 'App\\Jobs\\GenerateSongJob', $minutes);
        }
        $this->monitor();
        $html = $this->lastHtml();
        $this->assertStringContainsString('5 generation jobs are stuck. The 3 oldest are listed.', $html);
        foreach ([90, 80, 70] as $minutes) {
            $this->assertStringContainsString($jobs[$minutes]['id'], $html);
        }
        foreach ([60, 50] as $minutes) {
            $this->assertStringNotContainsString($jobs[$minutes]['id'], $html);
        }
        $this->assertLessThan(strpos($html, $jobs[80]['id']), strpos($html, $jobs[90]['id']));
    }

    public function test_queue_alert_says_whether_the_worker_or_redis_is_down(): void
    {
        $this->monitor(['redis' => false]);
        $html = $this->lastHtml();
        $this->assertStringContainsString('<strong>Queue</strong>: The queue service (Redis) is not running.', $html);
        $this->assertStringNotContainsString('generation worker', $html);
        $this->travel(6)->hours();
        $this->monitor(['worker' => false, 'redis' => false]);
        $this->assertStringContainsString('The generation worker and the queue service (Redis) are not running.', $this->lastHtml());
        $this->travel(6)->hours();
        $job = $this->job('pending', 'App\\Jobs\\GenerateSongJob', 31);
        $this->monitor(['worker' => false]);
        $html = $this->lastHtml();
        $this->assertStringContainsString('<strong>Queue</strong>: The generation worker is not running.', $html);
        $this->assertStringContainsString($job['id'], $html);
    }

    public function test_alert_email_carries_no_private_data(): void
    {
        $user = User::factory()->create(['email' => 'private-user@example.test', 'name' => 'PRIVATE NAME']);
        $clip = (string) Str::uuid();
        DB::table('clips')->insert(['id' => $clip, 'user_id' => $user->id, 'title' => 'PRIVATE TITLE', 'lyrics_input' => 'PRIVATE LYRICS LINE', 'created_at' => now(), 'updated_at' => now()]);
        $token = str_repeat('A1b2', 10);
        $this->job('running', 'App\\Jobs\\GenerateSongJob', 50, ['user_id' => $user->id, 'clip_id' => $clip, 'error_message' => 'SECRET-TOKEN-VALUE', 'progress_message' => 'PRIVATE PROGRESS']);
        $this->job('pending', 'App\\Jobs\\<b>PRIVATE CLASS</b>', 50, ['user_id' => $user->id, 'clip_id' => 'PRIVATE-CLIP-REFERENCE']);
        $result = $this->monitor(['worker' => false, 'disks' => [$this->disk('/tmp', 97, [
            ['path' => '/tmp/backup for leaked.person@example.test', 'bytes' => 5000000, 'owner' => 'PRIVATE owner@example.test'],
            ['path' => "/tmp/line\nbreak<b>markup</b>", 'bytes' => 4000000, 'owner' => 'shelf'],
            ['path' => "/tmp/bad\xFFbyte", 'bytes' => 3500000, 'owner' => 'root'],
            ['path' => '/tmp/key.'.$token, 'bytes' => 3000000, 'owner' => 'root', 'content' => 'PRIVATE CONTENT'],
            ['path' => '/tmp/commandlinetools-linux-11076708_latest.zip', 'bytes' => 2500000, 'owner' => 'ajmalaand'],
        ])]]);
        $this->assertEqualsCanonicalizing(['queue', 'storage_critical'], $result['areas']);
        $html = $this->lastHtml();
        foreach (['private-user@example.test', 'owner@example.test', 'leaked.person', 'PRIVATE', 'SECRET-TOKEN-VALUE', $token, '<b>', "line\nbreak", $user->id, $this->admin->id] as $private) {
            $this->assertStringNotContainsString($private, $html);
        }
        foreach (['/tmp/backup for [redacted] — 4.8 MB — owner unknown', '/tmp/line?break', '/tmp/key.[redacted]', '/tmp/commandlinetools-linux-11076708_latest.zip — 2.4 MB — owner ajmalaand', '[unreadable name]', 'Unknown job', 'clip none', 'GenerateSongJob job', 'clip '.$clip] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
        $lines = app(OwnerStorageSignal::class)->collect([$this->disk('/tmp', 85, [['path' => '/tmp/'.str_repeat('long-name ', 40), 'bytes' => 1, 'owner' => 'root']])])['storage'];
        $this->assertSame(120, mb_strlen(explode(' — ', $lines[2])[0]));
    }

    public function test_auto_resolve_time_matches_the_resolver_rule(): void
    {
        $resolver = app(StaleGenerationResolver::class);
        $model = fn (array $attributes): GenerationJob => (new GenerationJob)->forceFill($attributes);
        $at = now()->copy();
        $running = $model(['status' => 'running', 'job_class' => 'App\\Jobs\\GenerateBedMusicJob', 'started_at' => $at, 'created_at' => $at, 'updated_at' => $at]);
        $pending = $model(['status' => 'pending', 'job_class' => 'App\\Jobs\\GenerateCoverImageJob', 'created_at' => $at, 'updated_at' => $at]);
        foreach ([[$running, 'overdue_generation_abandoned', 600 + 30 + 3600], [$pending, 'lost_pending_generation', 7200]] as [$job, $reason, $seconds]) {
            $due = $resolver->resolvableAt($job);
            $this->assertSame($at->getTimestamp() + $seconds, $due->getTimestamp());
            $this->travelTo($due->copy()->subSecond());
            $this->assertNull($resolver->reasonFor($job));
            $this->travelTo($due->copy());
            $this->assertSame($reason, $resolver->reasonFor($job));
            $this->travelTo($at);
        }
        foreach ([
            ['status' => 'running', 'job_class' => 'App\\Jobs\\GenerateBedMusicJob', 'started_at' => $at, 'created_at' => $at, 'updated_at' => $at, 'provider_job_id' => 'synthetic'],
            ['status' => 'running', 'job_class' => 'App\\Jobs\\GenerateBedMusicJob', 'created_at' => $at, 'updated_at' => $at],
            ['status' => 'pending', 'job_class' => 'App\\Jobs\\SomeOtherJob', 'created_at' => $at, 'updated_at' => $at],
            ['status' => 'failed', 'job_class' => 'App\\Jobs\\GenerateBedMusicJob', 'started_at' => $at, 'created_at' => $at, 'updated_at' => $at],
        ] as $attributes) {
            $this->assertNull($resolver->resolvableAt($model($attributes)));
        }
    }
}
