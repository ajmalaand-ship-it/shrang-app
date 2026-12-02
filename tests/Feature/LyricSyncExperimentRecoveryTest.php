<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\LyricSyncExperiment;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class LyricSyncExperimentRecoveryTest extends TestCase
{
    public function test_review_template_compiles_to_valid_php(): void
    {
        $path = sys_get_temp_dir().'/lyric-sync-view-'.bin2hex(random_bytes(8)).'.php';
        try {
            File::put($path, app('blade.compiler')->compileString(File::get(resource_path('views/pages/admin/lyric-sync-test.blade.php'))));
            $process = new \Symfony\Component\Process\Process([PHP_BINARY, '-l', $path]);
            $process->run();
            $this->assertTrue($process->isSuccessful(), 'The experimental review template must compile to valid PHP.');
        } finally {
            File::delete($path);
        }
    }

    public function test_interrupted_results_do_not_hide_completed_results_or_modify_evidence(): void
    {
        $directory = sys_get_temp_dir().'/lyric-sync-recovery-'.bin2hex(random_bytes(8));
        File::makeDirectory($directory, 0700, true);
        try {
            $user = (new User)->forceFill(['id' => 'synthetic-owner', 'role' => 'admin', 'is_active' => true]);
            File::put($directory.'/manifest.json', json_encode([
                'owner_id' => $user->id,
                'songs' => [['key' => 'song-1', 'clip_id' => 'private', 'asset_id' => 'private', 'created_at' => 'private']],
            ], JSON_THROW_ON_ERROR));
            $complete = ['status' => 'success', 'segments' => [['line_id' => 1, 'start' => 0, 'end' => 1]]];
            File::put($directory.'/song-1-A.json', json_encode($complete, JSON_THROW_ON_ERROR));
            File::put($directory.'/song-1-B.json', '');
            $experiment = new LyricSyncExperiment($directory);
            $song = $experiment->songs($user)[0];
            $this->assertSame($complete, $song['methods']['A']);
            $this->assertSame(['status' => 'error', 'error_code' => 'alignment_result_incomplete', 'segments' => []], $song['methods']['B']);
            $this->assertSame(['status' => 'pending', 'segments' => []], $song['methods']['C']);
            $this->assertArrayNotHasKey('clip_id', $song);
            $this->assertArrayNotHasKey('asset_id', $song);
            $this->assertSame('', File::get($directory.'/song-1-B.json'));
            File::put($directory.'/song-1-B.json', '{"status":');
            $this->assertSame('alignment_result_incomplete', $experiment->songs($user)[0]['methods']['B']['error_code']);
            $this->assertSame('{"status":', File::get($directory.'/song-1-B.json'));
            $this->assertSame($complete, json_decode(File::get($directory.'/song-1-A.json'), true, 512, JSON_THROW_ON_ERROR));
        } finally {
            File::deleteDirectory($directory);
        }
    }
}
