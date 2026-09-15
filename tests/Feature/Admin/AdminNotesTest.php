<?php

namespace Tests\Feature\Admin;

use App\Models\AdminNote;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class AdminNotesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        Schema::create('users', function (Blueprint $table) {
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
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('actor_id')->nullable();
            $table->string('actor_type');
            $table->string('action');
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->nullable();
        });
        $this->migration()->up();
    }

    public function test_guest_cannot_access_any_notes_endpoint(): void
    {
        $note = AdminNote::create(['body' => 'Private note']);
        foreach ($this->endpoints($note) as [$method, $url, $data]) {
            $this->call($method, $url, $data)->assertRedirect(route('login'));
        }
        self::assertSame('Private note', $note->fresh()->body);
        $this->assertDatabaseCount('admin_notes', 1);
    }

    public function test_normal_user_cannot_access_any_notes_endpoint(): void
    {
        $note = AdminNote::create(['body' => 'Private note']);
        $this->actingAs($this->user('user'));
        foreach ($this->endpoints($note) as [$method, $url, $data]) {
            $this->call($method, $url, $data)->assertForbidden()->assertDontSee('Private note');
        }
        self::assertSame('Private note', $note->fresh()->body);
        self::assertSame('open', $note->fresh()->status);
        $this->assertDatabaseCount('admin_notes', 1);
    }

    public function test_admin_can_view_empty_notes_page(): void
    {
        $this->actingAs($this->user())->get(route('admin.notes.index'))->assertOk()
            ->assertSee('Add a note')->assertSee('No open notes.')->assertSee('No done notes.');
    }

    public function test_admin_can_create_with_optional_title_and_cannot_inject_status(): void
    {
        $this->actingAs($this->user())->post(route('admin.notes.store'), ['body' => 'First reminder', 'status' => 'done'])
            ->assertRedirect(route('admin.notes.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('admin_notes', ['title' => null, 'body' => 'First reminder', 'status' => 'open']);
        $note = AdminNote::firstOrFail();
        self::assertNotNull($note->created_at);
        self::assertNotNull($note->updated_at);
        $this->post(route('admin.notes.store'), ['title' => 'Later', 'body' => 'Another reminder'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('admin_notes', ['title' => 'Later', 'body' => 'Another reminder']);
        self::assertStringNotContainsString('reminder', json_encode(DB::table('audit_logs')->get()));
    }

    public function test_admin_can_edit_and_remove_title_without_changing_status(): void
    {
        $note = AdminNote::create(['title' => 'Old title', 'body' => 'Old body', 'status' => 'done']);
        $created = $note->created_at;
        $this->actingAs($this->user())->get(route('admin.notes.edit', $note))->assertOk()->assertSee('Old title')->assertSee('Old body');
        $this->travel(1)->minutes();
        $this->put(route('admin.notes.update', $note), ['title' => '', 'body' => 'Updated body', 'status' => 'open'])
            ->assertRedirect(route('admin.notes.index'))->assertSessionHasNoErrors();
        $note->refresh();
        self::assertNull($note->title);
        self::assertSame('Updated body', $note->body);
        self::assertSame('done', $note->status);
        self::assertTrue($note->created_at->equalTo($created));
        self::assertTrue($note->updated_at->greaterThan($created));
    }

    public function test_admin_can_mark_done_and_reopen_idempotently(): void
    {
        $note = AdminNote::create(['body' => 'Reminder']);
        $this->actingAs($this->user());
        foreach (['done', 'done', 'open', 'open'] as $status) {
            $this->patch(route('admin.notes.status', $note), ['status' => $status])
                ->assertRedirect(route('admin.notes.index'))->assertSessionHasNoErrors();
            self::assertSame($status, $note->fresh()->status);
        }
    }

    public function test_admin_can_delete_only_the_selected_note(): void
    {
        $note = AdminNote::create(['body' => 'Remove']);
        $keep = AdminNote::create(['body' => 'Keep']);
        $this->actingAs($this->user())->delete(route('admin.notes.destroy', $note))->assertRedirect(route('admin.notes.index'));
        $this->assertDatabaseMissing('admin_notes', ['id' => $note->id]);
        $this->assertDatabaseHas('admin_notes', ['id' => $keep->id]);
    }

    #[DataProvider('invalidNotes')]
    public function test_invalid_create_and_update_are_rejected(array $input, string $field): void
    {
        $note = AdminNote::create(['body' => 'Keep original']);
        $this->actingAs($this->user())->post(route('admin.notes.store'), $input)->assertSessionHasErrors($field);
        $this->put(route('admin.notes.update', $note), $input)->assertSessionHasErrors($field);
        $this->assertDatabaseCount('admin_notes', 1);
        self::assertSame('Keep original', $note->fresh()->body);
    }

    public static function invalidNotes(): array
    {
        return [
            'missing body' => [[], 'body'],
            'empty body' => [['body' => ''], 'body'],
            'whitespace body' => [['body' => " \n\t "], 'body'],
            'array body' => [['body' => ['invalid']], 'body'],
            'long body' => [['body' => str_repeat('x', 10001)], 'body'],
            'long title' => [['title' => str_repeat('x', 256), 'body' => 'Valid'], 'title'],
            'array title' => [['title' => ['invalid'], 'body' => 'Valid'], 'title'],
        ];
    }

    public function test_invalid_status_is_rejected(): void
    {
        $note = AdminNote::create(['body' => 'Keep']);
        $this->actingAs($this->user())->patch(route('admin.notes.status', $note), ['status' => 'archived'])->assertSessionHasErrors('status');
        self::assertSame('open', $note->fresh()->status);
    }

    public function test_open_notes_precede_done_and_content_is_escaped(): void
    {
        AdminNote::create(['body' => 'Done reminder', 'status' => 'done']);
        AdminNote::create(['title' => '0', 'body' => '<script>alert(1)</script>', 'status' => 'open']);
        $this->actingAs($this->user())->get(route('admin.notes.index'))->assertOk()
            ->assertSeeInOrder(['Open notes', '&lt;script&gt;', 'Done notes', 'Done reminder'], false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('Delete this note?')->assertSee('Cancel')->assertSee('Mark Done')->assertSee('Reopen');
    }

    public function test_note_lists_are_bounded_and_paginate_independently(): void
    {
        foreach (range(1, 25) as $i) {
            AdminNote::create(['body' => 'Open '.$i, 'status' => 'open']);
            AdminNote::create(['body' => 'Done '.$i, 'status' => 'done']);
        }
        $this->actingAs($this->user())->get(route('admin.notes.index'))->assertOk()
            ->assertViewHas('openNotes', fn ($notes) => $notes->count() === 20 && $notes->total() === 25)
            ->assertViewHas('doneNotes', fn ($notes) => $notes->count() === 20 && $notes->total() === 25);
        $this->get(route('admin.notes.index', ['open_page' => 2]))->assertOk()
            ->assertViewHas('openNotes', fn ($notes) => $notes->count() === 5)
            ->assertViewHas('doneNotes', fn ($notes) => $notes->count() === 20);
    }

    public function test_mutations_require_csrf_tokens(): void
    {
        $middleware = PreventRequestForgery::class;
        $this->app->bind($middleware, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $note = AdminNote::create(['body' => 'Keep']);
        $this->actingAs($this->user());
        foreach ($this->endpoints($note) as [$method, $url, $data]) {
            if ($method !== 'GET') {
                $this->call($method, $url, $data)->assertStatus(419);
            }
        }
        $this->assertDatabaseCount('admin_notes', 1);
        self::assertSame('Keep', $note->fresh()->body);
    }

    public function test_unknown_note_returns_not_found(): void
    {
        $this->actingAs($this->user())->get(route('admin.notes.edit', 999))->assertNotFound();
    }

    public function test_migration_rollback_only_removes_notes_table(): void
    {
        $this->user();
        $this->migration()->down();
        self::assertFalse(Schema::hasTable('admin_notes'));
        $this->assertDatabaseCount('users', 1);
        self::assertTrue(Schema::hasTable('audit_logs'));
        $this->migration()->up();
        self::assertTrue(Schema::hasTable('admin_notes'));
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_09_14_120000_create_admin_notes_table.php');
    }

    private function endpoints(AdminNote $note): array
    {
        return [
            ['GET', route('admin.notes.index'), []],
            ['GET', route('admin.notes.edit', $note), []],
            ['POST', route('admin.notes.store'), ['body' => 'Unauthorized']],
            ['PUT', route('admin.notes.update', $note), ['body' => 'Unauthorized']],
            ['PATCH', route('admin.notes.status', $note), ['status' => 'done']],
            ['DELETE', route('admin.notes.destroy', $note), []],
        ];
    }

    private function user(string $role = 'admin'): User
    {
        return User::create([
            'id' => (string) Str::uuid(), 'name' => 'Notes Test',
            'email' => Str::uuid().'@example.test', 'password' => 'not-used',
            'role' => $role, 'is_active' => true, 'credit_balance' => 0,
        ]);
    }
}
