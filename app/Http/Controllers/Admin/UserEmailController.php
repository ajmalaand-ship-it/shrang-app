<?php

namespace App\Http\Controllers\Admin;

use App\Jobs\SendUserEmail;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AccountWriteGuard;
use App\Services\CreditService;
use App\Services\Reminders;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class UserEmailController
{
    public function write(User $user)
    {
        return view('pages.admin.users.write', ['user' => $user, 'blocked' => Reminders::blocked($user)]);
    }

    public function preview(Request $request, User $user)
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:200', 'not_regex:/[\x00-\x1f\x7f]/'],
            'body' => ['required', 'string', 'max:10000'],
            'amount' => ['nullable', 'required_with:reason', 'integer', 'between:1,10000'],
            'reason' => ['nullable', 'required_with:amount', 'string', 'min:5', 'max:200'],
        ]);
        $blocked = Reminders::blocked($user);
        $token = Crypt::encryptString(json_encode([
            'id' => (string) Str::uuid(), 'user' => $user->id, 'admin' => $request->user()->id,
            'recipient' => Reminders::hash($user->email), 'expires' => now()->addHour()->timestamp,
            'data' => $data,
        ], JSON_THROW_ON_ERROR));

        return view('pages.admin.users.write', compact('user', 'blocked', 'data', 'token'));
    }

    public function send(Request $request, User $user, CreditService $credits)
    {
        $request->validate(['preview' => 'required|string']);
        try {
            $payload = json_decode(Crypt::decryptString($request->input('preview')), true);
        } catch (DecryptException) {
            abort(422);
        }
        abort_unless(($payload['user'] ?? null) === $user->id && ($payload['admin'] ?? null) === $request->user()->id
            && ($payload['expires'] ?? 0) >= time(), 403);

        $audit = DB::transaction(function () use ($request, $user, $payload, $credits) {
            $target = AccountWriteGuard::lock($user->id);
            $id = $payload['id'];
            if (DB::table('email_sends')->where('id', $id)->lockForUpdate()->exists()) {
                return null;
            }
            if ($payload['recipient'] !== Reminders::hash($target->email) || Reminders::blocked($target)) {
                throw ValidationException::withMessages(['recipient' => __('admin_email.blocked')])
                    ->redirectTo(route('admin.users.write', $user));
            }
            $data = $payload['data'];
            DB::table('email_sends')->insert([
                'id' => $id, 'user_id' => $user->id, 'type' => 'admin_message', 'reference' => $id,
                'recipient' => $payload['recipient'], 'reserved_at' => now(),
            ]);
            if (!empty($data['amount'])) {
                abort_unless($credits->manualAdminAdjust($target, 'add', (int) $data['amount'], $data['reason'],
                    $payload['admin'], $id, $request->ip(), $request->userAgent()), 409);
            }

            return AuditLog::create([
                'actor_id' => $payload['admin'], 'actor_type' => 'admin', 'action' => 'user.email',
                'target_type' => 'user', 'target_id' => $user->id, 'created_at' => now(),
                'after' => [...$data, 'send_id' => $id, 'status' => 'queued'],
            ]);
        });
        if ($audit) {
            $job = new SendUserEmail($audit->id);
            try {
                app(\Illuminate\Contracts\Bus\Dispatcher::class)->dispatch($job);
            } catch (\Throwable $error) {
                $job->failed($error);
            }
        }

        return redirect()->route('admin.users.show', [$user, 'section' => 'emails']);
    }
}
