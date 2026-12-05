<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pashto_words', function (Blueprint $table): void {
            $this->word($table);
            $this->marked($table);
            $table->string('source', 8);
            $table->unsignedInteger('seen_count')->default(0);
            $table->timestamps();
            $table->primary(['word', 'source']);
        });

        Schema::create('pashto_word_candidates', function (Blueprint $table): void {
            $this->word($table);
            $this->marked($table);
            $table->unsignedInteger('song_count')->default(0);
            $table->primary(['word', 'marked']);
        });

        Schema::create('pashto_word_songs', function (Blueprint $table): void {
            $table->foreignUuid('generation_job_id')->constrained()->cascadeOnDelete();
            $this->word($table);
            $this->marked($table)->nullable();
            $table->boolean('used');
            $table->primary(['generation_job_id', 'word']);
            $table->index(['word', 'used']);
        });
    }

    private function word(Blueprint $table): \Illuminate\Database\Schema\ColumnDefinition
    {
        return $this->exact($table, 'word', 80);
    }

    private function marked(Blueprint $table): \Illuminate\Database\Schema\ColumnDefinition
    {
        return $this->exact($table, 'marked', 300);
    }

    private function exact(Blueprint $table, string $name, int $length): \Illuminate\Database\Schema\ColumnDefinition
    {
        $column = $table->string($name, $length);
        if (DB::connection()->getDriverName() === 'mysql' || DB::connection()->getDriverName() === 'mariadb') {
            $column->charset('utf8mb4')->collation('utf8mb4_bin');
        }

        return $column;
    }

    public function down(): void
    {
        Schema::dropIfExists('pashto_word_songs');
        Schema::dropIfExists('pashto_word_candidates');
        Schema::dropIfExists('pashto_words');
    }
};
