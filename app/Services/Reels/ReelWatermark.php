<?php

namespace App\Services\Reels;

use App\Models\GenerationJob;
use App\Models\PaymentOrder;
use App\Models\User;
use Illuminate\Database\Query\Builder;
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
    ];

    public function hasCompletedPurchase(string $userId): bool
    {
        $orders = PaymentOrder::query()
            ->where('user_id', $userId)
            ->where('status', 'paid')
            ->whereNotNull('paid_at')
            ->where('amount_cents', '>', 0)
            ->where(fn ($order) => $order->whereNull('refund_status')->orWhere('refund_status', '!=', 'dispute_lost'));

        if (! $orders->exists()) {
            return false;
        }

        return $orders
            ->whereExists(function (Builder $ledger) use ($userId): void {
                $ledger->selectRaw('1')->from('credit_transactions')
                    ->whereColumn('credit_transactions.payment_order_id', 'payment_orders.id')
                    ->where('credit_transactions.user_id', $userId)
                    ->where('type', 'credit')->where('reason', 'stripe_payment')->where('amount', '>', 0);
            })
            ->exists();
    }

    public function defaults(User $user): array
    {
        $name = $user->getAttribute(self::NAME);
        $mode = $user->getAttribute(self::CHOICE);
        $name = is_string($name) && self::validName($name) ? $name : null;

        return [
            self::CHOICE => is_string($mode) && isset(self::OPTIONS[$mode]) && ($mode !== 'name' || $name !== null) ? $mode : 'clean',
            self::NAME => $name,
        ];
    }

    public function submitted(Request $request): array
    {
        $user = $request->user();
        if (! $this->hasCompletedPurchase((string) $user->id)) {
            return [];
        }

        $defaults = $this->defaults($user);
        $validated = $request->validate([
            self::CHOICE => ['sometimes', 'required', 'string', Rule::in(array_keys(self::OPTIONS))],
            self::NAME => ['nullable', 'string', 'max:30', static function ($attribute, $value, $fail): void {
                if (! self::validName($value)) {
                    $fail('Enter a plain-text name without links, up to 30 characters.');
                }
            }],
        ]);
        $choice = $validated[self::CHOICE] ?? $defaults[self::CHOICE];
        $name = $validated[self::NAME] ?? $defaults[self::NAME];
        if ($choice === 'name' && $name === null) {
            throw ValidationException::withMessages([self::NAME => __('Enter the name to display on your reel.')]);
        }

        return [self::CHOICE => $choice, self::NAME => $name];
    }

    public function forJob(GenerationJob $job): array
    {
        if (! $this->hasCompletedPurchase((string) $job->user_id)) {
            return ['mode' => 'brand'];
        }

        $stored = $job->retry_request['input'] ?? [];
        $mode = $stored[self::CHOICE] ?? 'clean';
        $name = $stored[self::NAME] ?? null;
        if ($mode === 'name' && is_string($name) && self::validName($name)) {
            return ['mode' => 'name', 'name' => $name];
        }

        return ['mode' => $mode === 'brand' ? 'brand' : 'clean'];
    }

    private static function validName(string $name): bool
    {
        if (trim($name) === '' || mb_strlen($name) > 30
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
