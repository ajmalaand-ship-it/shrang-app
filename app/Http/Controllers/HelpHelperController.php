<?php

namespace App\Http\Controllers;

use App\Models\HelpHelperConversation;
use App\Services\HelpHelper;
use App\Services\HelpHelperSettings;
use App\Services\TurnstileVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

final class HelpHelperController extends Controller
{
    public function ask(Request $request, HelpHelper $helper, HelpHelperSettings $settings, TurnstileVerifier $turnstile): JsonResponse
    {
        $question = $request->validate(['question' => ['required', 'string', 'max:500']])['question'];
        if (! $settings->options()['enabled']) {
            return $this->reply(['status' => 'unavailable', 'answer' => $helper->fallback('unavailable', $question)], 503);
        }
        try {
            if (! $this->verified($request, $turnstile)) {
                return $this->reply(['status' => 'verify', 'answer' => __('ui.helper.verify')], 422);
            }
            $reservation = $helper->reserve($request, $question);
            if ($reservation === null) {
                return $this->reply(['status' => 'limit', 'answer' => $helper->fallback('limit', $question)], 429);
            }
            [$conversation, $model] = $reservation;

            return $this->reply($helper->answer($conversation, $model, $request->user()));
        } catch (\Throwable $error) {
            \Illuminate\Support\Facades\Log::warning('Help helper request failed.', ['exception' => class_basename($error)]);

            return $this->reply(['status' => 'unavailable', 'answer' => $helper->fallback('unavailable', $question)], 503);
        }
    }

    public function feedback(Request $request, HelpHelper $helper, string $id): JsonResponse
    {
        $helpful = $request->validate(['helpful' => ['required', 'boolean']])['helpful'];
        $conversation = $this->conversation($helper, $request, $id);
        $conversation->update(['helpful' => $helpful]);

        return $this->reply(['helpful' => (bool) $helpful]);
    }

    public function contact(Request $request, HelpHelper $helper): RedirectResponse
    {
        $input = $request->validate([
            'conversation' => ['nullable', 'uuid'],
            'question' => ['required_without:conversation', 'nullable', 'string', 'max:500'],
            'status' => ['nullable', 'in:limit,unavailable,verify'],
        ]);
        if ($id = $input['conversation'] ?? null) {
            $conversation = $this->conversation($helper, $request, $id);
            $conversation->update(['handed_off' => true]);
            $question = $conversation->question;
            $answer = $conversation->answer;
        } else {
            $question = $input['question'];
            $answer = $helper->fallback($input['status'] ?? 'unavailable', $question);
        }

        return redirect()->route('support')->with('helper_prefill', "Question:\n".$question."\n\nShrang helper:\n".$answer);
    }

    private function verified(Request $request, TurnstileVerifier $turnstile): bool
    {
        if ($request->user() || $request->session()->get('help_helper_verified')) {
            return true;
        }

        $key = 'help-helper:verify:'.hash_hmac('sha256', $request->session()->getId(), (string) config('app.key'));
        return Cache::lock($key.':lock', 7)->block(6, function () use ($key, $request, $turnstile): bool {
            if (! Cache::get($key)) {
                if (! $turnstile->passes($request->input('turnstile'), $request->ip(), HelpHelper::TURNSTILE_ACTION)) {
                    return false;
                }
                Cache::put($key, true, now()->addMinutes((int) config('session.lifetime')));
            }
            $request->session()->put('help_helper_verified', true);

            return true;
        });
    }

    private function conversation(HelpHelper $helper, Request $request, string $id): HelpHelperConversation
    {
        return HelpHelperConversation::whereKey($id)->where('viewer', $helper->viewer($request))
            ->where('status', '!=', 'pending')->where('created_at', '>=', now()->subDays(90))->firstOrFail();
    }

    private function reply(array $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status)->header('Cache-Control', 'private, no-store');
    }
}
