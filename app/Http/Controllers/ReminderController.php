<?php

namespace App\Http\Controllers;

use App\Jobs\SendReminder;
use App\Models\AdminSetting;
use App\Models\User;
use App\Services\EmailExamples;
use App\Services\MailReputation;
use App\Services\Reminders;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Resend\WebhookSignature;

class ReminderController extends Controller
{
    private function tested(Request $request): bool
    {
        return DB::table('email_sends')->where('type', 'preview')
            ->where('user_id', $request->user()->id)
            ->where('recipient', Reminders::hash($request->user()->email))
            ->whereNotNull('sent_at')->exists();
    }

    public function admin(Request $r)
    {
        abort_unless(Schema::hasTable('reminder_settings'), 503);
        $lang = $r->query('language', 'en');
        abort_unless(is_string($lang) && array_key_exists($lang, config('interface.locales')), 404);
        $settings = Reminders::settings();
        // Compare the same group of sent reminders for each delivery metric.
        $now = now();
        $activity = DB::table('email_sends')->whereIn('type', Reminders::TYPES)
            ->select('type')->groupBy('type')
            ->selectRaw('count(case when sent_at >= ? then 1 end) as today', [$now->copy()->startOfDay()])
            ->selectRaw('count(case when sent_at >= ? and delivered_at is not null then opened_at end) as delivered_opens', [$now->copy()->subDays(7)])
            ->selectRaw('count(case when sent_at >= ? and delivered_at is not null then clicked_at end) as delivered_clicks', [$now->copy()->subDays(7)])
            ->selectRaw('count(case when unsubscribed_at >= ? then 1 end) as opt_outs', [$now->copy()->subDays(7)]);
        foreach (Reminders::EVENTS as $event) {
            $activity->selectRaw("count({$event}_at) as {$event}_all");
            foreach ([7, 30] as $days) {
                $activity->selectRaw("count(case when sent_at >= ? then {$event}_at end) as {$event}_{$days}", [$now->copy()->subDays($days)]);
            }
        }
        $stats = $activity->get()->keyBy('type');
        $delivered = $stats->sum('delivered_7');
        $summary = [
            'today' => $stats->sum('today'),
            'opened' => $delivered ? round(100 * $stats->sum('delivered_opens') / $delivered, 1).'%' : '—',
            'clicked' => $delivered ? round(100 * $stats->sum('delivered_clicks') / $delivered, 1).'%' : '—',
            'unsubscribed' => $stats->sum('opt_outs'),
        ];

        $examples = [];
        foreach ([...Reminders::TYPES, ...array_keys(EmailExamples::ACCOUNT)] as $type) {
            $mail = EmailExamples::example($r->user(), $settings, $type, $lang);
            $examples[$type] = ['html' => $mail->render(), 'title' => $mail->subject];
        }

        return view('pages.admin.email', ['runs' => app(Reminders::class)->report(true), 'undeliverable' => MailReputation::countUndeliverable(), 'reputation' => app(MailReputation::class)->metrics(), 'examples' => $examples, 'tested' => $this->tested($r), 'lang' => $lang, 'settings' => $settings, 'stats' => $stats, 'summary' => $summary]);
    }

    public function save(Request $r)
    {
        abort_if($r->has('preview') && ! app()->environment('testing') && config('queue.default') === 'sync', 503);
        $d = $r->validate(['language' => ['required', Rule::in(array_keys(config('interface.locales')))], 'cap' => 'required|integer|min:0|max:100000', 'we_miss_you_cap' => 'sometimes|required|integer|min:0|max:'.Reminders::MAX_MISS_YOU, 'address' => 'nullable|string|max:255', 'enabled' => 'sometimes|array', 'enabled.*' => Rule::in(Reminders::TYPES), 'texts' => 'required|array:'.implode(',', Reminders::TYPES).'|size:4', 'texts.*' => 'required|array:0,1,2|size:3', 'texts.*.0' => ['required', 'string', 'max:150', 'not_regex:/[\r\n]/'], 'texts.*.1' => 'required|string|max:1500', 'texts.*.2' => 'required|string|max:60', 'preview' => ['sometimes', Rule::in([...Reminders::TYPES, ...array_keys(EmailExamples::ACCOUNT)])]]);
        $purchase = $r->validate([
            'purchase' => 'sometimes|array:0,1,2,3,4,5,6,7|size:8',
            'purchase.*' => ['required', 'string', 'max:500'],
            'purchase.0' => ['sometimes', 'required', 'string', 'max:150', 'not_regex:/[\r\n]/'],
        ])['purchase'] ?? null;
        $enabled = array_values(array_diff($d['enabled'] ?? [], ['verify_reminder']));
        $preview = $d['preview'] ?? null;
        if ($preview === 'verify_reminder') {
            throw ValidationException::withMessages(['preview' => __('email_admin.retired')]);
        }
        $marketingPreview = in_array($preview, Reminders::TYPES, true);
        $sending = $r->boolean('sending_enabled');
        if (($marketingPreview || (! $preview && $sending)) && ! Reminders::senderReady()) {
            throw ValidationException::withMessages(['sending_enabled' => __('email_admin.not_ready')]);
        }
        if ($marketingPreview || ($enabled && $sending && ! $preview) || array_intersect($enabled, ['unfinished_purchase', 'we_miss_you'])) {
            $r->validate(['address' => 'required|string|min:8']);
        }
        DB::transaction(function () use ($d, $enabled, $sending, $r, $purchase) {
            $settings = Reminders::settings(true);
            $texts = $settings->texts;
            if ($purchase !== null && ($r->boolean('save_purchase') || ($d['preview'] ?? null) === 'purchase-thanks')) {
                $texts[$d['language']]['purchase-thanks'] = $purchase;
                DB::table('reminder_settings')->where('id', 1)->update(['texts' => json_encode($texts)]);

                return;
            }
            if (isset($d['preview'])) {
                $sending = (bool) $settings->sending_enabled;
            } elseif ($sending && ! $settings->sending_enabled && ! $this->tested($r)) {
                throw ValidationException::withMessages(['sending_enabled' => __('reminders.test_first')]);
            }
            if ($sending && app(MailReputation::class)->unsafe()) {
                throw ValidationException::withMessages(['sending_enabled' => __('email_admin.bounce_rate').' / '.__('email_admin.complaint_rate')]);
            }
            if (isset($d['we_miss_you_cap'])) {
                AdminSetting::updateOrCreate(['key' => Reminders::MISS_YOU_CAP_KEY], [
                    'value' => (string) $d['we_miss_you_cap'], 'cast' => 'int', 'group' => 'email',
                    'label' => __('email_admin.we_miss_you'), 'updated_by' => $r->user()->id,
                ]);
            }
            $texts[$d['language']] = $d['texts'] + ($texts[$d['language']] ?? []);
            DB::table('reminder_settings')->where('id', 1)->update(['sending_enabled' => $sending, 'cap' => $d['cap'], 'address' => $d['address'] ?? null, 'enabled' => json_encode(array_values($enabled)), 'texts' => json_encode($texts)]);
        });
        if (isset($d['preview'])) {
            $reference = (string) Str::uuid();
            Cache::put(SendReminder::statusKey($r->user()->id, $reference), 'sending', now()->addMinutes(15));
            SendReminder::dispatch($r->user()->id, $d['preview'], $reference, Reminders::hash($r->user()->email), true, $d['language']);

            return redirect()->route('admin.email', ['language' => $d['language'], 'test' => $reference]);
        }

        return redirect()->route('admin.email', ['language' => $d['language']])->with('reminder_status', 'saved');
    }

