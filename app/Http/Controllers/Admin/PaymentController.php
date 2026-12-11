<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CreditGift;
use App\Models\PaymentOrder;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Throwable;

class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $paymentService) {}

    public function index(Request $request)
    {
        $status = $request->query('status');
        $query = PaymentOrder::with(['user', 'creditPackage']);
        if (in_array($status, ['paid', 'pending'], true)) {
            $query->where('status', $status);
        } elseif ($status === 'not_completed') {
            $query->where('status', 'failed')
                ->where('stripe_response->'.PaymentOrder::CHECKOUT_OUTCOME_KEY, PaymentOrder::CHECKOUT_EXPIRED_UNPAID);
        } else {
            $status = 'all';
        }

        $payments = $query->latest()->paginate(30)->appends($status === 'all' ? [] : ['status' => $status]);

        return view('pages.admin.payments.index', compact('payments', 'status'));
    }

    public function show(PaymentOrder $payment)
    {
        $payment->load(['user', 'creditPackage']);
        $canRequestFullRefund = $this->canRequestFullRefund($payment);

        return view('pages.admin.payments.show', compact('payment', 'canRequestFullRefund'));
    }

    public function refund(Request $request, PaymentOrder $payment)
    {
        if ($request->hasAny(['amount', 'percentage', 'refund_status', 'refund_amount_cents', 'refund_reason', 'credits_adjustment'])) {
            return redirect()->route('admin.payments.show', $payment)
                ->withErrors(['refund' => 'Only a full refund with a reason is supported. Amount, status, dispute, correction, and credit-adjustment inputs are not accepted.']);
        }

        $request->merge(['reason' => trim((string) $request->input('reason'))]);
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        if (! $this->canRequestFullRefund($payment)) {
            return redirect()->route('admin.payments.show', $payment)
                ->withErrors(['refund' => 'This payment is not safely eligible for a full refund. Review its payment, refund, or dispute history.']);
        }

        $requestId = PaymentService::ADMIN_FULL_REFUND_KEY_PREFIX.$payment->id;
        $auditBase = [
            'actor_id' => $request->user()->id,
            'actor_type' => 'admin',
            'target_type' => 'payment_order',
            'target_id' => $payment->id,
            'before' => [
                'payment_status' => $payment->status,
                'refund_status' => $payment->refund_status,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'created_at' => now(),
        ];

        try {
            $provider = $this->paymentService->requestAdminFullRefund($payment, $requestId);
        } catch (Throwable) {
            AuditLog::create($auditBase + [
                'action' => 'payment.full_refund_request_failed',
                'after' => [
                    'request_id' => $requestId,
                    'request_type' => 'full_refund',
                    'reason' => $validated['reason'],
                    'result' => 'provider_request_failed',
                    'final_financial_truth' => false,
                ],
            ]);

            return redirect()->route('admin.payments.show', $payment)
                ->withErrors(['refund' => 'Stripe could not accept the full refund request. No local payment or credit status was changed. It is safe to retry.']);
        }

        AuditLog::create($auditBase + [
            'action' => 'payment.full_refund_requested',
            'after' => [
                'request_id' => $requestId,
                'request_type' => 'full_refund',
                'reason' => $validated['reason'],
                'provider_refund_id' => $provider['refund_id'],
                'provider_status' => $provider['status'],
                'final_financial_truth' => false,
            ],
        ]);

        return redirect()->route('admin.payments.show', $payment)
            ->with('success', 'Full refund request was sent to Stripe. Final Shrang refund and credit status will update after verified Stripe confirmation.');
    }

    private function canRequestFullRefund(PaymentOrder $payment): bool
    {
        return $payment->status === 'paid'
            && (! isset($payment->stripe_response[CreditGift::ORDER_KEY])
                || CreditGift::where('payment_order_id', $payment->id)->where('status', 'pending')->exists())
            && (int) $payment->amount_cents > 0
            && $payment->paid_at !== null
            && is_string($payment->stripe_payment_intent_id)
            && preg_match('/^pi_[A-Za-z0-9_]+$/', $payment->stripe_payment_intent_id) === 1
            && in_array($payment->refund_status, isset($payment->stripe_response[CreditGift::ORDER_KEY]) ? [null, 'gift_refund_requested'] : [null], true)
            && $payment->refund_amount_cents === null
            && $payment->stripe_refund_id === null
            && $payment->refunded_at === null;
    }
}
