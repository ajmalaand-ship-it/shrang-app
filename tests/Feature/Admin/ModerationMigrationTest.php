<?php

namespace Tests\Feature\Admin;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class ModerationMigrationTest extends TestCase
{
    public function test_single_forward_migration_creates_nullable_evidence_and_active_existing_clips_without_backfill(): void
    {
        $this->assertIsolatedTestDatabase();
        (require database_path('migrations/2026_12_14_010000_create_music_lab_songs_table.php'))->up();
        Schema::create('clips', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->timestamps();
        });
        DB::table('clips')->insert(['id' => '00000000-0000-0000-0000-000000000001', 'created_at' => now(), 'updated_at' => now()]);
        $migration = require database_path('migrations/2026_09_02_010000_create_clip_reports_and_add_clip_moderation.php');
        $migration->up();
        foreach (['id', 'reporter_user_id', 'reported_clip_id', 'reason', 'details', 'status', 'open_dedupe_key', 'reviewed_by_admin_id', 'reviewed_at', 'resolved_by_admin_id', 'resolved_at', 'decision', 'moderator_note', 'restored_by_admin_id', 'restored_at', 'restore_reason', 'created_at', 'updated_at'] as $column) {
            self::assertTrue(Schema::hasColumn('clip_reports', $column), $column);
        }
        foreach (['moderation_status', 'moderation_report_id', 'moderated_by_admin_id', 'moderation_reason', 'moderated_at'] as $column) {
            self::assertTrue(Schema::hasColumn('clips', $column), $column);
        }
        $clip = DB::table('clips')->first();
        self::assertSame('active', $clip->moderation_status);
        self::assertNull($clip->moderation_report_id);
        self::assertNull($clip->moderated_by_admin_id);
        self::assertNull($clip->moderation_reason);
        self::assertNull($clip->moderated_at);
        self::assertSame(0, DB::table('clip_reports')->count());
        $migration->down();
        self::assertFalse(Schema::hasTable('clip_reports'));
        self::assertFalse(Schema::hasColumn('clips', 'moderation_status'));
    }
}
