<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\Admin\UserController;
use App\Jobs\GenerateSongJob;
use App\Models\AuditLog;
use App\Models\Clip;
use App\Models\CreditReservation;
use App\Models\CreditTransaction;
use App\Models\GenerationJob;
use App\Models\PaymentOrder;
use App\Models\User;
use App\Services\CreditService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AdminUserInvestigationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        self::assertSame('sqlite', config('database.default'));
        self::assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::dropAllTables();
        $this->createSchema();
        (require database_path('migrations/2026_12_22_010000_add_song_language_to_users.php'))->up();
        (require database_path('migrations/2026_12_12_033000_add_country_and_languages_to_users.php'))->up();
    }

    public function test_index_preserves_search_columns_view_and_adds_working_filters_and_counts(): void
    {
        $admin = $this->user('admin', 'Owner Admin', true, true);
        $active = $this->user('user', 'Verified Active', true, true);
        $inactive = $this->user('user', 'Unverified Inactive', false, false);
        $this->clip($active, 'Ready Clip', 'ready');
        $this->clip($active, 'Failed Clip', 'failed');
        $this->clip($inactive, 'Other Failed', 'failed');

        $this->actingAs($admin)->get(route('admin.users.index'))
            ->assertOk()
            ->assertSeeInOrder(['Name', 'Country', 'Song language', 'Interface language', 'Credits', 'Paid/Free', 'Joined', 'Last active', 'Role', 'Clips', 'Failed', 'Verification', 'Status'])
            ->assertSeeInOrder(['Verified Active', 'Verified'])
            ->assertSeeInOrder(['Unverified Inactive', 'Unverified']);

        $response = $this->actingAs($admin)->get(route('admin.users.index', ['search' => 'Verified Active']));
        $response->assertOk()
            ->assertSeeText('Verified Active')
            ->assertDontSeeText('Unverified Inactive')
            ->assertSeeInOrder(['Name', 'Country', 'Song language', 'Interface language', 'Credits', 'Paid/Free', 'Joined', 'Last active', 'Role', 'Clips', 'Failed', 'Verification', 'Status'])
            ->assertSee(route('admin.users.show', $active), false)
            ->assertSeeText($active->email)->assertSee('aria-label="Verified"', false)
            ->assertDontSeeText('Open section')->assertSeeText('More columns');
        $listed = $response->viewData('users')->firstWhere('id', $active->id);
        self::assertSame(2, $listed->clips_count);
        self::assertSame(1, $listed->failed_clips_count);

        $this->actingAs($admin)->get(route('admin.users.index', ['status' => 'active']))
            ->assertOk()->assertSeeText('Verified Active')->assertDontSeeText('Unverified Inactive');
        $this->actingAs($admin)->get(route('admin.users.index', ['status' => 'inactive']))
            ->assertOk()->assertSeeText('Unverified Inactive')->assertDontSeeText('Verified Active');
        $this->actingAs($admin)->get(route('admin.users.index', ['verification' => 'verified']))
            ->assertOk()->assertSeeText('Verified Active')->assertDontSeeText('Unverified Inactive');
        $this->actingAs($admin)->get(route('admin.users.index', ['verification' => 'unverified']))
            ->assertOk()->assertSeeText('Unverified Inactive')->assertDontSeeText('Verified Active');

        $this->actingAs($admin)->get(route('admin.users.index', ['status' => 'unknown']))->assertSessionHasErrors('status');
        $this->actingAs($admin)->get(route('admin.users.index', ['verification' => 'unknown']))->assertSessionHasErrors('verification');
    }

    public function test_purchase_filter_and_overview_check_all_orders_and_combine_with_search(): void
    {
        $admin = $this->user('admin', 'Owner', true, true);
        $paid = $this->user('user', 'Buyer One', true, true);
        $free = $this->user('user', 'Buyer Two', true, false);
        $order = fn ($user, $status) => PaymentOrder::create([
            'user_id' => $user->id, 'amount_cents' => 1200, 'currency' => 'usd',
            'status' => $status, 'paid_at' => $status === 'paid' ? now() : null,
        ]);
        $order($paid, 'paid')->forceFill(['created_at' => now()->subDays(3)])->save();
        foreach (range(1, 11) as $index) {
            $order($paid, 'pending');
        }
        $order($free, 'pending');
        $this->actingAs($admin)->get('/admin/users?purchase=paid&search=Buyer')->assertOk()
            ->assertSeeText('Buyer One')->assertDontSeeText('Buyer Two');
        $this->get('/admin/users?purchase=free&search=Buyer&verification=unverified')->assertOk()
            ->assertSeeText('Buyer Two')->assertDontSeeText('Buyer One');
        $this->get(route('admin.users.show', $paid))->assertOk()->assertViewHas('paid', true);
        $this->get(route('admin.users.show', $free))->assertOk()->assertViewHas('paid', false);
    }

    public function test_email_history_is_scoped_to_actual_sends_for_one_user(): void
    {
        $admin = $this->user('admin', 'Owner', true, true);
        $target = $this->user('user', 'Target', true, true);
        Schema::create('email_sends', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('type');
            $table->timestamp('sent_at')->nullable();
        });
        foreach ([[$target, 'first_song', now()], [$target, 'preview', now()],
            [$admin, 'we_miss_you', now()], [$target, 'verify_reminder', null]] as [$user, $type, $at]) {
            DB::table('email_sends')->insert(['id' => Str::uuid(), 'user_id' => $user->id, 'type' => $type, 'sent_at' => $at]);
        }
        $url = route('admin.users.show', [$target, 'section' => 'emails']);
        $this->actingAs($target)->get($url)->assertForbidden();
        $page = $this->actingAs($admin)->get($url)->assertOk()->assertSeeText(__('email_admin.first_song'))
            ->assertDontSee('name="adjustment_id"', false);
        self::assertSame(['first_song'], $page->viewData('emails')->pluck('type')->all());
    }

    public function test_index_pagination_preserves_filters_and_never_hydrates_clips(): void
    {
        $admin = $this->user('admin', 'Owner Admin', true, true);
        foreach (range(1, 31) as $index) {
            $user = $this->user('user', 'Paged '.$index, true, true);
            $this->clip($user, 'Clip '.$index, $index % 2 ? 'ready' : 'failed');
        }

        $clipModels = 0;
        Event::listen('eloquent.retrieved: '.Clip::class, function () use (&$clipModels): void {
            $clipModels++;
        });
        $queries = 0;
        $tracking = true;
        DB::listen(function (QueryExecuted $query) use (&$queries, &$tracking): void {
            if ($tracking) {
                $queries++;
            }
        });
        $response = $this->actingAs($admin)->get(route('admin.users.index', [
            'search' => 'Paged',
            'status' => 'active',
            'verification' => 'verified',
        ]));
        $tracking = false;

        $response->assertOk()->assertSee('search=Paged', false)->assertSee('status=active', false)
            ->assertSee('verification=verified', false)->assertSee('page=2', false);
        self::assertSame(30, $response->viewData('users')->perPage());
        self::assertSame(31, $response->viewData('users')->total());
        self::assertSame(0, $clipModels);
        self::assertSame(3, $queries); // Includes the shared sidebar lookup.
    }

    public function test_detail_renders_current_summary_histories_empty_states_and_only_safe_links(): void
    {
        Queue::fake();
        $admin = $this->user('admin', 'Owner Admin', true, true, 75);
        $clip = $this->clip($admin, 'Investigation Clip', 'ready', 'public', 'investigation-clip');
        $job = $this->job($admin, $clip, 'failed');
        $reservation = CreditReservation::query()->create([
            'id' => (string) Str::uuid(), 'user_id' => $admin->id, 'generation_job_id' => $job->id,
            'amount' => 10, 'status' => 'released', 'expires_at' => now()->addHour(), 'released_at' => now(),
        ]);
        CreditTransaction::query()->create([
            'id' => (string) Str::uuid(), 'user_id' => $admin->id, 'type' => 'debit', 'amount' => 10,
            'reason' => 'song_generation', 'reference_id' => $job->id, 'created_at' => now(),
        ]);
        $payment = PaymentOrder::query()->create([
            'id' => (string) Str::uuid(), 'user_id' => $admin->id, 'amount_cents' => 1299,
            'currency' => 'usd', 'status' => 'paid',
        ]);

        $before = $this->protectedCounts();
        $this->actingAs($admin);
        $open = fn ($section) => $this->get(route('admin.users.show', ['user' => $admin, 'section' => $section]))
            ->assertOk()->assertDontSee('Retry')->assertDontSee('Release Reservation')
            ->assertDontSee('name="adjustment_id"', false)
            ->assertDontSee(route('admin.users.ban', $admin), false)
            ->assertDontSee(route('admin.users.test-account', $admin), false);
        $open('overview')
            ->assertSeeInOrder(['Overview', 'Credits', 'Songs', 'Payments', 'Emails', 'Activity', 'Actions'])->assertDontSee('class="report-menu"', false)
            ->assertSeeInOrder(['Name', 'Owner Admin', 'Email Verification', 'Verified', 'Status', 'Active'])
            ->assertSeeInOrder(['Credit Balance', '75', 'Spendable Balance', '75']);
        $open('songs')->assertSeeText('Investigation Clip')
            ->assertSee(route('admin.clips.index', ['user' => $admin->email]), false)
            ->assertSee(route('studio.show', $clip), false)
            ->assertSee(route('player.show', $clip->slug), false);
        $open('activity')->assertSeeText('GenerateSongJob')
            ->assertSee(route('admin.jobs.index', ['status' => 'failed']), false);
        $open('credits')->assertSeeText('song_generation')->assertSeeText(ucfirst($reservation->status));
        $open('payments')->assertSeeText('$12.99 USD')->assertSee(route('admin.payments.show', $payment), false);
        self::assertSame($before, $this->protectedCounts());
        Queue::assertNothingPushed();

        $empty = $this->user('user', 'Empty Account', true, false);
        $this->actingAs($admin)->get(route('admin.users.show', $empty))->assertOk()->assertSeeText('Unverified');
        $this->get(route('admin.users.show', [$empty, 'section' => 'songs']))->assertOk()->assertSeeText('No clips yet.');
        $this->get(route('admin.users.show', [$empty, 'section' => 'activity']))->assertOk()->assertSeeText('No generation jobs yet.');
        $this->get(route('admin.users.show', [$empty, 'section' => 'credits']))->assertOk()
            ->assertSeeText('No credit transactions yet.')->assertSeeText('No credit reservations yet.');
        $this->get(route('admin.users.show', [$empty, 'section' => 'payments']))->assertOk()->assertSeeText('No payments yet.');
    }

    public function test_detail_clip_history_is_paginated_and_private_studio_link_obeys_existing_policy(): void
    {
        $admin = $this->user('admin', 'Owner Admin', true, true);
        $other = $this->user('user', 'Other User', true, true);
        foreach (range(1, 16) as $index) {
            $this->clip($other, 'Other Clip '.$index, 'ready', 'private', 'other-'.$index);
        }

        $response = $this->actingAs($admin)->get(route('admin.users.show', [$other, 'section' => 'songs']));
        $response->assertOk()->assertSee('clips_page=2', false);
        self::assertSame(15, $response->viewData('clips')->perPage());
        self::assertSame(16, $response->viewData('clips')->total());
        self::assertStringNotContainsString('/studio/', $response->getContent());
        self::assertStringNotContainsString('/player/', $response->getContent());
    }

    public function test_detail_queries_and_clip_hydration_remain_bounded_for_large_histories(): void
    {
        $admin = $this->user('admin', 'Owner Admin', true, true);
        foreach (range(1, 108) as $index) {
            $this->clip($admin, 'Large Clip '.$index, $index % 2 ? 'ready' : 'failed');
        }

        $queries = 0;
        $tracking = true;
        DB::listen(function (QueryExecuted $query) use (&$queries, &$tracking): void {
            if ($tracking) {
                $queries++;
            }
        });
        $clipModels = 0;
        Event::listen('eloquent.retrieved: '.Clip::class, function () use (&$clipModels): void {
            $clipModels++;
        });

        $this->actingAs($admin);
        app(UserController::class)->show($admin)->render();
        $tracking = false;

        self::assertSame(9, $queries); // Includes the shared sidebar lookup.
        self::assertSame(15, $clipModels);
    }

    public function test_existing_ban_and_credit_adjustment_controls_are_unchanged_and_non_admin_is_denied(): void
    {
        Queue::fake();
        $admin = $this->user('admin', 'Owner Admin', true, true);
        $target = $this->user('user', 'Target User', true, true, 20);
        $nonAdmin = $this->user('user', 'Non Admin', true, true);

        $this->actingAs($nonAdmin)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($nonAdmin)->get(route('admin.users.show', $target))->assertForbidden();

        $this->actingAs($admin)->post(route('admin.users.ban', $target))->assertRedirect(route('admin.users.index'));
        self::assertFalse($target->fresh()->is_active);

        $this->actingAs($admin)->post(route('admin.users.credits', $target), [
            'adjustment_id' => (string) Str::uuid(), 'action' => 'add', 'amount' => 5, 'reason' => 'Existing adjustment',
        ])
            ->assertRedirect(route('admin.users.show', $target));
        self::assertSame(25, $target->fresh()->credit_balance);
        self::assertSame(1, CreditTransaction::query()->where('user_id', $target->id)->count());
        Queue::assertNothingPushed();
    }

    public function test_manual_adjustment_add_and_deduct_persist_complete_linked_evidence(): void
    {
        $admin = $this->user('admin', 'Owner Admin', true, true);
        $target = $this->user('user', 'Target User', true, true, 20);

        foreach ([['add', 1, 21], ['deduct', 10, 11], ['add', 10000, 10011]] as [$action, $amount, $after]) {
            $adjustmentId = (string) Str::uuid();
            $this->actingAs($admin)->post(route('admin.users.credits', $target), [
                'adjustment_id' => $adjustmentId,
                'action' => $action,
                'amount' => $amount,
                'reason' => 'Owner approved correction',
            ])->assertSessionHasNoErrors();

            self::assertSame($after, $target->fresh()->credit_balance);
            $transaction = CreditTransaction::query()->findOrFail($adjustmentId);
            self::assertSame('manual_adjust', $transaction->type);
            self::assertSame($action === 'add' ? $amount : -$amount, $transaction->amount);
            self::assertSame($adjustmentId, $transaction->reference_id);
            self::assertSame($target->id, $transaction->user_id);

            $audit = AuditLog::query()->where('action', 'credit.manual_adjustment')->where('target_id', $adjustmentId)->firstOrFail();
            self::assertSame($admin->id, $audit->actor_id);
            self::assertSame('credit_transaction', $audit->target_type);
            self::assertSame($after, $audit->after['balance']);
            self::assertSame($transaction->amount, $audit->after['amount']);
            self::assertSame($target->id, $audit->after['user_id']);
            self::assertSame($adjustmentId, $audit->after['credit_transaction_id']);
        }
    }

    public function test_manual_adjustment_validation_fails_closed(): void
    {
        $admin = $this->user('admin', 'Owner Admin', true, true);
        $target = $this->user('user', 'Target User', true, true, 20);
        $valid = [
            'adjustment_id' => (string) Str::uuid(),
            'action' => 'add',
            'amount' => 1,
            'reason' => 'Valid reason',
        ];
        $invalid = [
            'zero' => ['amount' => 0],
            'negative' => ['amount' => -1],
            'too large' => ['amount' => 10001],
            'malformed' => ['amount' => 'not-a-number'],
            'unsupported action' => ['action' => 'reverse'],
            'blank reason' => ['reason' => ''],
            'whitespace reason' => ['reason' => '   '],
            'short reason' => ['reason' => 'four'],
            'long reason' => ['reason' => str_repeat('x', 201)],
            'invalid token' => ['adjustment_id' => 'predictable'],
        ];

        foreach ($invalid as $changes) {
            $payload = array_replace($valid, $changes, ['adjustment_id' => $changes['adjustment_id'] ?? (string) Str::uuid()]);
            $this->actingAs($admin)->post(route('admin.users.credits', $target), $payload)->assertSessionHasErrors();
        }

        self::assertSame(20, $target->fresh()->credit_balance);
        self::assertSame(0, CreditTransaction::query()->count());
        self::assertSame(0, AuditLog::query()->where('action', 'credit.manual_adjustment')->count());
    }

    public function test_duplicate_token_applies_once_and_different_token_applies_again(): void
    {
        $admin = $this->user('admin', 'Owner Admin', true, true);
        $target = $this->user('user', 'Target User', true, true, 20);
        $payload = [
            'adjustment_id' => (string) Str::uuid(), 'action' => 'add', 'amount' => 5, 'reason' => 'Owner correction',
        ];

        $this->actingAs($admin)->post(route('admin.users.credits', $target), $payload)->assertSessionHas('success', 'Credits adjusted.');
        $this->actingAs($admin)->post(route('admin.users.credits', $target), $payload)->assertSessionHas('success', 'This credit adjustment was already applied.');
        self::assertSame(25, $target->fresh()->credit_balance);
        self::assertSame(1, CreditTransaction::query()->count());
        self::assertSame(1, AuditLog::query()->where('action', 'credit.manual_adjustment')->count());
        self::assertSame(1, AuditLog::query()->count());

        $payload['adjustment_id'] = (string) Str::uuid();
        $this->actingAs($admin)->post(route('admin.users.credits', $target), $payload)->assertSessionHasNoErrors();
        self::assertSame(30, $target->fresh()->credit_balance);
        self::assertSame(2, CreditTransaction::query()->count());
        self::assertSame(2, AuditLog::query()->where('action', 'credit.manual_adjustment')->count());
        self::assertSame(2, AuditLog::query()->count());
    }

    public function test_non_admin_and_inactive_admin_cannot_adjust_credits(): void
    {
        $target = $this->user('user', 'Target User', true, true, 20);
        $payload = [
            'adjustment_id' => (string) Str::uuid(), 'action' => 'add', 'amount' => 5, 'reason' => 'Owner correction',
        ];

        $this->actingAs($this->user('user', 'Non Admin', true, true))->post(route('admin.users.credits', $target), $payload)->assertForbidden();
        $this->actingAs($this->user('admin', 'Inactive Admin', false, true))->post(route('admin.users.credits', $target), $payload)->assertRedirect();
        self::assertSame(20, $target->fresh()->credit_balance);
        self::assertSame(0, CreditTransaction::query()->count());
    }

    public function test_financial_operation_rolls_back_when_audit_persistence_fails(): void
    {
        $admin = $this->user('admin', 'Owner Admin', true, true);
        $target = $this->user('user', 'Target User', true, true, 20);
        Schema::drop('audit_logs');

        try {
            app(CreditService::class)->manualAdminAdjust(
                $target, 'add', 5, 'Owner correction', $admin->id, (string) Str::uuid()
            );
            self::fail('Missing audit persistence did not fail the transaction.');
        } catch (\Throwable) {
            self::assertSame(20, $target->fresh()->credit_balance);
            self::assertSame(0, CreditTransaction::query()->count());
        }
    }

    public function test_manual_adjustment_history_renders_bounded_complete_evidence(): void
    {
        $admin = $this->user('admin', 'Owner Admin', true, true);
        $target = $this->user('user', 'Target User', true, true, 20);
        app(CreditService::class)->manualAdminAdjust(
            $target, 'deduct', 5, 'Owner correction', $admin->id, (string) Str::uuid()
        );

        $this->actingAs($admin)->get(route('admin.users.show', [$target, 'section' => 'actions']))->assertOk()
            ->assertSee('name="adjustment_id"', false)
            ->assertSeeText('Add credits')
            ->assertSeeText('Deduct credits')->assertSee('confirmCreditAdjustment', false);
        $response = $this->get(route('admin.users.show', [$target, 'section' => 'credits']));
        $response->assertOk()->assertSeeText('Owner correction')
            ->assertSeeText('20 → 15')
            ->assertSeeText('Owner Admin');
        self::assertCount(1, $response->viewData('creditTransactions'));
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('preferred_language')->default('en');
            $table->string('role')->default('user');
            $table->boolean('is_active')->default(true);
            $table->integer('credit_balance')->default(0);
            $table->rememberToken();
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_14_010000_create_music_lab_songs_table.php'))->up();
        Schema::create('clips', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('title')->nullable();
            $table->string('language')->default('en');
            $table->string('status');
            $table->string('visibility');
            $table->string('moderation_status')->default('active');
            $table->string('slug')->nullable();
            $table->timestamps();
        });
        Schema::create('generation_jobs', function (Blueprint $table): void {
            $table->uuid('parent_generation_job_id')->nullable();
            $table->timestamp('audio_saved_at')->nullable();
            $table->unsignedInteger('cover_sequence')->nullable();
            $table->string('progress_stage')->nullable();
            $table->text('retry_request')->nullable();
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('clip_id')->nullable();
            $table->string('job_class');
            $table->string('status');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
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
        Schema::create('credit_reservations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('generation_job_id');
            $table->integer('amount');
            $table->string('status');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('committed_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
        });
        Schema::create('payment_orders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->integer('amount_cents');
            $table->string('currency');
            $table->string('status');
            $table->timestamp('paid_at')->nullable();
            $table->string('refund_status')->nullable();
            $table->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('actor_id')->nullable();
            $table->string('actor_type');
            $table->string('action');
            $table->string('target_type')->nullable();
            $table->uuid('target_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }


    public function test_preview_send_and_duplicate_delivery_are_scoped_and_idempotent(): void
    {
        (require database_path('migrations/2026_12_12_050000_create_reminders.php'))->up();
        Queue::fake();
        \Illuminate\Support\Facades\Mail::fake();
        $admin = $this->user('admin', 'Private Staff', true, true);
        $user = $this->user('user', 'Reader', true, true, 7);
        $url = fn ($action) => route('admin.users.'.$action, $user);
        $data = ['subject' => 'سلام', 'body' => 'ستړی مه شې <script>test</script>', 'amount' => 4, 'reason' => 'Test correction'];
        $this->actingAs($user)->get($url('write'))->assertForbidden();
        $this->post($url('preview'), $data)->assertForbidden();
        $this->post($url('send'), [])->assertForbidden();
        $this->actingAs($admin)->get($url('write'))->assertOk()->assertSee('dir="auto"', false);
        $this->post($url('preview'), ['subject'=>"line\nbreak", 'body'=>'x', 'amount'=>3])->assertSessionHasErrors(['subject','reason']);
        $preview = $this->post($url('preview'), $data)->assertOk()->assertSee($data['body'])->assertSee($user->email);
        if ($directory = getenv('SHRANG_WIZARD_BROWSER_DIR')) {
            file_put_contents($directory.'/compose.html', $this->get($url('write'))->getContent());
            file_put_contents($directory.'/preview.html', $preview->getContent());
        }
        $this->assertDatabaseCount('email_sends', 0);
        Queue::assertNothingPushed();
        self::assertSame(7, $user->fresh()->credit_balance);
        $payload = ['preview' => $preview->viewData('token')];
        $this->post(route('admin.users.send', $admin), $payload)->assertForbidden();
        $this->post($url('send'), ['preview'=>'invalid'])->assertStatus(422);
        for ($i = 0; $i < 2; $i++) {
            $this->post($url('send'), $payload + ['amount'=>500])->assertRedirect();
        }
        $this->assertDatabaseCount('email_sends', 1);
        $this->assertDatabaseCount('credit_transactions', 1);
        self::assertSame(11, $user->fresh()->credit_balance);
        Queue::assertPushed(\App\Jobs\SendUserEmail::class, 1);
        $job = Queue::pushed(\App\Jobs\SendUserEmail::class)->first();
        $job->handle();
        $job->handle();
        \Illuminate\Support\Facades\Mail::assertSentCount(1);
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\ShrangTransactionalMail::class, function ($mail) use ($user, $data) {
            self::assertStringContainsString(e($data['body']), $mail->render());
            self::assertStringNotContainsString('Private Staff', $mail->render());
            return $mail->hasTo($user->email) && $mail->hasReplyTo('support@shrang.com') && $mail->subjectLine === $data['subject'];
        });
        $this->get($url('show').'?section=emails')->assertOk()->assertSee($data['body'])->assertSee('4 credits added');
        self::assertSame('sent', AuditLog::findOrFail($job->auditId)->after['status']);
    }

    public function test_manual_mail_failure_and_late_suppression_never_resend(): void
    {
        (require database_path('migrations/2026_12_12_050000_create_reminders.php'))->up();
        Queue::fake();
        \Illuminate\Support\Facades\Mail::fake();
        $admin = $this->user('admin', 'Owner', true, true);
        $user = $this->user('user', 'Reader', true, true);
        $this->actingAs($admin);
        foreach (['failed','blocked'] as $status) {
            $preview = $this->post(route('admin.users.preview', $user), ['subject'=>'Hello', 'body'=>'Test'])->assertOk();
            $this->post(route('admin.users.send', $user), ['preview'=>$preview->viewData('token')])->assertRedirect();
            $job = Queue::pushed(\App\Jobs\SendUserEmail::class)->last();
            if ($status === 'failed') {
                $job->failed(new \RuntimeException);
            } else {
                DB::table('email_sends')->where('id', AuditLog::findOrFail($job->auditId)->after['send_id'])->update(['bounced_at'=>now()]);
            }
            $job->handle();
            self::assertSame($status, AuditLog::findOrFail($job->auditId)->after['status']);
        }
        $this->get(route('admin.users.write', $user))->assertSee(__('admin_email.blocked'))->assertDontSee('name="subject"', false);
        $this->get(route('admin.users.show', [$user,'section'=>'emails']))->assertSee(__('admin_email.failed'))->assertSee(__('admin_email.bounced'));
        \Illuminate\Support\Facades\Mail::assertNothingSent();
        $this->assertDatabaseCount('credit_transactions', 0);
    }
    private function user(string $role, string $name, bool $active, bool $verified, int $credits = 0): User
    {
        $user = User::query()->create([
            'id' => (string) Str::uuid(), 'name' => $name, 'email' => Str::slug($name).Str::random(5).'@example.test',
            'password' => 'not-used', 'preferred_language' => 'en', 'role' => $role,
            'is_active' => $active, 'credit_balance' => $credits,
        ]);
        $user->forceFill(['email_verified_at' => $verified ? now() : null])->save();

        return $user;
    }

    private function clip(User $user, string $title, string $status, string $visibility = 'private', ?string $slug = null): Clip
    {
        return Clip::query()->create([
            'id' => (string) Str::uuid(), 'user_id' => $user->id, 'title' => $title,
            'status' => $status, 'visibility' => $visibility, 'slug' => $slug,
        ]);
    }

    private function job(User $user, Clip $clip, string $status): GenerationJob
    {
        return GenerationJob::query()->create([
            'id' => (string) Str::uuid(), 'user_id' => $user->id, 'clip_id' => $clip->id,
            'job_class' => GenerateSongJob::class, 'status' => $status, 'attempts' => 2,
            'started_at' => now()->subMinute(), 'completed_at' => now(),
        ]);
    }

    private function protectedCounts(): array
    {
        return [
            Clip::query()->count(), GenerationJob::query()->count(), CreditTransaction::query()->count(),
            CreditReservation::query()->count(), PaymentOrder::query()->count(),
        ];
    }
}
