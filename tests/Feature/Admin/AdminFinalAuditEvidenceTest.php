<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AdminFinalAuditEvidenceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        Schema::dropAllTables();

        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role');
            $table->boolean('is_active')->default(true);
            $table->integer('credit_balance')->default(0);
            $table->rememberToken();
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

    public function test_audit_log_remains_admin_only_bounded_and_query_constant(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($this->user('user'))->get(route('admin.audit-log.index'))->assertForbidden();

        for ($i = 1; $i <= 55; $i++) {
            $this->audit($admin, 'ordinary.action.'.$i, null, null);
        }

        $selects = 0;
        Event::listen(QueryExecuted::class, function (QueryExecuted $query) use (&$selects): void {
            if (str_starts_with(strtolower(ltrim($query->sql)), 'select')) {
                $selects++;
            }
        });

        $response = $this->actingAs($admin)->get(route('admin.audit-log.index'));

        $response->assertOk()
            ->assertSeeInOrder(['Actor', 'Action', 'Target / Context', 'Change', 'IP', 'Time'])
            ->assertSee($admin->email)
            ->assertSee('ordinary.action.1')
            ->assertSee('127.0.0.1')
            ->assertSee('Next &raquo;', false);
        self::assertSame(50, $response->viewData('logs')->count());
        self::assertLessThanOrEqual(3, $selects, 'Audit rendering must not query targets per row.');
    }

    public function test_allowlisted_governed_actions_render_safe_stored_context(): void
    {
        $admin = $this->user('admin');
        $this->audit($admin, 'credit.manual_adjustment', ['balance' => 10], [
            'balance' => 30, 'action' => 'add', 'amount' => 20, 'reason' => 'Approved correction', 'user_id' => (string) Str::uuid(),
        ], 'credit_transaction');
        $this->audit($admin, 'credit_package.updated', [
            'name' => 'Creator', 'credits' => 150, 'price_cents' => 799, 'currency' => 'USD', 'is_active' => true,
        ], [
            'name' => 'Creator Plus', 'credits' => 175, 'price_cents' => 899, 'currency' => 'USD', 'is_active' => false,
        ], 'credit_package');
        $this->audit($admin, 'credit_package.activated', ['is_active' => false], ['is_active' => true], 'credit_package');
        $this->audit($admin, 'moderation.clip_hidden', [
            'report_status' => 'in_review', 'clip_moderation_status' => 'active',
        ], [
            'report_status' => 'resolved', 'clip_moderation_status' => 'hidden', 'decision' => 'hidden', 'moderation_reason' => 'Confirmed violation',
        ], 'clip_report');
        $this->audit($admin, 'moderation.clip_restored', [
            'report_status' => 'resolved', 'clip_moderation_status' => 'hidden',
        ], [
            'report_status' => 'resolved', 'clip_moderation_status' => 'active', 'moderation_reason' => 'Restriction removed',
        ], 'clip_report');
        $this->audit($admin, 'payment.full_refund_requested', [
            'payment_status' => 'paid', 'refund_status' => null,
        ], [
            'request_id' => 'admin_full_refund_safe_reference', 'request_type' => 'full_refund', 'reason' => 'Owner approved', 'provider_status' => 'pending',
        ], 'payment_order');

        $response = $this->actingAs($admin)->get(route('admin.audit-log.index'));

        $response->assertOk()
            ->assertSee('Balance: 10 → 30')
            ->assertSee('Add 20 credits')
            ->assertSee('Price: $7.99 → $8.99')
            ->assertSee('Credits: 150 → 175')
            ->assertSee('Status: inactive → active')
            ->assertSee('Moderation: active → hidden')
            ->assertSee('Moderation: hidden → active')
            ->assertSee('Provider status: pending')
            ->assertSee('Credit transaction:')
            ->assertSee('Clip report:')
            ->assertSee('Payment order:');
    }

    public function test_unknown_and_sensitive_metadata_is_not_dumped_and_allowed_values_are_escaped(): void
    {
        $admin = $this->user('admin');
        $private = '<script>alert("private")</script>';
        $this->audit($admin, 'generic.with.metadata', ['token' => 'secret-token'], [
            'provider_response' => 'raw-provider-body', 'prompt' => 'private-prompt', 'lyrics' => 'private-lyrics', 'media_path' => '/private/media/path', 'arbitrary' => $private,
        ]);
        $this->audit($admin, 'credit.manual_adjustment', ['balance' => 1], [
            'balance' => 2, 'action' => 'add', 'amount' => 1, 'reason' => $private,
        ], 'credit_transaction');

        $response = $this->actingAs($admin)->get(route('admin.audit-log.index'));

        $response->assertOk()
            ->assertSee($private)
            ->assertDontSee($private, false)
            ->assertDontSee('secret-token')
            ->assertDontSee('raw-provider-body')
            ->assertDontSee('private-prompt')
            ->assertDontSee('private-lyrics')
            ->assertDontSee('/private/media/path')
            ->assertDontSee('&quot;provider_response&quot;', false)
            ->assertSee('generic.with.metadata');
    }

    private function user(string $role): User
    {
        return User::query()->create([
            'id' => (string) Str::uuid(), 'name' => ucfirst($role), 'email' => Str::uuid().'@example.test',
            'password' => 'not-used', 'role' => $role, 'is_active' => true, 'credit_balance' => 0,
        ]);
    }

    private function audit(User $admin, string $action, ?array $before, ?array $after, ?string $targetType = null): AuditLog
    {
        return AuditLog::query()->create([
            'actor_id' => $admin->id, 'actor_type' => 'admin', 'action' => $action,
            'target_type' => $targetType, 'target_id' => $targetType ? (string) Str::uuid() : null,
            'before' => $before, 'after' => $after, 'ip_address' => '127.0.0.1',
            'user_agent' => 'isolated-test', 'created_at' => now(),
        ]);
    }
}
