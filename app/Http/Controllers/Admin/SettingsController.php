<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminSetting;
use App\Services\AdminSettingsService;
use App\Services\EmailVerificationPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function __construct(private readonly AdminSettingsService $settings) {}

    public function index(): View
    {
        $verificationKeys = EmailVerificationPolicy::settingKeys();
        $settings = AdminSetting::whereNotIn('key', ['lyria_song_mode', 'lyria_bed_mode', 'ai_music_provider', 'song_duration_seconds', 'bed_duration_seconds', ...$verificationKeys])->orderBy('group')->orderBy('key')->get();
        $verificationSettings = [
            EmailVerificationPolicy::MASTER => (bool) $this->settings->get(EmailVerificationPolicy::MASTER, false),
            EmailVerificationPolicy::RESTRICT => (bool) $this->settings->get(EmailVerificationPolicy::RESTRICT, true),
            EmailVerificationPolicy::GENERATION => (bool) $this->settings->get(EmailVerificationPolicy::GENERATION, true),
            EmailVerificationPolicy::EXISTING_LOGIN => (bool) $this->settings->get(EmailVerificationPolicy::EXISTING_LOGIN, true),
        ];

        return view('pages.admin.settings.index', compact('settings', 'verificationSettings'));
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'key' => ['required', 'string', 'max:100', Rule::notIn(EmailVerificationPolicy::settingKeys())],
            'value' => ['required', 'string', 'max:1000',
                Rule::when(
                    in_array($request->input('key'), ['lyria_song_mode', 'lyria_bed_mode']),
                    ['in:dev_clip_30,dev_pro_60,dev_pro_180,vertex_002_30']
                )],
        ]);
        $this->settings->set($validated['key'], $validated['value'], $request->user()->id);

        return redirect()->route('admin.settings.index')
            ->with('success', 'Setting updated.');
    }

    public function updateEmailVerification(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            EmailVerificationPolicy::MASTER => ['required', 'boolean'],
            EmailVerificationPolicy::RESTRICT => ['required', 'boolean'],
            EmailVerificationPolicy::GENERATION => ['required', 'boolean'],
            EmailVerificationPolicy::EXISTING_LOGIN => ['required', 'boolean'],
        ]);

        $definitions = [
            EmailVerificationPolicy::MASTER => 'Email Verification',
            EmailVerificationPolicy::RESTRICT => 'Restrict Unverified Users',
            EmailVerificationPolicy::GENERATION => 'Require Verification for AI Generation',
            EmailVerificationPolicy::EXISTING_LOGIN => 'Allow Existing Unverified Users to Sign In for Verification',
        ];

        DB::transaction(function () use ($validated, $definitions, $request): void {
            foreach ($definitions as $key => $label) {
                AdminSetting::updateOrCreate(['key' => $key], [
                    'value' => $validated[$key] ? '1' : '0',
                    'cast' => 'bool',
                    'group' => 'verification',
                    'label' => $label,
                    'is_public' => false,
                    'updated_by' => $request->user()->id,
                    'updated_at' => now(),
                ]);
                $this->settings->flush($key);
            }

            if ($validated[EmailVerificationPolicy::MASTER]
                && ! AdminSetting::where('key', EmailVerificationPolicy::ACTIVATED_AT)->exists()) {
                AdminSetting::create([
                    'key' => EmailVerificationPolicy::ACTIVATED_AT,
                    'value' => now()->toIso8601String(),
                    'cast' => 'string',
                    'group' => 'verification',
                    'label' => 'Email Verification First Activated At',
                    'is_public' => false,
                    'updated_by' => $request->user()->id,
                    'updated_at' => now(),
                ]);
                $this->settings->flush(EmailVerificationPolicy::ACTIVATED_AT);
            }
        });

        return redirect()->route('admin.settings.index')
            ->with('success', 'Email verification settings updated.');
    }
}
