<?php

namespace Tests\Feature;

use App\Mail\ShrangTransactionalMail;
use App\Models\User;
use App\Services\OwnerAlertMonitor;
use App\Services\OwnerAlertRecipient;
use App\Services\OwnerAlertState;
use App\Services\ScheduleHealth;
use Illuminate\Console\Scheduling\Schedule;
use App\Services\OwnerFailureSignals;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

final class OwnerAlertsTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    private User $admin;

    private string $stateDirectory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rebuildIsolatedMediaSchema();
        Schema::table('generation_jobs', function (Blueprint $t) {
            $t->timestamp('started_at')->nullable();
            $t->json('request_metadata')->nullable();
            $t->string('provider_job_id')->nullable();
            $t->integer('credits_reserved')->default(0);
            $t->integer('credits_charged')->nullable();
        });
        (require base_path('database/migrations/2026_05_24_134033_create_ai_usage_logs_table.php'))->up();
        (require base_path('database/migrations/2026_05_24_133600_create_credit_reservations_table.php'))->up();
        $this->stateDirectory = storage_path('framework/testing/owner-alerts-'.Str::uuid());
        $this->app->instance(OwnerAlertState::class, new OwnerAlertState($this->stateDirectory));
        foreach (['public', 'media_private', 'media_temp'] as $disk) {
            config(['filesystems.disks.'.$disk.'.root' => storage_path()]);
        }
        $this->app->instance(\App\Services\OwnerStorageSignal::class, new class extends \App\Services\OwnerStorageSignal
        {
            protected function space(string $path): ?array
            {
                return [1000, 900];
            }
        });
        config(['logging.default' => 'null']);
        Mail::fake();
        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email' => 'owner@example.test']);
    }

    private function healthy(): array
    {
        return ['checked_at' => time(), 'worker' => true, 'redis' => true, 'backup' => 'ok', 'site' => true];
    }

    private function monitor(array $changes = []): array
    {
        return app(OwnerAlertMonitor::class)->run(array_replace($this->healthy(), $changes));
    }

    private function usage(string $status, string $code = '', string $provider = 'gemini'): void
    {
        DB::table('ai_usage_logs')->insert(['id' => (string) Str::uuid(), 'provider' => $provider, 'capability' => 'cover', 'status' => $status, 'error_code' => $code, 'created_at' => now()]);
    }

    private function failedJob(string $code, array $meta = []): void
    {
        DB::table('generation_jobs')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $this->admin->id, 'job_class' => \App\Jobs\GenerateSongJob::class,
            'status' => 'failed', 'error_message' => $code, 'completed_at' => now(),
            'request_metadata' => json_encode($meta), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_missing_pages_and_wrong_methods_in_every_language_do_not_alert(): void
    {
        config(['app.debug' => false]);
        $languages = array_keys(config('interface.locales'));
        self::assertCount(13, $languages);
        foreach ($languages as $language) {
            DB::table('admin_settings')->updateOrInsert(['key' => 'interface_language_'.$language], ['value' => '1', 'cast' => 'bool']);
            $prefix = $language === 'en' ? '' : '/'.$language;
            $this->get($prefix.'/esta-pagina-no-existe')->assertNotFound()
                ->assertSee(__('ui.http_errors.not_found', [], $language))
                ->assertSee('href="'.url($prefix ?: '/').'"', false)
                ->assertSee(__('Home', [], $language));
            foreach (['/pricing/start/'.Str::uuid(), '/help/credits-and-payments/credit-costs/helpful'] as $path) {
                $this->get($prefix.$path)->assertStatus(405)->assertHeader('Allow', 'POST');
            }
        }
        Mail::assertNothingSent();
    }

    public function test_server_errors_have_a_private_rolling_hourly_alert_per_page(): void
    {
        config(['app.debug' => false]);
        $fail = static fn () => throw new \RuntimeException('Undefined array key "secret-value" password=private-value');
        \Illuminate\Support\Facades\Route::get('/broken/{token}', $fail);
        \Illuminate\Support\Facades\Route::get('/admin/broken', $fail);
        $this->freezeTime();
        $first = $this->get('/broken/private-token?password=private-query')->assertStatus(500);
        $this->travel(59)->minutes();
        $second = $this->get('/broken/another-token')->assertStatus(500);
        self::assertSame($first->getContent(), $second->getContent());
        Mail::assertSentCount(1);
        Mail::assertSent(ShrangTransactionalMail::class, function ($mail) {
            $content = json_encode($mail->templateData, JSON_UNESCAPED_SLASHES);
            self::assertStringContainsString('/broken/{token}', $content);
            self::assertStringContainsString('RuntimeException', $content);
            self::assertStringContainsString('Undefined array key', $content);
            self::assertStringContainsString(' UTC', $content);
            self::assertStringNotContainsString('private-', $content);
            self::assertStringNotContainsString('secret-value', $content);

            return $mail->hasTo($this->admin->email);
        });
        $this->get('/admin/broken')->assertStatus(500);
        $this->get('/missing-page-check')->assertNotFound();
        Mail::assertSentCount(2);
        $this->travel(1)->minutes();
        $this->get('/broken/again')->assertStatus(500);
        Mail::assertSentCount(3);
    }

    public function test_healthy_operation_sends_nothing(): void
    {
        $this->assertSame([], $this->monitor()['areas']);
        Mail::assertNothingSent();
    }

    public function test_bonus_spike_uses_existing_owner_monitor_and_six_hour_cooldown(): void
    {
        DB::table('admin_settings')->insert(['key' => 'signup_bonus_alert_floor', 'value' => '2', 'cast' => 'int', 'label' => 'Synthetic floor']);
        for ($i = 0; $i < 3; $i++) {
            DB::table('signup_bonus_decisions')->insert(['outcome' => 'granted', 'created_at' => now()]);
        }
        $first = $this->monitor();
        $this->assertContains('signup_bonus', $first['areas']);
        $this->assertTrue($first['sent']);
        $this->assertFalse($this->monitor()['sent']);
        Mail::assertSentCount(1);
        $this->travel(6)->hours();
        $this->assertTrue($this->monitor()['sent']);
        Mail::assertSentCount(2);
    }

    public function test_worker_failure_sends_one_simple_owner_alert_and_cools_down(): void
    {
        $this->assertTrue($this->monitor(['worker' => false])['sent']);
        $this->assertFalse($this->monitor(['worker' => false])['sent']);
        Mail::assertSentCount(1);
        Mail::assertSent(ShrangTransactionalMail::class, function ($mail) {
            $this->assertTrue($mail->hasTo('owner@example.test'));
            $this->assertSame('Shrang needs attention', $mail->subjectLine);
            $html = $mail->render();
            $this->assertStringContainsString('generation worker', $html);
            $this->assertStringContainsString('UTC', $html);

            return true;
        });
        $this->travel(6)->hours();
        $this->assertTrue($this->monitor(['worker' => false])['sent']);
        Mail::assertSentCount(2);
    }

    public function test_multiple_areas_are_bundled_and_new_area_is_not_suppressed(): void
    {
        $this->monitor(['worker' => false, 'backup' => 'failed']);
        Mail::assertSentCount(1);
        $this->monitor(['worker' => false, 'backup' => 'failed', 'site' => false]);
        Mail::assertSentCount(2);
        $this->monitor(['worker' => false, 'backup' => 'failed', 'site' => false]);
        Mail::assertSentCount(2);
    }

    public function test_simulated_backup_failure_alerts_and_recovery_does_not_spam(): void
    {
        $this->assertContains('backup', $this->monitor(['backup' => 'failed'])['areas']);
        $this->monitor();
        $this->monitor(['backup' => 'failed']);
        Mail::assertSentCount(1);
    }

    public function test_new_timeout_alerts_once_and_ordinary_rejections_do_not_alert(): void
    {
        $this->usage('timeout', 'timeout');
        $this->failedJob('timeout');
        for ($i = 0; $i < 5; $i++) {
            $this->usage('error', 'provider_rejected');
            $this->failedJob('provider_rejected');
        }
        $this->assertContains('generation_new_timeout', $this->monitor()['areas']);
        $this->monitor();
        Mail::assertSentCount(1);
    }

    public function test_attempt_only_errors_and_tagged_experiments_do_not_alert(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->usage('error', 'provider_unavailable');
            $this->failedJob('timeout', ['source' => \App\Services\GenerationOutcome::EXPERIMENT]);
        }
        $this->assertNotContains('generation_recent', $this->monitor()['areas']);
        Mail::assertNothingSent();
    }

    public function test_three_real_errors_alert_at_low_failure_ratio_and_old_incidents_do_not_alert(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->failedJob('timeout');
        }
        for ($i = 0; $i < 4; $i++) {
            $this->usage('success');
        }
        $this->assertContains('generation_recent', $this->monitor()['areas']);
        Mail::assertSentCount(1);
        $this->travel(16)->minutes();
        $this->monitor();
        Mail::assertSentCount(1);
    }

    public function test_pending_attention_threshold_is_reused_without_changing_job(): void
    {
        $id = (string) Str::uuid();
        DB::table('generation_jobs')->insert(['id' => $id, 'user_id' => $this->admin->id, 'status' => 'pending', 'created_at' => now()->subMinutes(29), 'updated_at' => now()]);
        $this->monitor();
        Mail::assertNothingSent();
        $this->travel(1)->minutes();
        $this->assertContains('queue', $this->monitor()['areas']);
        $this->assertDatabaseHas('generation_jobs', ['id' => $id, 'status' => 'pending']);
    }

    public function test_storage_and_unavailable_database_are_reported_using_last_known_email(): void
    {
        app(OwnerAlertRecipient::class)->save('saved-owner@example.test');
        config(['filesystems.disks.media_private.root' => '/nonexistent-synthetic-owner-alert-disk']);
        Schema::drop('admin_settings');
        Schema::drop('generation_jobs');
        $result = $this->monitor();
        $this->assertContains('storage', $result['areas']);
        $this->assertContains('runtime', $result['areas']);
        Mail::assertSent(ShrangTransactionalMail::class, fn ($mail) => $mail->hasTo('saved-owner@example.test'));
    }

    public function test_cache_outage_does_not_disable_local_cooldown(): void
    {
        Cache::shouldReceive('put')->andThrow(new \RuntimeException('PRIVATE-CACHE-SECRET'));
        $this->monitor();
        $this->monitor();
        Mail::assertSentCount(1);
    }

    public function test_stale_os_snapshot_reports_monitoring_uncertainty(): void
    {
        $result = $this->monitor(['checked_at' => time() - 601]);
        $this->assertSame(['runtime'], $result['areas']);
        Mail::assertSentCount(1);
    }

    public function test_report_only_and_safe_test_message(): void
    {
        $result = app(OwnerAlertMonitor::class)->run(array_replace($this->healthy(), ['backup' => 'failed']), true);
        $this->assertContains('backup', $result['areas']);
        Mail::assertNothingSent();
        app(OwnerAlertMonitor::class)->run([], false, true);
        app(OwnerAlertMonitor::class)->run([], false, true);
        Mail::assertSentCount(1);
    }

    public function test_overlapping_monitor_cannot_send_twice(): void
    {
        $state = app(OwnerAlertState::class);
        $state->locked(function () {
            $other = new OwnerAlertState($this->stateDirectory);
            $monitor = new OwnerAlertMonitor($other, app(OwnerAlertRecipient::class), app(OwnerFailureSignals::class));
            $this->assertTrue($monitor->run(array_replace($this->healthy(), ['worker' => false]))['busy']);
        });
        Mail::assertNothingSent();
        $this->monitor(['worker' => false]);
        Mail::assertSentCount(1);
    }

    public function test_mail_failure_retains_cooldown_and_does_not_expose_exception(): void
    {
        Mail::swap(\Mockery::mock()->shouldReceive('send')->twice()->andThrow(new \RuntimeException('SECRET-TRANSPORT'))->getMock());
        try {
            $this->monitor(['worker' => false]);
            $this->fail('Expected delivery failure');
        } catch (\RuntimeException $e) {
            $this->assertStringNotContainsString('SECRET-TRANSPORT', $e->getMessage());
        }
        $this->assertFalse($this->monitor(['worker' => false])['sent']);
    }

    public function test_admin_setting_defaults_updates_and_rejects_invalid_email(): void
    {
        $this->actingAs($this->admin)->get(route('admin.settings.index'))->assertOk()->assertSee('Owner Alert Email')->assertSee('owner@example.test');
        $this->actingAs($this->admin)->post(route('admin.settings.update'), ['key' => 'owner_alert_email', 'value' => 'new-owner@example.test'])->assertRedirect(route('admin.settings.index'));
        $this->assertDatabaseHas('admin_settings', ['key' => 'owner_alert_email', 'value' => 'new-owner@example.test', 'is_public' => false]);
        $this->monitor(['worker' => false]);
        Mail::assertSent(ShrangTransactionalMail::class, fn ($mail) => $mail->hasTo('new-owner@example.test'));
        $this->actingAs($this->admin)->post(route('admin.settings.update'), ['key' => 'owner_alert_email', 'value' => "bad\r\nBcc:other@example.test"])->assertSessionHasErrors('value');
        $this->assertDatabaseHas('admin_settings', ['key' => 'owner_alert_email', 'value' => 'new-owner@example.test']);
    }

    public function test_non_admin_cannot_change_email_and_multiple_admins_are_not_guessed(): void
    {
        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $response = $this->actingAs($user)->post(route('admin.settings.update'), ['key' => 'owner_alert_email', 'value' => 'other@example.test']);
        $this->assertSame(403, $response->getStatusCode());
        $this->assertDatabaseMissing('admin_settings', ['key' => 'owner_alert_email']);
        User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->assertNull(app(OwnerAlertRecipient::class)->current());
        $this->artisan('owner:monitor --initialize')->assertFailed();
        Mail::assertNothingSent();
    }

    public function test_running_threshold_and_repeated_rate_limits_are_observations_only(): void
    {
        $id = (string) Str::uuid();
        DB::table('generation_jobs')->insert(['id' => $id, 'user_id' => $this->admin->id, 'status' => 'running', 'job_class' => 'App\\Jobs\\GenerateSongJob', 'started_at' => now()->subMinutes(34), 'created_at' => now()->subMinutes(34), 'updated_at' => now()]);
        $this->monitor();
        Mail::assertNothingSent();
        $this->travel(1)->minutes();
        for ($i = 0; $i < 3; $i++) {
            $this->usage('error', 'provider_rate_limited');
        }
        $result = $this->monitor();
        $this->assertContains('queue', $result['areas']);
        $this->assertNotContains('provider', $result['areas']);
        $this->assertDatabaseHas('generation_jobs', ['id' => $id, 'status' => 'running']);
        Mail::assertSentCount(1);
    }

    public function test_raw_provider_log_attempts_do_not_alert(): void
    {
        $path = storage_path('framework/testing/synthetic-provider-'.Str::uuid().'.log');
        config(['logging.default' => 'single', 'logging.channels.single.path' => $path]);
        $line = '['.now()->format('Y-m-d H:i:s').'] production.ERROR: Gemini31 cover error {"http_status":503}';
        file_put_contents($path, str_repeat($line."\n", 5));
        $this->assertNotContains('provider', $this->monitor()['areas']);
        Mail::assertNothingSent();
    }

    public function test_provider_log_ordinary_errors_and_old_entries_do_not_alert(): void
    {
        $path = storage_path('framework/testing/synthetic-provider-'.Str::uuid().'.log');
        config(['logging.default' => 'single', 'logging.channels.single.path' => $path]);
        $line = '['.now()->format('Y-m-d H:i:s').'] production.ERROR: Gemini31 cover error {"http_status":400}';
        $old = '['.now()->subMinutes(16)->format('Y-m-d H:i:s').'] production.ERROR: LyriaProvider developer error {"status":503}';
        file_put_contents($path, str_repeat($line."\n".$old."\n", 6));
        $this->monitor();
        Mail::assertNothingSent();
    }

    public function test_initialization_saves_unique_admin_without_sending(): void
    {
        $this->artisan('owner:monitor --initialize')->assertSuccessful();
        $this->assertDatabaseHas('admin_settings', ['key' => 'owner_alert_email', 'value' => 'owner@example.test']);
        Mail::assertNothingSent();
    }

    public function test_adjustment_failure_missed_slot_and_recovery_use_the_existing_watchdog(): void
    {
        $this->travelTo(now()->startOfDay()->setTime(3, 39));
        $name = ScheduleHealth::ADJUSTMENTS;
        $state = app(OwnerAlertState::class);
        $state->write('stripe-adjustments.json', ['activated_at' => now()->timestamp]);
        $health = app(ScheduleHealth::class);
        $schedule = app(Schedule::class);
        $event = collect($schedule->events())->first(fn ($e) => ScheduleHealth::name($e) === $name);
        $http = new Schedule('UTC');
        $this->assertArrayNotHasKey('schedule-'.$name, $health->issues($http, dashboard: true));
        $this->assertArrayHasKey('schedule-'.$name, $health->issues($http));
        if (! $event) {
            $this->assertArrayHasKey('schedule-'.$name, $health->issues($schedule));
            config(['services.stripe.adjustments_since' => 1797120000]);
            // Keep route-local variables from overwriting the operation under test.
            (static function () { require base_path('routes/console.php'); })();
            $event = collect($schedule->events())->sole(fn ($e) => ScheduleHealth::name($e) === $name);
        }
        $this->assertSame('40 3 * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame([], $health->issues($schedule));
        $this->travel(1)->minute();
        $event->finish(app(), 1);
        $this->assertStringContainsString('failed', $health->issues($http, dashboard: true)['schedule-'.$name]);
        $this->assertStringContainsString('failed', $health->issues($schedule)['schedule-'.$name]);
        $this->artisan('scheduler:watch')->assertSuccessful();
        $this->artisan('scheduler:watch')->assertSuccessful();
        Mail::assertSentCount(1);
        $this->travel(1)->minute();
        $event->finish(app(), 0);
        $this->assertArrayNotHasKey('schedule-'.$name, $health->issues($schedule));
        $this->travel(1)->day();
        $this->travel(10)->minutes();
        $this->assertStringContainsString('Missed', $health->issues($schedule)['schedule-'.$name]);
        $this->assertStringContainsString('Missed', $health->issues($http, dashboard: true)['schedule-'.$name]);
        $this->artisan('scheduler:watch')->assertSuccessful();
        Mail::assertSentCount(2);
        $this->assertCount(2, Mail::sent(ShrangTransactionalMail::class, fn ($mail) => str_contains($mail->render(), $name)));
        $event->finish(app(), 0);
        $this->assertArrayNotHasKey('schedule-'.$name, $health->issues($schedule));
    }

    public function test_all_scheduled_operations_are_covered_and_a_later_run_cannot_mask_a_miss(): void
    {
        $schedule = app(\Illuminate\Console\Scheduling\Schedule::class);
        $health = app(\App\Services\ScheduleHealth::class);
        $names = collect($schedule->events())->map(fn ($event) => $health::name($event))->filter();
        $this->assertCount(12, $names->unique());
        $this->assertSame(1, $names->filter(fn ($name) => $name === 'music:prepare')->count());
        $this->assertNull($health::name($schedule->command('unapproved:task')));
        $this->travelTo(now()->startOfDay()->setTime(7, 59));
        $this->assertSame([], $health->issues($schedule));
        $this->travel(1)->minute();
        foreach ($names as $name) {
            if ($name !== 'reminders:monitor') {
                $health->completed($name);
            }
        }
        $this->travel(1)->minute();
        $health->completed('reminders:monitor');
        $this->travel(9)->minutes();
        $this->assertSame(['schedule-media:cleanup-temp', 'schedule-reminders:monitor'], array_keys($health->issues($schedule)));
        $this->artisan('scheduler:watch')->assertSuccessful();
        $this->artisan('scheduler:watch')->assertSuccessful();
        Mail::assertSentCount(1);
        $this->travel(1)->day();
        $this->assertCount(12, $health->issues($schedule));
    }
}
