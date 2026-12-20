<?php

namespace Tests\Feature\Admin;

use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateCoverImageJob;
use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AdminClipIndexTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('sqlite', config('database.default'));
        self::assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::dropAllTables();
        $this->createSchema();
        (require database_path('migrations/2026_05_24_133852_create_admin_settings_table.php'))->up();
    }

    public function test_index_is_admin_only_read_only_and_publication_routes_are_admin_only(): void
    {
        $admin = $this->user('admin', 'Owner Admin');
        $user = $this->user('user', 'Normal User');

        self::assertTrue(Route::has('admin.clips.index'));
        $clipRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'admin.clips.'));
        self::assertCount(3, $clipRoutes);
        foreach ($clipRoutes as $route) {
            self::assertContains('admin', $route->gatherMiddleware());
        }
        self::assertSame(['GET', 'HEAD'], $clipRoutes->first()->methods());

        $this->actingAs($admin)->get(route('admin.clips.index'))
            ->assertOk()
            ->assertSee(route('admin.clips.index'))
            ->assertSeeInOrder(['Songs', 'User songs', 'Showcase', 'Clips', 'Reports']);
        $this->actingAs($user)->get(route('admin.clips.index'))->assertForbidden();
    }

    public function test_list_renders_relations_type_states_media_latest_job_and_safe_links(): void
    {
        $admin = $this->user('admin', 'Admin Owner');
        $creator = $this->user('user', 'Clip Creator');
        $song = $this->clip($creator, 'Public Song', 'ready', 'public', 'public-song');
        $bed = $this->clip($admin, 'Private Bed', 'failed', 'private', 'private-bed');

        $song->update(['lyrics_public' => true, 'ai_metadata' => ['owner_public' => true]]);
        $songJob = $this->job($song, GenerateSongJob::class, 'done', now()->subHours(2));
        $latestSongJob = $this->job($song, GenerateCoverImageJob::class, 'done', now()->subHour());
        $bedJob = $this->job($bed, GenerateBedMusicJob::class, 'failed', now());
        $this->asset($song, $songJob, 'song_audio', 'private/song-secret.mp3');
        $this->asset($song, $latestSongJob, 'cover_image', 'private/cover-secret.jpg');
        $this->asset($song, $latestSongJob, 'reel_video', 'private/reel-secret.mp4', false);

        $response = $this->actingAs($admin)->get(route('admin.clips.index'));

        $response->assertOk();
        $response->assertSeeText('Public Song');
        $response->assertSeeText('Clip Creator');
        $response->assertSeeText($creator->email);
        $response->assertSeeInOrder(['Public Song', 'Clip Creator', 'Song', 'Ready', 'Public', 'Ready', 'Ready', 'Missing', 'GenerateCoverImageJob']);
        $response->assertSeeInOrder(['Private Bed', 'Admin Owner', 'Bed', 'Failed', 'Private', 'Missing', 'Missing', 'Missing', 'GenerateBedMusicJob']);
        $response->assertSee(route('admin.users.show', $creator), false);
        $response->assertSee(route('admin.jobs.index', ['status' => 'done']), false);
        $response->assertSee(route('admin.jobs.index', ['status' => 'failed']), false);
        $response->assertSee(route('player.show', $song->slug), false);
        $response->assertSee(route('studio.show', $bed), false);
        $response->assertDontSee(route('studio.show', $song), false);
        $response->assertDontSee(route('player.show', $bed->slug), false);
        $response->assertDontSee('private/song-secret.mp3');
        $response->assertDontSee('private/cover-secret.jpg');
        $response->assertDontSee('private/reel-secret.mp4');
        $response->assertDontSee('failure reason');
        $renderedSong = $response->viewData('clips')->firstWhere('id', $song->id);
        $renderedBed = $response->viewData('clips')->firstWhere('id', $bed->id);
        self::assertNotNull($renderedSong->latestGenerationJob, 'Latest overall song job was not loaded.');
        self::assertNotNull($renderedBed->latestGenerationJob, 'Latest bed job was not loaded.');
        self::assertSame($latestSongJob->id, $renderedSong->latestGenerationJob->id);
        self::assertSame(GenerateSongJob::class, $renderedSong->audio_job_class);
        self::assertSame($bedJob->id, $renderedBed->latestGenerationJob->id);

        $song->update(['ai_metadata' => null]);
        $this->get(route('admin.clips.index'))->assertOk()->assertDontSee(route('player.show', $song->slug), false);
    }

    public function test_approved_search_and_filters_are_allowlisted_and_work(): void
    {
        $admin = $this->user('admin', 'Owner Admin');
        $alice = $this->user('user', 'Alice Search');
        $bob = $this->user('user', 'Bob Search');
        $song = $this->clip($alice, 'Needle Song', 'ready', 'public', 'needle-song');
        $bed = $this->clip($bob, 'Quiet Bed', 'failed', 'private', 'quiet-bed');
        $songJob = $this->job($song, GenerateSongJob::class, 'done', now()->subHour());
        $bedJob = $this->job($bed, GenerateBedMusicJob::class, 'failed', now());
        $this->asset($song, $songJob, 'song_audio', 'song.mp3');
        $this->asset($bed, $bedJob, 'bed_audio', 'bed.mp3');

        $this->actingAs($admin)->get(route('admin.clips.index', ['title' => 'Needle']))
            ->assertOk()->assertSeeText('Needle Song')->assertDontSeeText('Quiet Bed');
        $this->actingAs($admin)->get(route('admin.clips.index', ['user' => 'Alice']))
            ->assertOk()->assertSeeText('Needle Song')->assertDontSeeText('Quiet Bed');
        $this->actingAs($admin)->get(route('admin.clips.index', ['user' => $bob->email]))
            ->assertOk()->assertSeeText('Quiet Bed')->assertDontSeeText('Needle Song');
        $this->actingAs($admin)->get(route('admin.clips.index', ['status' => 'failed']))
            ->assertOk()->assertSeeText('Quiet Bed')->assertDontSeeText('Needle Song');
        $this->actingAs($admin)->get(route('admin.clips.index', ['visibility' => 'public']))
            ->assertOk()->assertSeeText('Needle Song')->assertDontSeeText('Quiet Bed');
        $this->actingAs($admin)->get(route('admin.clips.index', ['type' => 'bed']))
            ->assertOk()->assertSeeText('Quiet Bed')->assertDontSeeText('Needle Song');
        $this->actingAs($admin)->get(route('admin.clips.index', ['type' => 'song']))
            ->assertOk()->assertSeeText('Needle Song')->assertDontSeeText('Quiet Bed');
        $this->actingAs($admin)->get(route('admin.clips.index', ['status' => 'invented']))
            ->assertSessionHasErrors('status');
        $this->actingAs($admin)->get(route('admin.clips.index', ['visibility' => 'invented']))
            ->assertSessionHasErrors('visibility');
        $this->actingAs($admin)->get(route('admin.clips.index', ['type' => 'invented']))
            ->assertSessionHasErrors('type');
    }

    public function test_pagination_is_bounded_and_preserves_filters(): void
    {
        $admin = $this->user('admin', 'Owner Admin');
        foreach (range(1, 31) as $index) {
            $clip = $this->clip($admin, 'Paged Clip '.$index, 'ready', 'private', 'paged-'.$index);
            $this->job($clip, GenerateSongJob::class, 'done', now()->subMinutes($index));
        }

        $response = $this->actingAs($admin)->get(route('admin.clips.index', [
            'title' => 'Paged',
            'status' => 'ready',
            'visibility' => 'private',
            'type' => 'song',
        ]));

        $response->assertOk();
        $response->assertViewHas('clips', fn ($clips) => $clips->perPage() === 30 && $clips->total() === 31 && $clips->count() === 30);
        $response->assertSee('title=Paged', false);
        $response->assertSee('status=ready', false);
        $response->assertSee('visibility=private', false);
        $response->assertSee('type=song', false);
        $response->assertSee('page=2', false);
    }

    public function test_query_pattern_is_constant_and_failure_presenter_is_not_used(): void
    {
        Queue::fake();
        $admin = $this->user('admin', 'Owner Admin');

        foreach (range(1, 5) as $index) {
            $clip = $this->clip($admin, 'Small '.$index, 'failed', 'private', 'small-'.$index);
            $this->job($clip, GenerateSongJob::class, 'failed', now()->subMinutes($index));
        }
        $this->actingAs($admin)->get(route('admin.clips.index'))->assertOk(); // Prime view settings before measuring page size.
        $small = $this->measuredRequest($admin);

        foreach (range(6, 105) as $index) {
            $clip = $this->clip($admin, 'Large '.$index, 'failed', 'private', 'large-'.$index);
            $this->job($clip, GenerateSongJob::class, 'failed', now()->subMinutes($index));
        }
        $large = $this->measuredRequest($admin);

        self::assertSame($small['count'], $large['count']);
        self::assertSame(6, $large['count']); // Includes the shared sidebar schema check.
        self::assertSame([], array_values(array_filter($large['sql'], fn (string $sql) => str_contains($sql, 'ai_usage_logs') || str_contains($sql, 'credit_'))));
        self::assertSame([], array_values(array_filter($large['sql'], fn (string $sql) => preg_match('/^\s*(insert|update|delete|replace|alter|create|drop|truncate)\b/i', $sql) === 1)));
        Queue::assertNothingPushed();
    }

    private function measuredRequest(User $admin): array
    {
        $count = 0;
        $sql = [];
        $tracking = true;
        DB::listen(function (QueryExecuted $query) use (&$count, &$sql, &$tracking): void {
            if ($tracking) {
                $count++;
                $sql[] = strtolower($query->sql);
            }
        });
        $this->actingAs($admin)->get(route('admin.clips.index'))->assertOk();
        $tracking = false;

        return compact('count', 'sql');
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('user');
            $table->boolean('is_test')->default(false);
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
            $table->string('status');
            $table->string('visibility');
            $table->json('ai_metadata')->nullable();
            $table->boolean('lyrics_public')->default(false);
            $table->timestamp('file_expiry_started_at')->nullable();
            $table->timestamp('files_expired_at')->nullable();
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
            $table->timestamps();
        });
        Schema::create('media_assets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('clip_id');
            $table->uuid('user_id');
            $table->uuid('generation_job_id')->nullable();
            $table->string('type');
            $table->string('storage_disk');
            $table->string('storage_key');
            $table->string('lifecycle_status');
            $table->boolean('is_primary');
            $table->boolean('is_temp')->default(false);
            $table->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('actor_id')->nullable();
            $table->string('actor_type');
            $table->string('action');
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    private function user(string $role, string $name): User
    {
        return User::query()->create([
            'id' => (string) Str::uuid(),
            'name' => $name,
            'email' => Str::slug($name).'.'.Str::lower(Str::random(5)).'@example.test',
            'password' => 'not-used',
            'role' => $role,
            'is_active' => true,
            'credit_balance' => 0,
        ]);
    }

    private function clip(User $user, string $title, string $status, string $visibility, string $slug): Clip
    {
        return Clip::query()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'title' => $title,
            'status' => $status,
            'visibility' => $visibility,
            'slug' => $slug,
        ]);
    }

    private function job(Clip $clip, string $class, string $status, $createdAt): GenerationJob
    {
        return GenerationJob::query()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $clip->user_id,
            'clip_id' => $clip->id,
            'job_class' => $class,
            'status' => $status,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    private function asset(Clip $clip, GenerationJob $job, string $type, string $key, bool $ready = true): MediaAsset
    {
        return MediaAsset::query()->create([
            'id' => (string) Str::uuid(),
            'clip_id' => $clip->id,
            'user_id' => $clip->user_id,
            'generation_job_id' => $job->id,
            'type' => $type,
            'storage_disk' => 'media_private',
            'storage_key' => $key,
            'lifecycle_status' => $ready ? 'ready' : 'retired',
            'is_primary' => true,
            'is_temp' => false,
        ]);
    }
}
