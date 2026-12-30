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
    private const GENERAL_SETTING_KEYS = ['lyrics_max_chars','upload_video_enabled','upload_video_formats','upload_video_max_mb'];

    private const UPLOAD_FORMATS = ['mp4', 'mov', 'webm'];

    public function __construct(private readonly AdminSettingsService $settings) {}

    public function index(): View
    {
        $settings = AdminSetting::whereIn('key', self::GENERAL_SETTING_KEYS)
            ->orderBy('group')
            ->orderBy('key')
            ->get();
        $pricingSettings=[];
        foreach(\App\Services\PricingService::DEFAULTS as $key=>$default){
            $pricingSettings[$key]=['value'=>$this->settings->get($key,$default),'label'=>$key === 'credit_cost_song_240' ? __('changes.four') : __('ui.pricing_labels.'.$key)];
        }
        $settings=$settings->reject(fn($s)=>array_key_exists($s->key,\App\Services\PricingService::DEFAULTS));
        $verificationSettings = [
            EmailVerificationPolicy::MASTER => (bool) $this->settings->get(EmailVerificationPolicy::MASTER, false),
            EmailVerificationPolicy::RESTRICT => (bool) $this->settings->get(EmailVerificationPolicy::RESTRICT, true),
            EmailVerificationPolicy::GENERATION => (bool) $this->settings->get(EmailVerificationPolicy::GENERATION, true),
            EmailVerificationPolicy::EXISTING_LOGIN => (bool) $this->settings->get(EmailVerificationPolicy::EXISTING_LOGIN, true),
        ];

        return view('pages.admin.settings.index', [
            'settings' => $settings,
            'pricingSettings' => $pricingSettings,
            'verificationSettings' => $verificationSettings,
            'uploadFormats' => self::UPLOAD_FORMATS,
            'ownerAlertEmail' => app(OwnerAlertRecipient::class)->current(),
            'createV2Enabled' => $this->settings->createV2Enabled(),
            'lyricReelTemplates' => array_map(fn ($template) => $this->settings->reelTemplateEnabled($template),
                array_keys(\App\Services\Reels\ReelTemplates::LYRICS)),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $key = $request->input('key');
        if (!in_array($key, [AdminSettingsService::CREATE_V2_KEY, AdminSettingsService::CREATE_STEPS, \App\Services\StudioAccess::ALL, \App\Services\StudioAccess::KEY, 'lyrics_max_chars'], true)) {
            return $this->save($request);
        }
        return DB::transaction(function () use ($request, $key) {
            AdminSetting::where('key', $key)->lockForUpdate()->first();
            $default = $key === 'lyrics_max_chars' ? 3000 : false;
            $before = $this->settings->get($key, $default);
            $response = $this->save($request);
            $after = $this->settings->get($key, $default);
            if ((int)$before !== (int)$after) {
                \App\Models\AuditLog::create(['actor_id'=>$request->user()->id, 'actor_type'=>'admin',
                    'action'=>'ai.settings.updated','target_type'=>'ai_settings','before'=>[$key=>$before],
                    'after'=>[$key=>$after],'created_at'=>now()]);
            }
            return $request->has('from_songs') ? back()->with('success', __('admin_sections.saved')) : $response;
        });
    }

    private function save(Request $request): RedirectResponse
    {
        foreach (\App\Services\Reels\ReelScenes::PRICES as $style => $_) {
            $key = $request->input('key');
            if ($key==='preview_'.$style.'_price' && isset(\App\Services\Reels\ReelScenes::PREVIEW_PRICES[$style])) {
                $value=$request->validate(['value'=>'required|integer|min:1|max:1000000'])['value'];
                AdminSetting::updateOrCreate(['key'=>$key],['value'=>(string)$value,'cast'=>'int','group'=>'generation',
                    'label'=>__('scenes.'.$style,[],'en'),'is_public'=>false,'updated_by'=>$request->user()->id]);
                $this->settings->flush($key);
                return back()->with('success',__('admin_settings.saved'));
            }
            if (in_array($key, [$style.'_price', $style.'_everyone'], true)) {
                $price = $key === $style.'_price';
                $value = $request->validate(['value' => $price ? 'required|integer|min:1|max:1000000' : 'required|boolean'])['value'];
                AdminSetting::updateOrCreate(['key' => $key], [
                    'value' => (string) (int) $value, 'cast' => $price ? 'int' : 'bool', 'group' => 'generation',
                    'label' => __('scenes.'.$style, [], 'en'), 'is_public' => false, 'updated_by' => $request->user()->id,
                ]);
                $this->settings->flush($key);

                return back()->with('success', __('admin_settings.saved'));
            }
        }
        if ($request->input('key') === AdminSettingsService::INDEX_NOW) {
            $value = $request->validate(['value' => ['required', 'boolean']])['value'];
            AdminSetting::updateOrCreate(['key' => AdminSettingsService::INDEX_NOW], [
                'value' => $value ? '1' : '0', 'cast' => 'bool', 'group' => 'general',
                'label' => __('admin_settings.indexnow'), 'is_public' => false, 'updated_by' => $request->user()->id,
            ]);
            $this->settings->flush(AdminSettingsService::INDEX_NOW);

            return redirect()->route('admin.settings.index')->with('success', __('admin_settings.saved'));
        }

        if ($request->input('key') === \App\Models\CreditGift::EVERYONE) {
            $value = $request->validate(['value' => ['required', 'boolean']])['value'];
            $key = $request->input('key');
            AdminSetting::updateOrCreate(['key' => $key], [
                'value' => $value ? '1' : '0', 'cast' => 'bool', 'group' => 'general',
                'label' => __('admin_payments.gift_everyone'), 'is_public' => false,
                'updated_by' => $request->user()->id,
            ]);
            $this->settings->flush($key);

            return redirect()->route('admin.settings.index')->with('success', __('admin_payments.gift_saved'));
        }

        if ($request->input('key') === \App\Services\LegalSettings::LIVE) {
            $value = $request->validate(['value' => ['required', 'boolean']])['value'];
            $key = \App\Services\LegalSettings::LIVE;
            DB::transaction(function () use ($value, $key, $request): void {
                AdminSetting::updateOrCreate(['key' => $key], [
                    'value' => $value ? '1' : '0', 'cast' => 'bool', 'group' => 'general',
                    'label' => 'New legal pages live', 'is_public' => false, 'updated_by' => $request->user()->id,
                ]);
            });
            $this->settings->flush($key);

            return redirect()->route('admin.settings.index')->with('success', 'Legal setting updated.');
        }

        $templates = \App\Services\Reels\ReelTemplates::LYRICS;
        $keys = array_map(\App\Services\Reels\ReelTemplates::setting(...), array_keys($templates));
        $settingIndex = array_search($request->input('key'), $keys, true);
        if ($settingIndex !== false) {
            $key = $keys[$settingIndex];
            $label = array_values($templates)[$settingIndex].' template';
            $value = $request->validate(['value' => ['required', 'boolean']])['value'];
            AdminSetting::updateOrCreate(['key' => $key], [
                'value' => $value ? '1' : '0', 'cast' => 'bool', 'group' => 'generation',
                'label' => $label, 'is_public' => false, 'updated_by' => $request->user()->id,
            ]);
            $this->settings->flush($key);

            return redirect()->route('admin.settings.index')->with('success', $label.' setting updated.');
        }
        if (is_string($request->input('key')) && array_key_exists($request->input('key'), \App\Services\SignupBonusService::LIMITS)) {
            $key = $request->input('key');
            $value = (int) $request->validate(['value' => ['required', 'integer', 'min:0', 'max:1000000']])['value'];
            DB::transaction(function () use ($key, $value, $request) {
                $row = AdminSetting::firstOrCreate(['key' => $key], ['value' => (string) \App\Services\SignupBonusService::LIMITS[$key], 'cast' => 'int', 'group' => 'auth', 'label' => $key, 'is_public' => false]);
                $row = AdminSetting::whereKey($row->id)->lockForUpdate()->firstOrFail();
                $before = (int) $row->value;
                $this->settings->set($key, $value, (string) $request->user()->id);
                \App\Models\AuditLog::create(['actor_id' => $request->user()->id, 'actor_type' => 'admin', 'action' => 'signup_bonus.setting.updated', 'target_type' => 'setting', 'before' => [$key => $before], 'after' => [$key => $value], 'created_at' => now()]);
                DB::afterCommit(fn () => $this->settings->flush($key));
            });

            return redirect()->route('admin.settings.index')->with('success', 'Signup bonus protection updated.');
        }
        if (is_string($request->input('key')) && array_key_exists($request->input('key'), \App\Services\PricingService::DEFAULTS)) {
            $value=$request->validate(['value'=>['required','integer','min:0','max:1000000']])['value'];
            $this->settings->setPricing((string)$request->input('key'),(int)$value,(string)$request->user()->id);
            return redirect()->route('admin.settings.index')->with('success',__('ui.pricing_live.saved'));
        }
        if (in_array($request->input('key'), [AdminSettingsService::CREATE_V2_KEY, AdminSettingsService::CREATE_STEPS, \App\Services\StudioAccess::ALL, \App\Services\StudioAccess::KEY, \App\Services\Reels\ReelTemplates::AUDIENCE], true)) {
            $master = $request->input('key') === \App\Services\StudioAccess::ALL;
            if ($master && $request->boolean('value')) $request->validate(['confirm_open'=>'accepted']);
            $picture = $request->input('key') === \App\Services\Reels\ReelTemplates::AUDIENCE;
            $steps = $picture || $request->input('key') === AdminSettingsService::CREATE_STEPS;
            $value = $request->validate(['value' => ['required', 'boolean']])['value'];
            $key = (string) $request->input('key');
            AdminSetting::updateOrCreate(['key' => $key], [
                'value' => $value ? '1' : '0', 'cast' => 'bool', 'group' => 'generation',
                'label' => $master ? __('changes.open', [], 'en') : ($key === \App\Services\StudioAccess::KEY ? __('workspace.switch', [], 'en') : ($steps ? __($picture ? 'ui.reel_template_labels.switch' : 'steps.switch', [], 'en') : 'Create Song v2')),
                'description' => $master || $steps ? null : 'OFF keeps the existing Create page for normal users. Admins always preview v2.',
                'is_public' => false, 'updated_by' => $request->user()->id,
            ]);
            $this->settings->flush($key);

            return redirect()->route('admin.settings.index')->with('success', $master || $steps ? __('ui.pricing_live.saved') : 'Create Song v2 setting updated.');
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
            'key' => ['required', 'string', Rule::in(self::GENERAL_SETTING_KEYS), Rule::exists('admin_settings', 'key')],
        ])['key'];

        $rules = match (true) {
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

        $this->settings->set($key, $value, $request->user()->id);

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
