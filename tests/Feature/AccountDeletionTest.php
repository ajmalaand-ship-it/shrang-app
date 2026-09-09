<?php

namespace Tests\Feature;

use App\Actions\AdjustPurchasedCreditsAction;
use App\Http\Controllers\BaselineAccountController;
use App\Http\Middleware\DeletionAwareSession;
use App\Models\AccountDeletion;
use App\Models\Clip;
use App\Models\CreditReservation;
use App\Models\CreditTransaction;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Models\PaymentOrder;
use App\Models\SocialIdentity;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\AccountDeletionMedia;
use App\Services\AccountDeletionService;
use App\Services\AccountQueueGuard;
use App\Services\BaselineMediaStorageService;
use App\Services\CreditService;
use App\Services\DeletedAccountEvidence;
use App\Services\GoogleIdentityService;
use App\Services\PaymentService;
use App\Services\UploadedMediaService;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    private const MIGRATION = 'database/migrations/2026_09_08_080000_support_safe_account_deletion.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        Http::preventStrayRequests();
        Notification::fake();
        Queue::fake();
        config(['queue.default' => 'sync', 'logging.default' => 'null']);
        $this->baselineSchema();
        (require base_path(self::MIGRATION))->up();
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
        foreach (['public', 'media_private', 'media_temp'] as $disk) {
            Storage::fake($disk);
        }
    }

    public function test_account_page_renders_shrang_deletion_confirmation(): void
    {
        $response = $this->actingAs($this->user())->get('/account')->assertOk();
        foreach (['Delete your account?', 'Your account, clips and personal media will be permanently deleted.',
            'Some records may be retained where required for payment or security history.', 'This cannot be undone.',
            'Delete My Account', 'Cancel', 'role="dialog"', 'aria-modal="true"', 'id="account-delete-form"',
            'id="account-delete-password" autocomplete="current-password" required', 'name="_method" value="DELETE"',
            'name="_token"', 'HTMLFormElement.prototype.submit.call(form)'] as $text) {
            $response->assertSee($text, false);
        }
        $this->assertDoesNotMatchRegularExpression('/\\b(?:confirm|alert)\\s*\\(/', $response->getContent());
        $this->assertDatabaseCount('account_deletions', 0);
        // Synthetic isolated fixture for the companion browser interaction test.
        $directory = storage_path('framework/testing');
        if (! is_dir($directory)) mkdir($directory, 0700, true);
        file_put_contents($directory.'/account-confirmation.html', $response->getContent());
    }

    public function test_missing_deletion_password_does_not_start_deletion(): void
    {
        $user = $this->user();
        $this->actingAs($user)->delete('/account', [])->assertSessionHasErrors('password');
        $this->assertNotNull($user->fresh());
        $this->assertDatabaseCount('account_deletions', 0);
    }

    public function test_google_proof_deletes_through_real_backend_without_password(): void
    {
        $user=$this->user();$identity=$user->socialIdentities()->create(['provider'=>'google','provider_subject'=>'synthetic-sub','linked_at'=>now()]);
        $this->actingAs($user)->get('/account');
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->withSession([\App\Services\GoogleDeletionReauthentication::KEY=>['user_id'=>$user->id,'identity_id'=>$identity->id,'session'=>hash('sha256',session()->getId()),'expires_at'=>now()->addMinutes(5)->timestamp]]);
        $response=$this->get('/account')->assertOk()->assertSee('Google Login verified.')->assertSee('Current password (optional after Google verification)');
        file_put_contents(storage_path('framework/testing/account-google-confirmation.html'),$response->getContent());
        $this->delete('/account')->assertRedirect('/')->assertSessionMissing(\App\Services\GoogleDeletionReauthentication::KEY);
        $this->assertNull($user->fresh());$this->assertDatabaseCount('social_identities',0);$this->assertDatabaseCount('account_deletions',1);$this->assertGuest();
    }


    private function assertDeletionReason(string $message): void
    {
        $response = $this->get('/account')->assertOk();
        $dom = new \DOMDocument();
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);
        $nodes = $xpath->query('//*[@id="delete-account"]//*[@id="account-delete-error" and @role="alert"]');
        $this->assertSame(1, $nodes->length);
        $this->assertSame($message, trim($nodes->item(0)->textContent));
        file_put_contents(storage_path('framework/testing/account-deletion-error.html'), $response->getContent());
    }

    public function test_baseline_blocker_validation_is_rendered_in_deletion_section(): void
    {
        $user=$this->user();$clip=$this->clip($user);
        GenerationJob::create(['user_id'=>$user->id,'clip_id'=>$clip->id,'job_class'=>'SyntheticJob','status'=>'pending']);
        if (!class_exists('App\\Http\\Controllers\\G118BaselineController')) {
            $source=(new Process(['git','show','df8a594bf0ce2355ab48f6d1f72a7a177ba98bbb:app/Http/Controllers/AccountController.php'],base_path()))->mustRun()->getOutput();
            eval(str_replace(['<?php','class AccountController'],['','class G118BaselineController'],$source));
        }
        Route::delete('/isolated-baseline-feedback',[\App\Http\Controllers\G118BaselineController::class,'destroy'])->middleware(['web','auth']);
        $this->actingAs($user)->get('/account');
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->from('/account')->delete('/isolated-baseline-feedback',['password'=>'synthetic-password'])->assertRedirect('/account')->assertSessionHasErrors('account');
        $this->assertDeletionReason('Account deletion cannot proceed while work or a payment is still processing. Please try again after it is resolved.');
    }

    public function test_linked_missing_and_expired_proof_render_reverification_reason(): void
    {
        $user=$this->user();$identity=$user->socialIdentities()->create(['provider'=>'google','provider_subject'=>'synthetic-sub','linked_at'=>now()]);
        $this->actingAs($user)->get('/account');
        $this->withCookie(config('session.cookie'),session()->getId());
        foreach ([null, now()->timestamp] as $expiry) {
            if ($expiry !== null) $this->withSession([\App\Services\GoogleDeletionReauthentication::KEY => [
                'user_id'=>$user->id,'identity_id'=>$identity->id,'session'=>hash('sha256',session()->getId()),'expires_at'=>$expiry]]);
            $this->post('/account', ['_method'=>'DELETE','password'=>''])->assertRedirect(route('account').'#delete-account');
            $this->assertDeletionReason('Verify with Google Login again.');
            $this->assertNotNull($user->fresh());$this->assertDatabaseCount('account_deletions',0);
        }
    }

    public function test_wrong_password_is_visible_and_correct_password_deletes_and_revokes_login(): void
    {
        $user=$this->user();$email=$user->email;
        $this->actingAs($user)->post('/account',['_method'=>'DELETE','password'=>'incorrect'])->assertRedirect(route('account').'#delete-account');
        $this->assertDeletionReason('Incorrect password.');
        $this->assertDatabaseCount('account_deletions',0);
        $this->post('/account',['_method'=>'DELETE','password'=>'synthetic-password'])->assertRedirect('/');
        $this->assertGuest();$this->assertNull($user->fresh());
        $this->assertFalse(Auth::attempt(['email'=>$email,'password'=>'synthetic-password']));
    }

    public function test_google_callback_proof_survives_account_get_and_real_final_post(): void
    {
        $user=$this->user();$user->socialIdentities()->create(['provider'=>'google','provider_subject'=>'synthetic-sub','linked_at'=>now()]);
        $this->actingAs($user);
        $provider=Mockery::mock();
        \Laravel\Socialite\Facades\Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
        $provider->shouldReceive('redirectUrl')->andReturnSelf();$provider->shouldReceive('with')->andReturnSelf();
        $provider->shouldReceive('redirect')->once()->andReturnUsing(function(){session()->put('state','synthetic-state');return redirect('https://google.example.test');});
        $provider->shouldReceive('user')->once()->andReturn((new \Laravel\Socialite\Two\User)->map(['id'=>'synthetic-sub']));
        $this->post(route('account.google.verify-deletion'))->assertRedirect('https://google.example.test');
        $this->withCookie(config('session.cookie'),session()->getId());
        $this->get(route('account.google.callback',['state'=>'synthetic-state','code'=>'synthetic']))->assertRedirect(route('account'));
        $proof=session(\App\Services\GoogleDeletionReauthentication::KEY);
        $this->get('/account')->assertOk()->assertSee('Google Login verified.');
        $this->assertSame($proof,session(\App\Services\GoogleDeletionReauthentication::KEY));
        $this->post('/account',['_method'=>'DELETE','password'=>''])->assertRedirect('/')->assertSessionMissing(\App\Services\GoogleDeletionReauthentication::KEY);
        $this->assertGuest();$this->assertNull($user->fresh());
        $this->assertFalse(Auth::attempt(['email'=>$user->email,'password'=>'synthetic-password']));
    }

    public function test_media_failure_restores_account_and_renders_safe_failure(): void
    {
        $user=$this->user();$clip=$this->clip($user);$a=$this->media($user,$clip);$b=$this->media($user,$clip,'two');
        $media=new class extends AccountDeletionMedia {
            private int $moves=0;
            protected function move(string $from,string $to): void {
                if (++$this->moves===2) throw new RuntimeException('Synthetic private failure');
                parent::move($from,$to);
            }
        };
        $this->app->instance(AccountDeletionMedia::class,$media);
        $this->actingAs($user)->post('/account',['_method'=>'DELETE','password'=>'synthetic-password'])->assertRedirect(route('account').'#delete-account');
        $this->assertDeletionReason("We couldn't delete your account right now. Please try again.");
        $this->assertTrue($user->fresh()->is_active);$this->assertSame('public',$clip->fresh()->visibility);
        Storage::disk('public')->assertExists([$a->storage_key,$b->storage_key]);
        $this->assertSame('aborted',AccountDeletion::firstOrFail()->state);
    }

    public function test_preflight_and_unrecognized_validation_failures_render_no_internal_details(): void
    {
        $user=$this->user();$this->actingAs($user);
        $this->mock(AccountDeletionService::class)->shouldReceive('delete')->twice()->andReturnUsing(
            function(){throw new RuntimeException('Synthetic private preflight detail');},
            function(){throw ValidationException::withMessages(['internal'=>'Synthetic private detail']);});
        for($i=0;$i<2;$i++){
            $this->post('/account',['_method'=>'DELETE','password'=>'synthetic-password'])->assertRedirect(route('account').'#delete-account');
            $this->assertDeletionReason("We couldn't delete your account right now. Please try again.");
            $this->assertTrue($user->fresh()->is_active);$this->assertDatabaseCount('account_deletions',0);
        }
    }

    public function test_unavailable_queue_check_renders_safe_failure_without_claiming_processing(): void
    {
        $user=$this->user();config(['queue.default'=>'redis']);
        Redis::shouldReceive('connection')->andThrow(new RuntimeException('Synthetic unavailable backend'));
        $this->actingAs($user)->post('/account',['_method'=>'DELETE','password'=>'synthetic-password'])->assertRedirect(route('account').'#delete-account');
        $this->assertDeletionReason("We couldn't delete your account right now. Please try again.");
        $this->assertDatabaseCount('account_deletions',0);$this->assertNotNull($user->fresh());
    }

    private function baselineSchema(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropAllTables();
        Schema::enableForeignKeyConstraints();
        foreach (glob(database_path('migrations/*.php')) as $file) {
            // Existing MySQL-only enum expansion is irrelevant to this new FK migration on SQLite.
            if (str_ends_with($file, '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php') || str_ends_with($file, basename(self::MIGRATION))) {
                continue;
            }
            (require $file)->up();
        }
    }

    private function user(): User
    {
        return User::factory()->create(['name' => 'Synthetic Private Name', 'email' => 'synthetic-deletion@example.test', 'password' => 'synthetic-password', 'is_active' => true, 'credit_balance' => 17]);
    }

    private function clip(User $user): Clip
    {
        return Clip::create(['user_id' => $user->id, 'title' => 'Synthetic private title', 'lyrics_input' => 'Synthetic private lyrics', 'visibility' => 'public', 'status' => 'ready', 'slug' => (string) Str::uuid()]);
    }

    private function media(User $user, Clip $clip, string $suffix = 'one'): MediaAsset
    {
        $key = 'covers/'.$clip->id.'-'.$suffix.'.png';
        Storage::disk('public')->put($key, 'synthetic inert media '.$suffix);

        return MediaAsset::create(['user_id' => $user->id, 'clip_id' => $clip->id, 'type' => 'cover_image', 'storage_disk' => 'public', 'storage_key' => $key, 'is_primary' => true, 'is_temp' => false, 'lifecycle_status' => 'ready']);
    }

    private function order(User $user, string $status = 'paid', ?string $refund = null): PaymentOrder
    {
        return PaymentOrder::create(['user_id' => $user->id, 'status' => $status, 'refund_status' => $refund, 'stripe_payment_intent_id' => 'pi_synthetic_'.Str::random(12), 'amount_cents' => 1000, 'currency' => 'USD', 'purchased_credits' => 100, 'package_name_snapshot' => 'Standard synthetic package', 'stripe_response' => ['email' => $user->email, 'name' => $user->name, 'lyrics' => 'Synthetic private lyrics'], 'paid_at' => now()]);
    }

    private function service(?AccountDeletionMedia $media = null): AccountDeletionService
    {
        return new AccountDeletionService($media ?? app(AccountDeletionMedia::class), app(AccountQueueGuard::class), app(DeletedAccountEvidence::class));
    }

    public function test_eligible_account_removes_personal_data_and_minimizes_financial_audit_truth(): void
    {
        $user = $this->user();
        $clip = $this->clip($user);
        $asset = $this->media($user, $clip);
        SocialIdentity::create(['user_id' => $user->id, 'provider' => 'google', 'provider_subject' => 'synthetic-subject', 'linked_at' => now()]);
        $order = $this->order($user);
        $job = GenerationJob::create(['user_id' => $user->id, 'clip_id' => $clip->id, 'job_class' => 'SyntheticJob', 'status' => 'done']);
        $txn = CreditTransaction::create(['user_id' => $user->id, 'payment_order_id' => $order->id, 'type' => 'credit', 'amount' => 100, 'reason' => 'Private note '.$user->email, 'reference_id' => $order->id]);
        $reservation = CreditReservation::create(['user_id' => $user->id, 'generation_job_id' => $job->id, 'amount' => 5, 'status' => 'committed', 'expires_at' => now(), 'committed_at' => now()]);
        DB::table('audit_logs')->insert(['actor_type' => 'system', 'action' => 'account.updated', 'target_type' => 'user', 'target_id' => $user->id, 'before' => json_encode(['email' => $user->email]), 'after' => json_encode(['name' => $user->name]), 'created_at' => now()]);
        DB::table('ai_usage_logs')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'generation_job_id' => $job->id, 'provider' => 'synthetic', 'capability' => 'song', 'provider_cost_usd' => 0.01, 'status' => 'success', 'created_at' => now()]);
        DB::table('clip_reports')->insert(['id' => (string) Str::uuid(), 'reporter_user_id' => $user->id, 'reported_clip_id' => $clip->id, 'reason' => 'other', 'details' => 'Synthetic private lyrics', 'status' => 'resolved', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('complete', $this->service()->delete($user));
        foreach (['users', 'clips', 'generation_jobs', 'media_assets', 'social_identities', 'clip_reports'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame([], Storage::disk('media_private')->allFiles());
        $this->assertNull($order->fresh()->user_id);
        $this->assertSame(1000, $order->fresh()->amount_cents);
        $this->assertSame('paid', $order->fresh()->status);
        $this->assertNull($order->fresh()->stripe_response);
        $reference = $order->fresh()->deleted_account_reference;
        $this->assertNotSame($user->id, $reference);
        $this->assertSame($reference, $txn->fresh()->deleted_account_reference);
        $this->assertSame($reference, $reservation->fresh()->deleted_account_reference);
        $this->assertSame('committed', $reservation->fresh()->status);
        $this->assertSame(100, $txn->fresh()->amount);
        $this->assertNull(DB::table('ai_usage_logs')->value('user_id'));
        $this->assertSame('account.updated', DB::table('audit_logs')->value('action'));
        $retained = json_encode([DB::table('payment_orders')->get(), DB::table('credit_transactions')->get(), DB::table('credit_reservations')->get(), DB::table('audit_logs')->get(), DB::table('account_deletions')->get()]);
        foreach ([$user->email, $user->name, 'Synthetic private lyrics'] as $private) {
            $this->assertStringNotContainsString($private, $retained);
        }
        $this->assertSame(['closing_credit_balance' => 17], AccountDeletion::firstOrFail()->manifest);
        $this->assertSame('absent', $this->service()->delete($user));
    }

    public static function blockers(): array
    {
        return [['job', 'pending'], ['job', 'running'], ['clip', 'processing'], ['reservation', 'held'], ['order', 'pending'], ['refund', 'disputed'], ['refund', 'manual_review'], ['refund_intent', 'started'], ['webhook', 'received'], ['reel', 'processing']];
    }

    #[DataProvider('blockers')]
    public function test_active_operation_blocks_before_any_media_change(string $kind, string $state): void
    {
        $user = $this->user();
        $clip = $this->clip($user);
        $asset = $this->media($user, $clip);
        if ($kind === 'job') {
            GenerationJob::create(['user_id' => $user->id, 'clip_id' => $clip->id, 'job_class' => 'SyntheticJob', 'status' => $state]);
        }
        if ($kind === 'clip') {
            $clip->update(['status' => $state]);
        }
        if ($kind === 'reservation') {
            CreditReservation::create(['user_id' => $user->id, 'generation_job_id' => (string) Str::uuid(), 'amount' => 1, 'status' => $state, 'expires_at' => now()->subHour()]);
        }
        if ($kind === 'order') {
            $this->order($user, $state);
        }
        if ($kind === 'refund') {
            $this->order($user, 'paid', $state);
        }
        if ($kind === 'refund_intent') {
            $order = $this->order($user);
            DB::table('audit_logs')->insert(['actor_type' => 'system', 'action' => 'payment.full_refund_request_started', 'target_type' => 'payment_order', 'target_id' => $order->id, 'created_at' => now()]);
        }
        if ($kind === 'webhook') {
            $order = $this->order($user);
            WebhookEvent::forceCreate(['created_at' => now(), 'source' => 'stripe', 'event_type' => 'refund.updated', 'idempotency_key' => 'evt_pending', 'payload' => ['type' => 'refund.updated', 'data' => ['object' => ['payment_intent' => $order->stripe_payment_intent_id]]], 'signature_verified' => true, 'status' => 'received']);
        }
        if ($kind === 'reel') {
            DB::table('reels')->insert(['id' => (string) Str::uuid(), 'clip_id' => $clip->id, 'status' => $state, 'created_at' => now(), 'updated_at' => now()]);
        }
        try {
            $this->service()->delete($user);
            $this->fail('Deletion should block');
        } catch (ValidationException) {
        }
        $this->assertNotNull($user->fresh());
        $this->assertTrue($user->fresh()->is_active);
        $this->assertNull($user->fresh()->deletion_started_at);
        $this->assertSame('public', $clip->fresh()->visibility);
        Storage::disk('public')->assertExists($asset->storage_key);
        $this->assertDatabaseCount('account_deletions', 0);
    }

    #[DataProvider('blockers')]
    public function test_google_authorization_preserves_every_active_operation_blocker(string $kind, string $state): void
    {
        $user = $this->user();
        $clip = $this->clip($user);
        $asset = $this->media($user, $clip);
        if ($kind === 'job') {
            GenerationJob::create(['user_id' => $user->id, 'clip_id' => $clip->id, 'job_class' => 'SyntheticJob', 'status' => $state]);
        }
        if ($kind === 'clip') {
            $clip->update(['status' => $state]);
        }
        if ($kind === 'reservation') {
            CreditReservation::create(['user_id' => $user->id, 'generation_job_id' => (string) Str::uuid(), 'amount' => 1, 'status' => $state, 'expires_at' => now()->subHour()]);
        }
        if ($kind === 'order') {
            $this->order($user, $state);
        }
        if ($kind === 'refund') {
            $this->order($user, 'paid', $state);
        }
        if ($kind === 'refund_intent') {
            $order = $this->order($user);
            DB::table('audit_logs')->insert(['actor_type' => 'system', 'action' => 'payment.full_refund_request_started', 'target_type' => 'payment_order', 'target_id' => $order->id, 'created_at' => now()]);
        }
        if ($kind === 'webhook') {
            $order = $this->order($user);
            WebhookEvent::forceCreate(['created_at' => now(), 'source' => 'stripe', 'event_type' => 'refund.updated', 'idempotency_key' => 'evt_pending', 'payload' => ['type' => 'refund.updated', 'data' => ['object' => ['payment_intent' => $order->stripe_payment_intent_id]]], 'signature_verified' => true, 'status' => 'received']);
        }
        if ($kind === 'reel') {
            DB::table('reels')->insert(['id' => (string) Str::uuid(), 'clip_id' => $clip->id, 'status' => $state, 'created_at' => now(), 'updated_at' => now()]);
        }
        $identity=$user->socialIdentities()->create(['provider'=>'google','provider_subject'=>'synthetic-sub','linked_at'=>now()]);
        $this->actingAs($user)->get('/account');
        $this->withCookie(config('session.cookie'),session()->getId());
        $this->withSession([\App\Services\GoogleDeletionReauthentication::KEY=>['user_id'=>$user->id,'identity_id'=>$identity->id,'session'=>hash('sha256',session()->getId()),'expires_at'=>now()->addMinutes(5)->timestamp]]);
        $proof = session(\App\Services\GoogleDeletionReauthentication::KEY);
        $this->delete('/account', ['password' => ''])->assertSessionHasErrors('account')
            ->assertRedirect(route('account').'#delete-account');
        $this->assertSame($proof, session(\App\Services\GoogleDeletionReauthentication::KEY));
        $this->assertDeletionReason('Work or a payment is still processing. Please try again later.');
        $this->assertNotNull($user->fresh());
        $this->assertTrue($user->fresh()->is_active);
        $this->assertNull($user->fresh()->deletion_started_at);
        $this->assertSame('public', $clip->fresh()->visibility);
        Storage::disk('public')->assertExists($asset->storage_key);
        $this->assertDatabaseCount('account_deletions', 0);
    }

    public static function terminal(): array
    {
        return [['failed', null], ['paid', null], ['refunded', 'refunded'], ['paid', 'dispute_lost'], ['paid', 'dispute_won']];
    }

    #[DataProvider('terminal')]
    public function test_terminal_history_does_not_block(string $status, ?string $refund): void
    {
        $user = $this->user();
        $order = $this->order($user, $status, $refund);
        GenerationJob::create(['user_id' => $user->id, 'job_class' => 'SyntheticJob', 'status' => 'failed']);
        $this->assertSame('complete', $this->service()->delete($user));
        $this->assertSame($status, $order->fresh()->status);
        $this->assertSame($refund, $order->fresh()->refund_status);
    }

    public function test_second_move_failure_restores_first_file_and_account(): void
    {
        $user = $this->user();
        $clip = $this->clip($user);
        $a = $this->media($user, $clip);
        $b = $this->media($user, $clip, 'two');
        $media = new class extends AccountDeletionMedia
        {
            private int $moves = 0;

            protected function move(string $from, string $to): void
            {
                if (++$this->moves === 2) {
                    throw new RuntimeException('Synthetic second move failure');
                } parent::move($from, $to);
            }
        };
        $this->assertSame('recovery_required', $this->service($media)->delete($user));
        Storage::disk('public')->assertExists([$a->storage_key, $b->storage_key]);
        $this->assertTrue($user->fresh()->is_active);
        $this->assertSame('public', $clip->fresh()->visibility);
        $this->assertSame('aborted', AccountDeletion::firstOrFail()->state);
        $this->assertDatabaseCount('media_assets', 2);
        $this->assertSame([], Storage::disk('media_private')->allFiles());
    }

    public function test_database_failure_restores_all_media_and_financial_rows(): void
    {
        $user = $this->user();
        $clip = $this->clip($user);
        $asset = $this->media($user, $clip);
        $order = $this->order($user);
        User::deleting(fn () => throw new RuntimeException('Synthetic database failure'));
        try {
            $this->assertSame('recovery_required', $this->service()->delete($user));
        } finally {
            User::flushEventListeners();
        }
        $this->assertTrue($user->fresh()->is_active);
        $this->assertSame($user->id, $order->fresh()->user_id);
        $this->assertSame('public', $clip->fresh()->visibility);
        Storage::disk('public')->assertExists($asset->storage_key);
    }

    public function test_purge_failure_is_not_completed_and_recovery_is_idempotent(): void
    {
        $user = $this->user();
        $clip = $this->clip($user);
        $this->media($user, $clip);
        $this->media($user, $clip, 'two');
        $media = new class extends AccountDeletionMedia
        {
            private int $removes = 0;

            protected function remove(string $path): void
            {
                if (++$this->removes === 2) {
                    throw new RuntimeException('Synthetic purge failure');
                }parent::remove($path);
            }
        };
        $this->assertSame('recovery_required', $this->service($media)->delete($user));
        $this->assertNull($user->fresh());
        $operation = AccountDeletion::firstOrFail();
        $this->assertSame('purge_required', $operation->state);
        $this->assertCount(1, Storage::disk('media_private')->allFiles());
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame('complete', $this->service()->finish($operation->id));
        $this->assertSame('complete', $this->service()->finish($operation->id));
        $this->assertSame([], Storage::disk('media_private')->allFiles());
    }

    public function test_pending_deletion_blocks_generation_payment_upload_and_google_creation(): void
    {
        $user = $this->user();
        $clip = $this->clip($user);
        $user->forceFill(['deletion_started_at' => now(), 'is_active' => false])->save();
        foreach ([fn () => GenerationJob::create(['user_id' => $user->id, 'job_class' => 'SyntheticJob']), fn () => $this->clip($user), fn () => $this->order($user), fn () => $this->media($user, $clip), fn () => app(GoogleIdentityService::class)->connect($user, 'synthetic-new-subject'), fn () => app(CreditService::class)->checkAndReserve($user, 'song', (string) Str::uuid())] as $action) {
            try {
                $action();
                $this->fail('Write should block');
            } catch (ValidationException|RuntimeException $error) {
                $this->assertNotEmpty($error->getMessage());
            }
        }
        $this->assertDatabaseCount('generation_jobs', 0);
        $this->assertDatabaseCount('payment_orders', 0);
        $this->assertDatabaseCount('social_identities', 0);
        $this->assertDatabaseCount('credit_reservations', 0);
    }

    public function test_forward_fk_change_preserves_rows_and_rollbacks_refuse_financial_loss(): void
    {
        $user = $this->user();
        $order = $this->order($user);
        $this->assertSame('complete', $this->service()->delete($user));
        $this->assertNull($order->fresh()->user_id);
        $this->assertTrue(Schema::hasColumn('payment_orders', 'deleted_account_reference'));
        try {
            (require base_path(self::MIGRATION))->down();
            $this->fail('Unsafe rollback allowed');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('rollback refused', $e->getMessage());
        }
        $this->assertNotNull($order->fresh());
        $this->assertTrue(Schema::hasTable('account_deletions'));
    }

    public function test_late_signed_refund_retains_truth_without_a_live_account_or_pii(): void
    {
        $user = $this->user();
        $order = $this->order($user);
        CreditTransaction::create(['user_id' => $user->id, 'payment_order_id' => $order->id, 'type' => 'credit', 'amount' => 100, 'reason' => 'stripe_payment', 'reference_id' => $order->id]);
        $this->assertSame('complete', $this->service()->delete($user));
        $event = WebhookEvent::forceCreate(['created_at' => now(), 'source' => 'stripe', 'event_type' => 'charge.refunded', 'idempotency_key' => 'evt_late', 'signature_verified' => true, 'payload' => ['id' => 'evt_late', 'type' => 'charge.refunded', 'data' => ['object' => ['id' => 'ch_synthetic', 'payment_intent' => $order->stripe_payment_intent_id, 'amount_refunded' => 1000, 'email' => $user->email, 'metadata' => ['lyrics' => 'Synthetic private lyrics']]]]]);
        $this->assertStringNotContainsString($user->email, json_encode($event->fresh()->payload));
        $this->assertStringNotContainsString('lyrics', json_encode($event->fresh()->payload));
        app(AdjustPurchasedCreditsAction::class)->execute($event);
        app(AdjustPurchasedCreditsAction::class)->execute($event);
        $this->assertSame('refunded', $order->fresh()->status);
        $this->assertSame(1, CreditTransaction::where('type', 'refund')->count());
        $this->assertNull(CreditTransaction::where('type', 'refund')->firstOrFail()->user_id);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_password_confirmation_and_old_session_reset_verification_do_not_revive_account(): void
    {
        $user = $this->user();
        $email = $user->email;
        $token = Password::createToken($user);
        $verification = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($email)]);
        $sessionKey = auth()->guard('web')->getName();
        $this->actingAs($user)->delete('/account', ['password' => 'wrong-password'])->assertSessionHasErrors('password');
        $this->assertNotNull($user->fresh());
        $this->delete('/account', ['password' => 'synthetic-password'])->assertRedirect('/')->assertSessionHas('success');
        $this->assertNull($user->fresh());
        $this->assertDatabaseCount('password_reset_tokens', 0);
        $this->app['auth']->forgetGuards();
        $this->withSession([$sessionKey => $user->id])->get('/account')->assertRedirect('/login');
        $this->post('/login', ['email' => $email, 'password' => 'synthetic-password'])->assertSessionHasErrors('email');
        $this->post('/reset-password', ['email' => $email, 'token' => $token, 'password' => 'new-synthetic-password', 'password_confirmation' => 'new-synthetic-password'])->assertSessionHasErrors('email');
        $this->get($verification)->assertRedirect('/login');
        $this->assertDatabaseCount('users', 0);
        $this->assertFalse(Auth::check());
    }

    public function test_restore_failure_stays_blocked_and_explicit_recovery_restores_everything(): void
    {
        $user = $this->user();
        $clip = $this->clip($user);
        $a = $this->media($user, $clip);
        $b = $this->media($user, $clip, 'two');
        $media = new class extends AccountDeletionMedia
        {
            private int $moves = 0;

            protected function move(string $from, string $to): void
            {
                if (++$this->moves >= 2) {
                    throw new RuntimeException('Synthetic move/restore failure');
                }parent::move($from, $to);
            }
        };
        $this->assertSame('recovery_required', $this->service($media)->delete($user));
        $op = AccountDeletion::firstOrFail();
        $this->assertSame('restore_required', $op->state);
        $this->assertFalse($user->fresh()->is_active);
        $this->assertSame('private', $clip->fresh()->visibility);
        $this->artisan('account:deletion-recover', ['operation' => $op->id])->expectsOutput('restore_required')->assertSuccessful();
        $this->service()->restore($op->id);
        Storage::disk('public')->assertExists([$a->storage_key, $b->storage_key]);
        $this->assertTrue($user->fresh()->is_active);
        $this->assertSame('aborted', $op->fresh()->state);
    }

    public function test_migration_preserves_existing_financial_rows_and_enforces_set_null(): void
    {
        $this->baselineSchema();
        $user = $this->user();
        $order = $this->order($user);
        $transaction = CreditTransaction::create(['user_id' => $user->id, 'payment_order_id' => $order->id, 'type' => 'credit', 'amount' => 100, 'reason' => 'stripe_payment']);
        $before = DB::table('payment_orders')->where('id', $order->id)->first();
        (require base_path(self::MIGRATION))->up();
        $after = DB::table('payment_orders')->where('id', $order->id)->first();
        foreach ((array) $before as $key => $value) {
            $this->assertSame($value, $after->$key);
        }
        $this->assertNull($after->deleted_account_reference);
        DB::table('users')->where('id', $user->id)->delete();
        $this->assertNull($order->fresh()->user_id);
        $this->assertNull($transaction->fresh()->user_id);
        $this->assertSame(1000, $order->fresh()->amount_cents);
    }

    public function test_negative_control_original_cascades_destroy_financial_evidence(): void
    {
        $this->baselineSchema();
        $user = $this->user();
        $order = $this->order($user);
        CreditTransaction::create(['user_id' => $user->id, 'payment_order_id' => $order->id, 'type' => 'credit', 'amount' => 100, 'reason' => 'stripe_payment']);
        CreditReservation::create(['user_id' => $user->id, 'generation_job_id' => (string) Str::uuid(), 'amount' => 5, 'status' => 'committed', 'expires_at' => now()]);
        DB::table('users')->where('id', $user->id)->delete();
        foreach (['payment_orders', 'credit_transactions', 'credit_reservations'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_negative_control_original_controller_deletes_with_active_generation(): void
    {
        $this->baselineSchema();
        $user = $this->user();
        $clip = $this->clip($user);
        GenerationJob::create(['user_id' => $user->id, 'clip_id' => $clip->id, 'job_class' => 'SyntheticJob', 'status' => 'running']);
        if (! class_exists('App\\Http\\Controllers\\BaselineAccountController')) {
            $process = new Process(['git', 'show', 'ef79acc9f5aa65ca05eef31bd998a55258146346:app/Http/Controllers/AccountController.php'], base_path());
            $source = $process->mustRun()->getOutput();
            eval(str_replace(['<?php', 'class AccountController'], ['', 'class BaselineAccountController'], $source));
        }
        Route::delete('/isolated-original-account', [BaselineAccountController::class, 'destroy'])->middleware(['web', 'auth']);
        $this->actingAs($user)->delete('/isolated-original-account', ['password' => 'synthetic-password'])->assertRedirect('/');
        $this->assertNull($user->fresh());
        $this->assertDatabaseCount('generation_jobs', 0);
    }

    public function test_negative_control_original_incremental_media_failure_loses_prior_asset(): void
    {
        $user = $this->user();
        $clip = $this->clip($user);
        $a = $this->media($user, $clip);
        $b = $this->media($user, $clip, 'two');
        if (! class_exists('App\\Services\\BaselineMediaStorageService')) {
            $process = new Process(['git', 'show', 'ef79acc9f5aa65ca05eef31bd998a55258146346:app/Services/MediaStorageService.php'], base_path());
            eval(str_replace(['<?php', 'class MediaStorageService'], ['', 'class BaselineMediaStorageService'], $process->mustRun()->getOutput()));
        }
        $disk = Storage::disk('public');
        $mock = Mockery::mock($disk);
        $mock->shouldReceive('delete')->with($a->storage_key)->andReturnUsing(fn () => $disk->delete($a->storage_key));
        $mock->shouldReceive('delete')->with($b->storage_key)->andReturn(false);
        Storage::shouldReceive('disk')->with('public')->andReturn($mock);
        $this->assertFalse((new BaselineMediaStorageService)->deleteClipAssets($clip));
        $this->assertFalse($disk->exists($a->storage_key));
        $this->assertTrue($disk->exists($b->storage_key));
        $this->assertNotNull($user->fresh());
        $this->assertSame(1, MediaAsset::count());
    }

    public function test_existing_failed_job_payloads_are_removed_without_touching_unrelated_jobs(): void
    {
        $user = $this->user();
        foreach ([['synthetic-owned', $user->id], ['synthetic-other', 'unrelated-user']] as [$uuid,$id]) {
            DB::table('failed_jobs')->insert(['uuid' => $uuid, 'connection' => 'redis', 'queue' => 'ai-generation', 'payload' => json_encode(['user_id' => $id, 'lyrics' => 'Synthetic private lyrics']), 'exception' => 'Synthetic failure', 'failed_at' => now()]);
        }
        $this->assertSame('complete', $this->service()->delete($user));
        $this->assertDatabaseCount('failed_jobs', 1);
        $this->assertSame('synthetic-other', DB::table('failed_jobs')->value('uuid'));
    }

    public function test_queue_snapshot_match_or_unavailable_backend_fails_closed(): void
    {
        $user = $this->user();
        config(['queue.default' => 'redis']);
        $connection = Mockery::mock();
        $connection->shouldReceive('eval')->once()->andReturn(1);
        Redis::shouldReceive('connection')->andReturn($connection);
        try {
            $this->service()->delete($user);
            $this->fail('Queued work must block');
        } catch (ValidationException) {
        }
        $this->assertNotNull($user->fresh());
        $this->assertDatabaseCount('account_deletions', 0);
    }

    public function test_owned_file_sessions_and_confirmation_cache_are_removed(): void
    {
        $user = $this->user();
        $dir = storage_path('framework/testing/account-sessions');
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        config(['session.driver' => 'file', 'session.files' => $dir]);
        $owned = str_repeat('a', 40);
        $other = str_repeat('b', 40);
        $nonce = str_repeat('c', 64);
        file_put_contents($dir.'/'.$owned, json_encode(['login_web_synthetic' => $user->id, 'google_confirmation' => $nonce, '_old_input' => ['lyrics' => 'Synthetic private lyrics']]));
        file_put_contents($dir.'/'.$other, json_encode(['login_web_synthetic' => 'unrelated-user']));
        Cache::put('google-confirm:'.$nonce, ['user_id' => $user->id, 'subject' => 'synthetic-subject'], 600);
        try {
            $this->assertSame('complete', $this->service()->delete($user));
            $this->assertFileDoesNotExist($dir.'/'.$owned);
            $this->assertFileExists($dir.'/'.$other);
            $this->assertNull(Cache::get('google-confirm:'.$nonce));
        } finally {
            if (is_file($dir.'/'.$owned)) {
                unlink($dir.'/'.$owned);
            }if (is_file($dir.'/'.$other)) {
                unlink($dir.'/'.$other);
            }rmdir($dir);
        }
    }

    public function test_session_persistence_cannot_recreate_deleted_user_personal_data(): void
    {
        $user = $this->user();
        $userId = $user->id;
        $middleware = new class(app('session')) extends DeletionAwareSession
        {
            public function persist($request)
            {
                return $this->saveSession($request);
            }
        };
        $request = Request::create('/synthetic-session');
        $session = app('session')->driver();
        $session->start();
        $session->put(['login_web_synthetic' => $userId, '_old_input' => ['lyrics' => 'Synthetic private lyrics']]);
        $request->setLaravelSession($session);
        $this->assertSame('complete', $this->service()->delete($user));
        $middleware->persist($request);
        $this->assertNull($session->get('login_web_synthetic'));
        $this->assertNull($session->get('_old_input'));
        $this->assertNotEmpty($session->token());
    }

    public function test_retry_transition_and_real_upload_cannot_write_after_deletion_intent(): void
    {
        $user = $this->user();
        $clip = $this->clip($user);
        $job = GenerationJob::create(['user_id' => $user->id, 'job_class' => 'SyntheticJob', 'status' => 'failed']);
        $user->forceFill(['deletion_started_at' => now(), 'is_active' => false])->save();
        try {
            $job->update(['status' => 'running']);
            $this->fail('Retry allowed');
        } catch (ValidationException) {
        }
        $this->assertSame('failed', $job->fresh()->status);
        try {
            app(UploadedMediaService::class)->store($clip, new UploadedFile(base_path('tests/Fixtures/Media/synthetic.webp'), 'safe.webp', null, null, true), 'cover_image');
            $this->fail('Upload allowed');
        } catch (ValidationException) {
        }
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertDatabaseCount('media_assets', 0);
    }

    public function test_refund_intent_is_durable_before_provider_boundary(): void
    {
        $user = $this->user();
        $order = $this->order($user);
        $service = new class extends PaymentService
        {
            protected function createRefundAtProvider(array $parameters, array $options): object
            {
                if (! DB::table('audit_logs')->where('action', 'payment.full_refund_request_started')->exists()) {
                    throw new RuntimeException('Missing intent');
                }
                throw new RuntimeException('Synthetic provider boundary; no network');
            }
        };
        try {
            $service->requestAdminFullRefund($order, 'synthetic-refund-key');
            $this->fail('Expected boundary');
        } catch (RuntimeException $e) {
            $this->assertSame('Synthetic provider boundary; no network', $e->getMessage());
        }
        try {
            $this->service()->delete($user);
            $this->fail('Unresolved refund allowed');
        } catch (ValidationException) {
        }
        $this->assertNotNull($user->fresh());
        $this->assertSame('paid', $order->fresh()->status);
    }

    public function test_asset_targeted_audit_is_minimized_and_unrelated_audit_preserved(): void
    {
        $user = $this->user();
        $clip = $this->clip($user);
        $asset = $this->media($user, $clip);
        DB::table('audit_logs')->insert(['actor_type' => 'system', 'action' => 'media.event', 'target_type' => 'media_asset', 'target_id' => $asset->id, 'after' => json_encode(['note' => 'Synthetic private lyrics']), 'created_at' => now()]);
        DB::table('audit_logs')->insert(['actor_type' => 'system', 'action' => 'unrelated.event', 'after' => json_encode(['note' => 'Unrelated safe evidence']), 'created_at' => now()]);
        $this->assertSame('complete', $this->service()->delete($user));
        $audit = DB::table('audit_logs')->where('action', 'media.event')->first();
        $this->assertSame('deleted_account', $audit->target_type);
        $this->assertStringNotContainsString('lyrics', $audit->after);
        $this->assertStringContainsString('Unrelated safe evidence', DB::table('audit_logs')->where('action', 'unrelated.event')->value('after'));
    }

    public function test_shared_media_fails_before_any_account_or_file_mutation(): void
    {
        $user = $this->user();
        $clip = $this->clip($user);
        $asset = $this->media($user, $clip);
        $other = User::factory()->create();
        $otherClip = $this->clip($other);
        MediaAsset::create(['user_id' => $other->id, 'clip_id' => $otherClip->id, 'type' => 'cover_image', 'storage_disk' => 'public', 'storage_key' => $asset->storage_key]);
        try {
            $this->service()->delete($user);
            $this->fail('Shared file deletion allowed');
        } catch (RuntimeException $e) {
            $this->assertSame('shared_media_review_required', $e->getMessage());
        }
        $this->assertTrue($user->fresh()->is_active);
        Storage::disk('public')->assertExists($asset->storage_key);
        $this->assertDatabaseCount('account_deletions', 0);
    }

    public function test_path_traversal_is_rejected_before_intent(): void
    {
        $user = $this->user();
        $clip = $this->clip($user);
        MediaAsset::create(['user_id' => $user->id, 'clip_id' => $clip->id, 'type' => 'cover_image', 'storage_disk' => 'public', 'storage_key' => '../escape.png']);
        try {
            $this->service()->delete($user);
            $this->fail('Unsafe path allowed');
        } catch (RuntimeException $e) {
            $this->assertSame('unsafe_media_path',$e->getMessage());
        }
        $this->assertTrue($user->fresh()->is_active);
        $this->assertDatabaseCount('account_deletions',0);
    }

    public function test_foreign_key_rejects_nonexistent_financial_owner(): void
    {
        $this->expectException(QueryException::class);
        DB::table('payment_orders')->insert(['id' => (string) Str::uuid(), 'user_id' => (string) Str::uuid(), 'amount_cents' => 100, 'currency' => 'USD', 'status' => 'paid']);
    }
}
