<?php

namespace Tests\Feature\Pashto;

use App\Models\LanguageHint;
use App\Services\PashtoTextNormalizer;
use App\Services\PronunciationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Tests\TestCase;

class PronunciationServiceTest extends TestCase
{
    private PronunciationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists('language_hints');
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
            $table->text('notes')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
        });
        $this->service = app(PronunciationService::class);
    }

    private function rule(string $word, string $replacement, string $mode = 'word'): LanguageHint
    {
        return LanguageHint::create(['language_code' => 'ps', 'word' => $word, 'match_mode' => $mode,
            'replacement_text' => $replacement, 'source_reference' => 'synthetic-test-fixture', 'is_active' => true]);
    }

    public function test_normalizer_handles_transport_characters_without_semantic_letter_substitution(): void
    {
        $normalizer = app(PashtoTextNormalizer::class);
        $this->assertSame("مينه زړه\nدوهم", $normalizer->normalize("  مينه\u{200C}   زړه\r\nدوهم  "));
        $this->assertSame('ي ی ې', $normalizer->normalize('ي ی ې'));
    }

    public function test_original_is_preserved_while_automatic_version_is_derived(): void
    {
        $this->rule('مينه', '[DERIVED]');
        $original = "  مينه\r\n";
        $result = $this->service->prepare($original, 'ps', 'automatic');
        $this->assertSame($original, $result['original_lyrics']);
        $this->assertSame('[DERIVED]', $result['provider_lyrics']);
        $this->assertCount(1, $result['matched_rule_ids']);
    }

    public function test_word_boundary_prevents_replacement_inside_another_word(): void
    {
        $this->rule('مينه', '[A]');
        $this->assertSame('نامينه [A]', $this->service->transform('نامينه مينه', 'ps')['text']);
    }

    public function test_longest_rule_wins_independent_of_insertion_order(): void
    {
        $this->rule('زړه', '[SHORT]');
        $this->rule('زړه مينه', '[LONG]');
        $this->assertSame('[LONG]', $this->service->transform('زړه مينه', 'ps')['text']);
    }

    public function test_punctuation_multiline_and_repeated_matches_are_safe(): void
    {
        $this->rule('مينه', '[A]');
        $this->assertSame("[A]، [A]!\n[A]", $this->service->transform("مينه، مينه!\nمينه", 'ps')['text']);
    }

    public function test_character_mode_can_match_within_words(): void
    {
        $this->rule('ښ', '[C]', 'character');
        $this->assertSame('[C]کلی', $this->service->transform('ښکلی', 'ps')['text']);
    }

    public function test_non_pashto_languages_bypass_rules(): void
    {
        $this->rule('مينه', '[A]');
        foreach (['fa_af', 'fa_ir', 'ur', 'hi', 'en'] as $language) {
            $this->assertSame('مينه', $this->service->prepare('مينه', $language, 'automatic')['provider_lyrics']);
        }
    }

    public function test_manual_override_is_separate_and_normalized(): void
    {
        $result = $this->service->prepare('اصل', 'ps', 'manual', "  سندره\u{200C}  ");
        $this->assertSame('اصل', $result['original_lyrics']);
        $this->assertSame('سندره', $result['provider_lyrics']);
        $this->assertTrue($result['manual_override']);
    }

    public function test_empty_manual_override_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->prepare('اصل', 'ps', 'manual', ' ');
    }

    public function test_duplicates_and_conflicts_are_detected_and_conflicts_skipped(): void
    {
        $this->rule('مينه', '[A]');
        $this->rule('مينه', '[A]');
        $this->rule('زړه', '[A]');
        $this->rule('زړه', '[B]');
        $audit = $this->service->auditRules();
        $this->assertSame(1, $audit['duplicates']);
        $this->assertSame(2, $audit['conflicts']);
        $this->assertSame('زړه', $this->service->transform('زړه', 'ps')['text']);
    }

    public function test_inactive_and_note_only_rules_do_not_transform(): void
    {
        $rule = $this->rule('مينه', '[A]');
        $rule->update(['is_active' => false]);
        LanguageHint::create(['language_code' => 'ps', 'word' => 'زړه', 'match_mode' => 'word', 'prompt_injection' => 'note', 'is_active' => true]);
        $this->assertSame('مينه زړه', $this->service->transform('مينه زړه', 'ps')['text']);
    }

    public function test_transform_is_idempotent_for_non_recursive_fixture(): void
    {
        $this->rule('مينه', '[A]');
        $once = $this->service->transform('مينه', 'ps')['text'];
        $this->assertSame($once, $this->service->transform($once, 'ps')['text']);
    }

    public function test_rule_candidate_validation_rejects_duplicate_and_conflict(): void
    {
        $existing = $this->rule('مينه', '[A]');
        $base = ['language_code' => 'ps', 'word' => 'مينه', 'match_mode' => 'word', 'prompt_injection' => null];
        $this->assertStringContainsString('duplicate', $this->service->validateCandidate($base + ['replacement_text' => '[A]']));
        $this->assertStringContainsString('conflicting', $this->service->validateCandidate($base + ['replacement_text' => '[B]']));
        $this->assertNull($this->service->validateCandidate($base + ['replacement_text' => '[A]'], $existing));
    }

    public function test_diagnostic_is_sanitized_by_default_and_makes_no_writes(): void
    {
        $this->rule('مينه', '[A]');
        $before = LanguageHint::count();
        $this->artisan('pashto:pronunciation-check', ['--text' => 'مينه'])
            ->expectsOutputToContain('input_sha256')->doesntExpectOutput('مينه')->assertSuccessful();
        $this->assertSame($before, LanguageHint::count());
    }
}
