<?php

namespace App\Http\Controllers\Admin;

use App\Models\AdminSetting;
use App\Support\ListeningTrial;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;

final class ListeningController
{
    private function key(Request $request, int $number): string
    {
        return 'listening.v1.'.$request->user()->id.'.'.$number;
    }

    public function index(Request $request)
    {
        $answers = $tracks = [];
        $first = 5;
        foreach (ListeningTrial::ORDER as $number => $methods) {
            $raw = AdminSetting::where('key', $this->key($request, $number))->value('value');
            $answers[$number] = $raw ? Crypt::decrypt($raw) : [];
            if (!isset($answers[$number]['choice'])) {
                $first = min($first, $number);
            }
            foreach ($methods as $i => $method) {
                $tracks[$number][$i] = ListeningTrial::recording("$number-$i");
            }
        }
        $step = min($first, max(1, $request->integer('q', 1)));

        return response()->view('pages.admin.listening', compact('answers', 'tracks', 'step'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request)
    {
        $number = $request->integer('question');
        abort_unless(isset(ListeningTrial::ORDER[$number]), 404);
        $data = $request->validate([
            'choice' => ['nullable', 'integer', 'between:1,'.match ($number) {3 => 4, 4 => 2, default => 5}],
            'wrong' => ['array', 'max:'.($number <= 2 ? 4 * count(explode(' ', ListeningTrial::TEXT)) : 0)],
            'wrong.*' => ['string', 'distinct', Rule::in(ListeningTrial::positions())],
            'note' => ['nullable', 'string', 'max:'.($number === 4 ? 500 : 0)],
        ]);
        AdminSetting::updateOrCreate(['key' => $this->key($request, $number)], [
            'value' => Crypt::encrypt($data), 'is_public' => false, 'group' => 'music_lab',
            'cast' => 'string', 'label' => __('listening.title', [], 'ps'), 'updated_by' => $request->user()->id,
        ]);

        return response()->noContent();
    }
}
