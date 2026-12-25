<?php

namespace App\Jobs;

use App\Models\MusicLabSong;
use App\Models\User;
use App\Services\AI\AIUsageTracker;
use App\Services\AI\LyriaProvider;
use App\Services\AI\MusicLab;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Throwable;

final class MakeLabSong implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;
    public int $timeout = 420;
    public bool $failOnTimeout = true;

    public function __construct(private string $id) {}

    public function handle(LyriaProvider $provider, MusicLab $lab, AIUsageTracker $usage): void
    {
        $song = MusicLabSong::whereKey($this->id)->where('status', 'pending')->first();
        if (!$song || !$song->isLyriaTrial()) {
            return;
        }
        $owner = User::find($song->admin_id);
        if (!$owner?->is_active || !$owner->isAdmin()) {
            $this->failed();
            return;
        }
        $data = $song->trial();
        $start = hrtime(true);
        $response = $provider->laboratory($song, $data['model'], $data['sent']);
        $data['actual'] = $response['reported_model_identity'] ?? $data['model'];
        $success = $response['status'] === 'done';
        $data['edit'] = $response['lyria_edit'] ?? null;
        $data['reason'] = $success ? 'audio' : match ($response['error_category'] ?? $response['error'] ?? '') {
            'copyright', 'provider_rejected' => 'refused',
            'provider_rate_limited' => 'busy',
            'no_audio' => 'empty',
            'timeout', 'provider_network' => 'timeout',
            default => 'blocked',
        };
        $song->update(['source' => json_encode($data, JSON_THROW_ON_ERROR)]);
        if (empty($response['provider_request_blocked'])) {
            $usage->track([
                'user_id' => $song->admin_id, 'provider' => 'lyria', 'model' => $data['model'],
                'capability' => 'song', 'provider_exposure_key' => $response['provider_exposure_key'] ?? null,
                'duration_seconds' => $song->seconds, 'latency_ms' => (int) ((hrtime(true) - $start) / 1e6),
                'provider_cost_usd' => $success ? $data['cost'] : null, 'status' => $success ? 'success' : 'error',
                'error_code' => $response['error'] ?? null,
            ]);
        }
        if ($success) {
            $lab->storeRecording($song, $response);
        } else {
            $this->failed();
        }
    }

    public function failed(?Throwable $error = null): void
    {
        MusicLabSong::whereKey($this->id)->where('status', 'pending')->update(['status' => 'failed']);
    }
}
