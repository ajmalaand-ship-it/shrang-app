<?php

namespace App\Services;

use App\Mail\ShrangTransactionalMail;
use App\Models\PaymentOrder;
use Illuminate\Support\Facades\Mail;

final class PurchaseThanks
{
    public static function fields(object $settings, string $lang): array
    {
        return $settings->texts[$lang]['purchase-thanks'] ?? [
            __('purchase.subject', [], $lang), __('purchase.balance', [], $lang),
            __('purchase.welcome', [], $lang), __('purchase.results', [], $lang),
            __('ui.create.song', [], $lang), __('purchase.support', [], $lang),
            __('purchase.reply', [], $lang), __('purchase.receipt', [], $lang),
        ];
    }

    public static function send(string $id, int $balance, bool $first, ?string $receipt): void
    {
        try {
            $order = PaymentOrder::findOrFail($id);
            $buyer = $order->user;
            if ($order->status !== 'paid' || $order->refund_status || $order->refund_amount_cents || $order->refunded_at
                || ! $buyer?->email || MailReputation::undeliverable($buyer->email)) {
                return;
            }
            $lang = $buyer->interface_language ?: $buyer->preferredLocale();
            $receipt ??= $order->stripe_response['receipt_url'] ?? null;
            Mail::to($buyer->email)->send(self::mail(Reminders::settings(), $lang, $order->purchased_credits, $balance, $first, $receipt));
        } catch (\Throwable $e) {
            // Transport failure must never turn a committed payment into a failed webhook.
            logger()->error('Purchase thank-you failed', ['order' => $id, 'exception' => $e::class]);
        }
    }

    public static function mail(object $settings, string $lang, int $added, int $balance, bool $first, ?string $receipt, bool $isSample = false): ShrangTransactionalMail
    {
        $lang = config("interface.locales.$lang") ? $lang : 'en';
        $fields = array_map(fn ($text) => strtr($text, [
            '{credits_added}' => (string) $added, '{credits}' => (string) $balance,
        ]), self::fields($settings, $lang));
        $articles = [
            'writing-lyrics' => 'creating-songs',
            'style-and-voice' => 'creating-songs',
            ...(in_array($lang, ['ps', 'fa'], true)
                ? ['pronunciation-tips' => 'languages-and-pronunciation']
                : ['song-lengths' => 'creating-songs']),
            'downloading-your-song' => 'files-covers-and-reels',
        ];
        $links = [];
        foreach ($articles as $article => $topic) {
            $url = InterfaceLinks::route('help.article', compact('article', 'topic'), true, $lang);
            $links[$url] = __($lang === 'en' ? "purchase.$article" : "help.articles.$article.title", [], $lang);
        }
        if (! filter_var($receipt, FILTER_VALIDATE_URL) || ! str_starts_with($receipt, 'https://')) {
            $receipt = null;
        }
        $actionUrl = InterfaceLinks::route('create', [], true, $lang);
        $actionText = $fields[4];
        $support = InterfaceLinks::route('support', [], true, $lang);
        $prefix = $isSample ? '['.__('reminders.sample', [], $lang).'] ' : '';

        return (new ShrangTransactionalMail($prefix.$fields[0], 'emails.purchase-thanks',
            compact('fields', 'links', 'first', 'actionUrl', 'actionText', 'support', 'receipt', 'isSample')))
            ->locale($lang)->replyTo('support@shrang.com');
    }
}
