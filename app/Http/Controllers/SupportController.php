<?php

namespace App\Http\Controllers;

use App\Models\SupportMessage;
use App\Services\SupportInbox;
use App\Services\TurnstileVerifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SupportController extends Controller
{
    public function store(Request $request, SupportInbox $inbox, TurnstileVerifier $turnstile): RedirectResponse
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:100', 'not_regex:/[\x00-\x1F\x7F]/'],
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'subject' => ['required', 'string', Rule::in(SupportMessage::SUBJECTS)],
            'message' => ['required', 'string', 'min:10', 'max:2000'],
            'song_link' => ['nullable', 'string', 'max:2048', 'url:http,https'],
        ]);
        $hashes = $inbox->hashes($input['email'], (string) $request->ip());
        $inbox->assertWithinLimit($hashes);
        if (! $turnstile->passes($request->input('cf-turnstile-response'), $request->ip(), SupportInbox::TURNSTILE_ACTION)) {
            throw ValidationException::withMessages(['cf-turnstile-response' => __('ui.validation_messages.we_could_not_verify_this_submission_please')]);
        }

        $message = $inbox->save($request, $input, $hashes);
        $inbox->notify($message);

        return redirect()->to(\App\Services\InterfaceLinks::route('support'))->with('support_sent', true);
    }
}
