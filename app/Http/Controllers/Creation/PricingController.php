<?php

namespace App\Http\Controllers\Creation;

use App\Http\Controllers\Controller;
use App\Services\CreditService;
use App\Services\PricingService;
use Illuminate\Http\Request;

class PricingController extends Controller
{
    public function __invoke(Request $request, PricingService $pricing, CreditService $credits)
    {
        return response()->json(['prices' => $pricing->context(\App\Services\OwnerSongs::enabled($request->user())), 'spendable' => $credits->spendableBalance($request->user())])->header('Cache-Control', 'private, no-store');
    }
}
