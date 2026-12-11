<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['words', 'word_candidates', 'word_songs'] as $kind) {
            Schema::create('dari_'.$kind, function (Blueprint $table) use ($kind): void {
                $word = $table->string('word', 80);
                $marked = $table->string('marked', 300);
                $marked->nullable($kind === 'word_songs');
                if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                    $word->collation('utf8mb4_bin');
                    $marked->collation('utf8mb4_bin');
                }

                match ($kind) {
                    'words' => $this->readings($table),
                    'word_candidates' => $this->candidates($table),
                    'word_songs' => $this->observations($table),
                };
            });
        }
    }

    private function readings(Blueprint $table): void
    {
        $table->string('source', 8);
        $table->unsignedInteger('seen_count')->default(0);
        $table->string('typed_word', 80)->nullable();
        $table->string('sing_as', 300)->nullable();
        $table->timestamps();
        $table->primary(['word', 'source']);
    }

    private function candidates(Blueprint $table): void
    {
        $table->unsignedInteger('song_count')->default(0);
        $table->primary(['word', 'marked']);
    }

    private function observations(Blueprint $table): void
    {
        $table->foreignUuid('generation_job_id')->constrained()->cascadeOnDelete();
        $table->boolean('used');
        $table->char('poem_fingerprint', 64)->nullable();
        $table->primary(['generation_job_id', 'word']);
        $table->index(['word', 'used']);
    }

    public function down(): void
    {
        Schema::dropIfExists('dari_word_songs');
        Schema::dropIfExists('dari_word_candidates');
        Schema::dropIfExists('dari_words');
    }
};
