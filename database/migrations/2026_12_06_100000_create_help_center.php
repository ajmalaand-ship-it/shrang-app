<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_topics', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('short_text');
            $table->unsignedInteger('sort_order');
            $table->timestamps();
        });
        Schema::create('help_articles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('help_topic_id')->constrained();
            $table->string('title');
            $table->string('slug');
            $table->text('body');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('published')->default(false);
            $table->boolean('popular')->default(false);
            $table->string('locale', 16)->default('en');
            $table->json('related_article_ids');
            $table->json('error_keys');
            $table->unsignedInteger('helpful_yes')->default(0);
            $table->unsignedInteger('helpful_no')->default(0);
            $table->timestamps();
            $table->unique(['locale', 'slug']);
            $table->index(['locale', 'published', 'help_topic_id', 'sort_order'], 'help_articles_listing');
        });
        Schema::create('help_article_votes', function (Blueprint $table): void {
            $table->foreignId('help_article_id')->constrained()->cascadeOnDelete();
            $table->char('visitor_hash', 64);
            $table->boolean('helpful');
            $table->primary(['help_article_id', 'visitor_hash']);
        });

        DB::transaction(function (): void {
            $content = require database_path('data/help-center.php');
            $topicIds = $articleIds = [];
            $now = now();
            foreach ($content['topics'] as $i => [$slug, $title, $text]) {
                $topicIds[$i + 1] = DB::table('help_topics')->insertGetId([
                    'title' => $title, 'slug' => $slug, 'short_text' => $text, 'sort_order' => $i + 1,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            foreach ($content['articles'] as $i => [$topic, $slug, $title, $popular, $body]) {
                $articleIds[$slug] = DB::table('help_articles')->insertGetId([
                    'help_topic_id' => $topicIds[$topic], 'title' => $title, 'slug' => $slug,
                    'body' => $body, 'sort_order' => $i + 1, 'published' => true, 'popular' => $popular,
                    'locale' => 'en', 'related_article_ids' => '[]',
                    'error_keys' => json_encode(array_keys($content['error_articles'], $slug, true), JSON_THROW_ON_ERROR),
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            foreach ($content['related'] as $slug => $related) {
                DB::table('help_articles')->where('id', $articleIds[$slug])->update([
                    'related_article_ids' => json_encode(array_map(fn (string $key) => $articleIds[$key], $related), JSON_THROW_ON_ERROR),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('help_article_votes');
        Schema::dropIfExists('help_articles');
        Schema::dropIfExists('help_topics');
    }
};
