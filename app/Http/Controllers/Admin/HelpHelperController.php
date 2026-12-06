<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HelpHelperConversation;
use App\Services\AdminSettingsService;
use App\Services\HelpHelperSettings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class HelpHelperController extends Controller
{
    public function index(Request $request, HelpHelperSettings $settings)
    {
        $options = $settings->options();
        $notAnswered = $request->boolean('not_answered');
        $conversations = HelpHelperConversation::with('article.topic')->where('created_at', '>=', now()->subDays(90))
            ->when($notAnswered, fn ($query) => $query->whereIn('status', ['handoff', 'unavailable']))
            ->latest()->orderByDesc('id')->paginate(25)->withQueryString();
        $today = HelpHelperConversation::where('day', today()->toDateString());
        $usage = (clone $today)->count();
        $estimate = (clone $today)->sum('estimated_microusd') / 1000000;
        $measured = $today->whereNotNull('estimated_microusd')->count();

        return view('pages.admin.help.helper', compact('options', 'notAnswered', 'conversations', 'usage', 'estimate', 'measured'));
    }

    public function update(Request $request, AdminSettingsService $settings)
    {
        $options = $request->validate([
            'enabled' => ['required', 'boolean'],
            'model' => ['required', Rule::in(array_keys(HelpHelperSettings::MODELS))],
            'member_limit' => ['required', 'integer', 'min:1', 'max:2000'],
            'visitor_limit' => ['required', 'integer', 'min:1', 'max:2000'],
            'global_limit' => ['required', 'integer', 'min:1', 'max:20000'],
        ]);
        $options['enabled'] = (bool) $options['enabled'];
        $settings->set(HelpHelperSettings::KEY, $options, (string) $request->user()->id);

        return redirect()->route('admin.help.helper.index')->with('success', 'Helper settings saved.');
    }
}
