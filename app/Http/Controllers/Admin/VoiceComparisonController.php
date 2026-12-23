<?php

namespace App\Http\Controllers\Admin;

use App\Models\AdminSetting;
use App\Models\MusicLabSong;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class VoiceComparisonController
{
    // https://docs.cloud.google.com/text-to-speech/docs/gemini-tts#voice_options
    public const GROUPS = [
        'male' => ['Achird', 'Algenib', 'Algieba', 'Alnilam', 'Charon', 'Enceladus', 'Fenrir', 'Iapetus',
            'Orus', 'Puck', 'Rasalgethi', 'Sadachbia', 'Sadaltager', 'Schedar', 'Umbriel', 'Zubenelgenubi'],
        'female' => ['Achernar', 'Aoede', 'Autonoe', 'Callirrhoe', 'Despina', 'Erinome', 'Gacrux',
            'Kore', 'Laomedeia', 'Leda', 'Pulcherrima', 'Sulafat', 'Vindemiatrix', 'Zephyr'],
    ];

    public const TEXT = 'پرون ماښام مې مور د کوټې په کړکۍ کې ناسته وه. سپوږمۍ راختلې وه او د ځنګله پاڼې په وږمه کې ښورېدې. ما ورته وویل: مورې، ژوند څومره ښکلی دی! هغې په موسکا زما پر ټنډه لاس کېښود او ویې ویل: زویه، خپله ژبه مه هېروه؛ په همدې ژبه مې درته لومړۍ سندره ویلې ده.';

    public static function identity(string $voice, int $attempt): string
    {
        return hash('sha256', "ps-memory-v1:$voice:$attempt");
    }

    private const PREFIX = 'lab.ps_memory.';
    public const RATINGS = ['good', 'maybe', 'no'];

    private static function groups(): array
    {
        $groups = self::GROUPS;
        foreach (PronunciationComparison::VERSIONS as $version) {
            $groups[$version] = array_map(fn ($v) => $version.'-'.$v, PronunciationComparison::VOICES);
        }

        return $groups;
    }

    public function index()
    {
        $groups = self::groups();
        $keys = [];
        foreach (array_merge(...array_values($groups)) as $voice) {
            $keys[$voice] = [self::identity($voice, 2), self::identity($voice, 1)];
        }
        $songs = MusicLabSong::whereIn('exposure_key', array_merge(...array_values($keys)))->get()->keyBy('exposure_key');
        $reviews = AdminSetting::whereIn('key', array_map(fn ($v) => self::PREFIX.$v, array_keys($keys)))->pluck('value', 'key');
        $rows = [];
        foreach ($keys as $voice => [$retry, $first]) {
            $rows[$voice] = [
                'song' => $songs->get($retry) ?? $songs->get($first),
                'review' => json_decode($reviews->get(self::PREFIX.$voice, '{}'), true),
            ];
        }

        $passages = [];
        foreach (PronunciationComparison::VERSIONS as $version) {
            foreach ($groups[$version] as $id) {
                if ($song = $rows[$id]['song']) {
                    $passages[$version] = PronunciationComparison::highlight($song->source);
                    break;
                }
            }
            if (!isset($passages[$version])) {
                unset($groups[$version]);
            }
        }

        return view('pages.admin.compare-voices', compact('groups', 'rows', 'passages') + ['text' => self::TEXT, 'ratings' => self::RATINGS]);
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            'voice' => ['required', 'string', Rule::in(array_merge(...array_values(self::groups())))],
            'rating' => ['present', 'nullable', 'string', Rule::in(self::RATINGS)],
            'note' => ['present', 'nullable', 'string', 'max:300'],
        ]);
        AdminSetting::updateOrCreate(['key' => self::PREFIX.$data['voice']], [
            'value' => json_encode(['rating' => $data['rating'], 'note' => $data['note']], JSON_THROW_ON_ERROR),
            'group' => 'music_lab', 'cast' => 'json', 'label' => $data['voice'],
            'is_public' => false, 'updated_by' => $request->user()->id,
        ]);

        return response()->noContent();
    }
}
