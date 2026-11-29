<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminSetting;
use App\Services\AdminSettingsService;
use App\Services\EmailVerificationPolicy;
use App\Services\OwnerAlertRecipient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SettingsController extends Controller
{
    private const GENERAL_SETTING_KEYS = [
        'free_tier_bonus',
        'credit_cost_song',
        'credit_cost_song_30',
        'credit_cost_song_60',
        'credit_cost_song_180',
        'credit_cost_bed',
        'credit_cost_cover',
        'credit_cost_reel',
        'credit_cost_upload',
        'lyrics_max_chars',
        'upload_video_enabled',
        'upload_video_formats',
        'upload_video_max_mb',
    ];

    private const FINANCIAL_INTEGER_KEYS = [
        'free_tier_bonus',
        'credit_cost_song',
        'credit_cost_song_30',
        'credit_cost_song_60',
        'credit_cost_song_180',
        'credit_cost_bed',
        'credit_cost_cover',
        'credit_cost_reel',
        'credit_cost_upload',
    ];

    private const UPLOAD_FORMATS = ['mp4', 'mov', 'webm'];

    public function __construct(private readonly AdminSettingsService $settings) {}

    public function index(): View
    {
        $settings = AdminSetting::whereIn('key', self::GENERAL_SETTING_KEYS)
            ->orderBy('group')
            ->orderBy('key')
            ->get();
        // Show defaults without writing settings during a GET.
        foreach (AdminSettingsService::SONG_LENGTH_COSTS as $seconds => $default) {
            $key = 'credit_cost_song_'.$seconds;
            if (! $settings->contains('key', $key)) {
                $settings->push(new AdminSetting([
                    'key' => $key, 'value' => (string) $default, 'cast' => 'int', 'group' => 'credits',
                    'label' => 'Credits per '.$seconds.'-second song (Create v2)', 'is_public' => false,
                ]));
            }
        }
        $verificationSettings = [
            EmailVerificationPolicy::MASTER => (bool) $this->settings->get(EmailVerificationPolicy::MASTER, false),
            EmailVerificationPolicy::RESTRICT => (bool) $this->settings->get(EmailVerificationPolicy::RESTRICT, true),
            EmailVerificationPolicy::GENERATION => (bool) $this->settings->get(EmailVerificationPolicy::GENERATION, true),
            EmailVerificationPolicy::EXISTING_LOGIN => (bool) $this->settings->get(EmailVerificationPolicy::EXISTING_LOGIN, true),
        ];

        return view('pages.admin.settings.index', [
            'settings' => $settings,
            'verificationSettings' => $verificationSettings,
            'uploadFormats' => self::UPLOAD_FORMATS,
            'ownerAlertEmail' => app(OwnerAlertRecipient::class)->current(),
            'pashtoPreparationEnabled' => $this->settings->pashtoPreparationEnabled(),
            'createV2Enabled' => $this->settings->createV2Enabled(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        if (in_array($request->input('key'), [AdminSettingsService::PASHTO_PREPARATION_KEY, AdminSettingsService::CREATE_V2_KEY], true)) {
            $value = $request->validate(['value' => ['required', 'boolean']])['value'];
            $key = (string) $request->input('key');
            $createV2 = $key === AdminSettingsService::CREATE_V2_KEY;
            AdminSetting::updateOrCreate(['key' => $key], [
                'value' => $value ? '1' : '0', 'cast' => 'bool', 'group' => 'generation',
                'label' => $createV2 ? 'Create Song v2' : 'Pashto pronunciation preparation',
                'description' => $createV2 ? 'OFF keeps the existing Create page for normal users. Admins always preview v2.' : 'OFF uses original lyrics. ON restores the reviewed Singing Version workflow and its possible preparation provider cost.',
                'is_public' => false, 'updated_by' => $request->user()->id,
            ]);
            $this->settings->flush($key);

            return redirect()->route('admin.settings.index')->with('success', $createV2 ? 'Create Song v2 setting updated.' : 'Pashto preparation setting updated.');
        }
        if ($request->input('key') === OwnerAlertRecipient::KEY) {
            $value = $request->validate(['value' => ['required', 'string', 'email:rfc', 'max:254']])['value'];
            try {
                app(OwnerAlertRecipient::class)->save($value, (string) $request->user()->id);
            } catch (\Throwable) {
                return back()->withErrors(['value' => 'The alert email could not be saved. Please try again.']);
            }

            return redirect()->route('admin.settings.index')->with('success', 'Owner Alert Email updated.');
        }
        $key = $request->validate([
            'key' => ['required', 'string', Rule::in(self::GENERAL_SETTING_KEYS), Rule::when(! in_array($request->input('key'), ['credit_cost_song_30', 'credit_cost_song_60', 'credit_cost_song_180'], true), Rule::exists('admin_settings', 'key'))],
        ])['key'];

        $rules = match (true) {
            in_array($key, self::FINANCIAL_INTEGER_KEYS, true) => ['required', 'integer', 'min:0'],
            $key === 'lyrics_max_chars' => ['required', 'integer', 'min:1'],
            $key === 'upload_video_max_mb' => ['required', 'integer', 'min:1'],
            $key === 'upload_video_enabled' => ['required', 'boolean'],
            $key === 'upload_video_formats' => ['required', 'array', 'min:1'],
            default => ['prohibited'],
        };

        $validated = $request->validate(['value' => $rules]);
        $value = $validated['value'];
        if ($key === 'upload_video_formats') {
            $request->validate(['value.*' => ['required', 'string', Rule::in(self::UPLOAD_FORMATS)]]);
            $value = implode(',', self::orderedFormats($value));
        }

        if (in_array($key, ['credit_cost_song_30', 'credit_cost_song_60', 'credit_cost_song_180'], true)) {
            AdminSetting::updateOrCreate(['key' => $key], [
                'value' => (string) $value, 'cast' => 'int', 'group' => 'credits',
                'label' => 'Credits per '.substr($key, strlen('credit_cost_song_')).'-second song (Create v2)',
                'is_public' => false, 'updated_by' => $request->user()->id,
            ]);
            $this->settings->flush($key);
        } else {
            $this->settings->set($key, $value, $request->user()->id);
        }

        return redirect()->route('admin.settings.index')
            ->with('success', 'Setting updated.');
    }

    private static function orderedFormats(array $formats): array
    {
        return array_values(array_filter(
            self::UPLOAD_FORMATS,
            fn (string $format): bool => in_array($format, $formats, true),
        ));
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
