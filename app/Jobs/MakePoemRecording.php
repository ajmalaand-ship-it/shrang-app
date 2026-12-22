<?php

namespace App\Jobs;

use App\Models\MusicLabSong;
use App\Models\User;
use App\Services\AI\PoemMusic;
use App\Services\AI\PoemVoice;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class MakePoemRecording implements ShouldQueue, ShouldBeEncrypted
{
    use Dispatchable, Queueable;

    public int $tries = 1;
    public int $timeout = 600;
    public bool $failOnTimeout = true;

    public function __construct(private string $id, private array $input) {}

    public function handle(PoemVoice $voice, PoemMusic $music): void
    {
        $song = MusicLabSong::findOrFail($this->id);
        if ($song->status !== 'pending') {
            return;
        }
        $owner = User::find($song->admin_id);
        if (!$owner?->isAdmin() || !$owner->is_active) {
            $this->failed();
            return;
        }
        $input = $this->input;
        if (isset($input['voice_source'])) {
            $source = MusicLabSong::where('admin_id', $song->admin_id)->where('status', 'ready')->findOrFail($input['voice_source']);
            $details = PoemVoice::details($source);
            $voiceFile = $details['voice_file'] ?? $source->storage_key;
            $details = ['request' => $details['request'], 'cost' => '$0.000000', 'estimated' => false,
                'marked' => false, 'voice_file' => $voiceFile, 'reused_voice' => true];
            $song->update(['storage_key' => $voiceFile, 'checksum' => hash_file('sha256',
                Storage::disk(config('media.private_disk'))->path($voiceFile)), 'measured_seconds' => $input['seconds']]);
        } else {
            $voice->generate($song, $input);
            if ($song->status !== 'pending') {
                return;
            }
            $details = PoemVoice::details($song);
            $voiceFile = $song->storage_key;
        }

        $details['voice_file'] = $voiceFile;
        $details['voice_seconds'] = $song->measured_seconds;
        $details['level'] = $input['level'];
        $details['music_cost'] = $input['music_cost'];
        $stage = 'music_failed';
        $result = [];
        try {
            if ($input['music'] === 'new') {
                if (PoemMusic::quote() !== $input['music_cost']) {
                    throw new \RuntimeException();
                }
                $details['description'] = $input['description'];
                $music->create($song, $input['description']);
                $details['music_id'] = $song->id;
            } else {
                $details['music_id'] = $input['music_id'];
            }
            $stage = 'mix_failed';
            $voice->archive($song, $details);
            $result = $music->mix($song, $voiceFile, $details['music_id'], $input['level']);
        } catch (Throwable) {
            $details['mix_error'] = $stage;
        }
        $voice->archive($song, $details);
        $song->update($result + ['status' => 'ready']);
    }

    public function failed(?Throwable $error = null): void
    {
        MusicLabSong::whereKey($this->id)->where('status', 'pending')->update(['status' => 'failed']);
    }
}
