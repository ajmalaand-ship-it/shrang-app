<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentOrder;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function index()
    {
        $payments = PaymentOrder::with(['user', 'creditPackage'])
            ->latest()
            ->paginate(30);
        return view('pages.admin.payments.index', compact('payments'));
    }

    public function show(PaymentOrder $payment)
    {
        $payment->load(['user', 'creditPackage']);
        return view('pages.admin.payments.show', compact('payment'));
    }

    public function refund(Request $request, PaymentOrder $payment)
    {
        return response(
            'Manual payment mutations are disabled. Payment refund and dispute state is managed through verified provider/webhook accounting.',
            409
        );
    }
}
