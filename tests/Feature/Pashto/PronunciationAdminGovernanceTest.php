<?php

namespace Tests\Feature\Pashto;

use App\Models\AuditLog;
use App\Models\LanguageHint;
use App\Models\User;
use App\Services\PronunciationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PronunciationAdminGovernanceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('language_hints');
        Schema::dropIfExists('users');
        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password')->nullable();
            $table->string('remember_token')->nullable();
            $table->string('role')->default('user');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('language_hints', function (Blueprint $table): void {
            $table->id();
            $table->string('language_code', 10);
            $table->string('word');
            $table->string('match_mode')->default('word');
            $table->string('replacement_text')->nullable();
            $table->string('source_reference')->nullable();
            $table->string('phoneme_hint')->nullable();
            $table->text('prompt_injection')->nullable();
            $table->string('provider')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('review_status')->default('draft');
            $table->string('provenance_type')->default('experimental');
            $table->string('dialect_scope')->default('general');
            $table->timestamp('reviewed_at')->nullable();
            $table->uuid('reviewed_by')->nullable();
            $table->text('review_note')->nullable();
            $table->text('notes')->nullable();
            $table->uuid('created_by')->nullable();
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
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at');
        });
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'is_active' => true]);
    }

    private function rule(array $overrides = []): LanguageHint
    {
        return LanguageHint::create(array_merge([
            'language_code' => 'ps', 'word' => 'ازموينه', 'match_mode' => 'word',
            'replacement_text' => null, 'source_reference' => null,
            'phoneme_hint' => 'synthetic', 'prompt_injection' => 'synthetic provider guidance',
            'provider' => 'lyria', 'is_active' => true, 'review_status' => 'draft',
            'provenance_type' => 'experimental', 'dialect_scope' => 'general',
            'notes' => 'synthetic test only',
        ], $overrides));
    }

    public function test_non_admin_cannot_manage_rules(): void
    {
        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $this->actingAs($user)->get(route('admin.language-hints.index'))->assertForbidden();
    }

    public function test_preview_is_read_only_and_not_audited_with_lyrics(): void
    {
        $this->rule(['review_status' => 'approved']);
        $admin = $this->admin();
        $rulesBefore = LanguageHint::count();
        $auditsBefore = AuditLog::count();

        $this->actingAs($admin)->post(route('admin.language-hints.preview'), [
            'preview_text' => 'ازموينه', 'preview_provider' => 'lyria',
        ])->assertOk()->assertSee('synthetic provider guidance')->assertSee('Original lyrics changed')->assertSee('NO');

        $this->assertSame($rulesBefore, LanguageHint::count());
        $this->assertSame($auditsBefore, AuditLog::count());
    }

    public function test_manual_hint_is_immediately_owner_approved_active_and_source_optional(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.language-hints.store'), [
            'word' => 'لمر',
            'prompt_injection' => 'Clearly pronounce the final r.',
        ])->assertRedirect();

        $rule = LanguageHint::sole();
        $this->assertTrue($rule->is_active);
        $this->assertSame('approved', $rule->review_status);
        $this->assertSame('owner_native_speaker', $rule->provenance_type);
        $this->assertSame('general', $rule->dialect_scope);
        $this->assertNull($rule->source_reference);
        $this->assertNotNull($rule->reviewed_at);
        $this->assertSame($admin->id, $rule->reviewed_by);
        $this->assertSame('Clearly pronounce the final r.', app(PronunciationService::class)->injectHints('لمر راخېژي', 'ps'));
        $this->assertTrue(AuditLog::where('action', 'POST admin/language-hints')->exists());
    }

    public function test_edit_updates_future_behavior_without_second_approval(): void
    {
        $admin = $this->admin();
        $rule = $this->rule(['review_status' => 'approved']);

        $this->actingAs($admin)->put(route('admin.language-hints.update', $rule), [
            'word' => 'ازموينه',
            'prompt_injection' => 'updated provider guidance',
            'is_active' => true,
        ])->assertRedirect();

        $rule->refresh();
        $this->assertSame('approved', $rule->review_status);
        $this->assertSame('updated provider guidance', app(PronunciationService::class)->injectHints('ازموينه', 'ps'));
    }

    public function test_existing_lmar_row_is_reused_without_duplicate_and_has_no_singing_replacement(): void
    {
        $rule = $this->rule(['word' => 'لمر']);
        $this->actingAs($this->admin())->put(route('admin.language-hints.update', $rule), [
            'word' => 'لمر',
            'prompt_injection' => 'Pronounce "لمر" as one syllable "lmar". Clearly pronounce the final ر; do not drop or weaken the ending r.',
            'replacement_text' => null,
            'is_active' => true,
        ])->assertRedirect();

        $this->assertSame(1, LanguageHint::where('word', 'لمر')->count());
        $rule->refresh();
        $this->assertTrue($rule->is_active);
        $this->assertSame('approved', $rule->review_status);
        $this->assertNull($rule->replacement_text);
        $this->assertStringContainsString('final ر', $rule->prompt_injection);
    }
}
