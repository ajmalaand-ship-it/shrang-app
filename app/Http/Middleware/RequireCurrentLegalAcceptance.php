<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\LegalSettings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class RequireCurrentLegalAcceptance
{
    public function __construct(private readonly LegalSettings $legal) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($this->legal->needsAcceptance($user)) {
            $version = $this->legal->version();
            if (! in_array($request->input('accept_legal'), ['1', 1, true], true) || $request->input('legal_version') !== $version) {
                throw ValidationException::withMessages(['accept_legal' => __('ui.legal.required')]);
            }

            $updated = User::whereKey($user->id)
                ->whereExists(fn ($setting) => $setting->selectRaw('1')->from('admin_settings')
                    ->where('key', LegalSettings::VERSION)->where('value', $version))
                ->where(function ($query) use ($version): void {
                    $query->whereNull('terms_version_accepted')->orWhere('terms_version_accepted', '!=', $version)
                        ->orWhereNull('terms_accepted_at');
                })->update(['terms_version_accepted' => $version, 'terms_accepted_at' => now()]);

            if (! $updated && $this->legal->needsAcceptance($user->refresh())) {
                throw ValidationException::withMessages(['accept_legal' => __('ui.legal.required')]);
            }
        }

        return $next($request);
    }
}
