<?php

namespace App\Services\Reels;

use App\Models\GenerationJob;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ReelWatermark
{
    public const CHOICE = 'reel_watermark_choice';
    public const NAME = 'reel_watermark_name';

    public const OPTIONS = [
        'clean' => 'Clean',
        'brand' => 'Made with shrang.com',
        'name' => 'My name',
        'logo' => 'Your logo',
    ];

    public function defaults(User $user): array
    {
        $name = $user->getAttribute(self::NAME);
        $mode = $user->getAttribute(self::CHOICE);
        $name = is_string($name) && self::validName($name) ? $name : null;

        if ($mode === 'logo' && ! ReelLogo::read($user->id)) {
            $mode = 'clean';
        }

        return [
            self::CHOICE => is_string($mode) && isset(self::OPTIONS[$mode]) && ($mode !== 'name' || $name !== null) ? $mode : 'clean',
            self::NAME => $name,
        ];
    }

    public function submitted(Request $request): array
    {
        $user = $request->user();
        if (! $user->hasPaidAccess()) {
            return [];
        }

        $defaults = $this->defaults($user);
        $validated = $request->validate([
            self::CHOICE => ['sometimes', 'required', 'string', Rule::in(array_keys(self::OPTIONS))],
            self::NAME => ['bail', 'nullable', 'string', static function ($attribute, $value, $fail): void {
                if (! self::validName($value)) {
                    $fail(__('reel_photo.invalid'));
                }
            }],
        ]);
        $choice = $validated[self::CHOICE] ?? $defaults[self::CHOICE];
        $name = $validated[self::NAME] ?? $defaults[self::NAME];
        if ($choice === 'name' && ($name === null || ($request->has(self::NAME) && ! $request->filled(self::NAME)))) {
            throw ValidationException::withMessages([self::NAME => __('reel_photo.invalid')]);
        }

        $selection = [self::CHOICE => $choice, self::NAME => $name];
        if ($choice === 'logo') {
            $png = ReelLogo::read($user->id);
            if (! $png) {
                throw ValidationException::withMessages([self::CHOICE => __('reel_photo.logo_help')]);
            }
            $selection['logo_digest'] = hash('sha256', $png);
        }

        return $selection;
    }

    public function forJob(GenerationJob $job): array
    {
        if (! User::find($job->user_id)?->hasPaidAccess()) {
            return ['mode' => 'brand'];
        }

        $stored = $job->retry_request['input'] ?? [];
        $mode = $stored[self::CHOICE] ?? 'clean';
        $name = $stored[self::NAME] ?? null;
        if ($mode === 'logo') {
            return ['mode' => 'logo', 'digest' => $stored['logo_digest'] ?? null];
        }
        if ($mode === 'name' && is_string($name) && self::validName($name)) {
            return ['mode' => 'name', 'name' => $name];
        }

        return ['mode' => $mode === 'brand' ? 'brand' : 'clean'];
    }

    public static function validName(string $name): bool
    {
        if (trim($name) === '' || mb_strlen($name) > 24
            || preg_match('/[\p{Cc}<>\x{061C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', $name) !== 0) {
            return false;
        }

        $visible = preg_replace('/\p{Cf}/u', '', $name) ?? '';
        if (trim($visible) === '') {
            return false;
        }
        $visible = str_replace(['。', '．', '｡'], '.', $visible);

        return preg_match('~(?:[\p{L}][\p{L}\p{N}+.-]*://|(?:mailto|tel|https?|data|javascript):|\bwww\.|(?:[\p{L}\p{N}][\p{L}\p{N}-]*\.)+[\p{L}]{2,})~iu', $visible) === 0;
    }
}