    public function result(Request $request, string $id)
    {
        $status = Cache::get(SendReminder::statusKey($request->user()->id, $id));
        abort_unless(is_string($status), 404);
        $message = str_starts_with($status, 'resend:') ? __('email_admin.provider_error', ['reason' => substr($status, 7)])
            : __('email_admin.'.$status, ['email' => $request->user()->email]);

        return response()->json(['message' => $message, 'pending' => $status === 'sending', 'ok' => $status === 'accepted'])->header('Cache-Control', 'private, no-store');
    }

    public function preferences(Request $r, string $id)
    {
        $send = DB::table('email_sends')->find($id);
        abort_unless($send, 404);
        $u = User::find($send->user_id);
        $stop = $r->isMethod('post') || ($r->isMethod('get') && ! $r->isMethod('head') && $r->query('stop') === '1');
        if ($stop && $send->type !== 'preview') {
            DB::transaction(function () use ($send, $id) {
                foreach ([$send->user_id, $send->recipient] as $identity) {
                    DB::table('email_suppressions')->insertOrIgnore(['identity' => $identity, 'reason' => 'unsubscribe', 'created_at' => now()]);
                }
                DB::table('email_sends')->where('id', $id)->whereNull('unsubscribed_at')->update(['unsubscribed_at' => now()]);
            });
        }
        $lang = $r->query('lang') ?? $u?->interface_language ?? $u?->preferredLocale() ?? 'en';
        if (! config("interface.locales.$lang")) {
            $lang = 'en';
        }
        $profile = config("interface.locales.$lang");
        $off = ($send->type === 'preview' && $stop) || DB::table('email_suppressions')->whereIn('identity', [$send->user_id, $send->recipient])->exists();

        return response()->view('emails.preferences', compact('lang', 'profile', 'off'))->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function webhook(Request $r)
    {
        $key = config('services.resend.webhook_secret');
        abort_unless(filled($key), 503);
        try {
            WebhookSignature::verify($r->getContent(), ['svix-id' => $r->header('svix-id'), 'svix-timestamp' => $r->header('svix-timestamp'), 'svix-signature' => $r->header('svix-signature')], $key);
        } catch (\Throwable) {
            abort(403);
        }
        $event = $r->json('type');
        $id = $r->json('data.email_id');
        abort_unless(is_string($id) && filled($id), 422);
        if (in_array($event, ['email.bounced', 'email.complained', 'email.suppressed'], true)) {
            $addresses = (array) $r->json('data.to');
            // A message-level bounce cannot identify one failed mailbox in a group.
            $kind = $event === 'email.bounced' && count($addresses) === 1
                ? strtolower((string) $r->json('data.bounce.type')) : '';
            foreach ($addresses as $email) {
                if (is_string($email) && filled($email)) {
                    MailReputation::suppress($email, $event, $kind === 'permanent', $kind === 'transient' ? $id : null);
                }
            }
        }
        if (in_array($event, ['email.sent', 'email.delivered', 'email.opened', 'email.clicked', 'email.bounced'], true)) {
            $field = substr($event, 6).'_at';
            DB::table('email_sends')->where('provider_id', $id)->whereNull($field)->update([$field => now()]);
        }

        if (in_array($event, ['email.sent', 'email.delivered', 'email.bounced', 'email.complained'], true)) {
            app(MailReputation::class)->record($id, $event, $r->json('data.created_at'), $r->json('data.from'));
        }

        return response()->noContent();
    }
}
