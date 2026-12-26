<?php
namespace App\Http\Controllers\Payments;
use App\Http\Controllers\Controller;
use App\Models\CreditPackage;
use App\Models\PaymentOrder;
use Illuminate\Support\Str;
use App\Services\CreditService;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
class CheckoutController extends Controller
{
    public function __construct(
        private readonly PaymentService $paymentService,
        private readonly CreditService  $creditService
    ) {}
    public function index(Request $request): View
    {
        $packages = CreditPackage::activePacks();
        $checkoutStatus = null;
        $orderId = $request->query('order');
        if ($request->boolean('success') && is_string($orderId) && Str::isUuid($orderId)) {
            $order = PaymentOrder::where('user_id', $request->user()->id)->whereIn('status', ['pending', 'paid'])->find($orderId);
            if ($order !== null) {
                $checkoutStatus = $order->status === 'paid' && $order->paid_at !== null ? 'confirmed' : 'pending';
            }
        } elseif ($request->boolean('success') && $orderId === null) {
            // Previously issued checkout sessions return without a local order identifier.
            $checkoutStatus = 'pending';
        }

        $balance = $this->creditService->spendableBalance($request->user());

        $confirmedPackage = $checkoutStatus === 'confirmed' ? $order->credit_package_id : null;

        return view("pages.credits.index", compact("packages", "balance", "checkoutStatus", "confirmedPackage"));
    }
    public function checkout(Request $request): \Illuminate\Http\RedirectResponse
    {
        $validated = $request->validate([
            "checkout_attempt" => ["sometimes", "uuid"],
            "package_id" => ["required", "uuid", "exists:credit_packages,id"],
        ]);
        $package = CreditPackage::findOrFail($validated["package_id"]);
        if (! $package->is_active) {
            return PricingCheckoutController::unavailable();
        }
        // Consume the rendered attempt once, even if the redirect response is lost.
        if (isset($validated['checkout_attempt'])) {
            $key = 'checkout-attempt:'.$request->user()->id.':'.strtolower($validated['checkout_attempt']);
            if (! \Illuminate\Support\Facades\Cache::add($key, true, now()->addDay())) {
                return redirect()->route('credits')->withErrors(['checkout_attempt' => __('conversion.started')]);
            }
        }
        $url = $this->paymentService->createCheckoutSession($request->user(), $package, $request);
        return redirect()->away($url);
    }
    public function createIntent(Request $request): JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $validated = $request->validate([
            "package_id" => ["required", "uuid", "exists:credit_packages,id"],
        ]);
        $package = CreditPackage::findOrFail($validated["package_id"]);
        if (!$package->is_active) {
            if (! $request->expectsJson()) {
                return PricingCheckoutController::unavailable();
            }
            return response()->json(["error" => __('ui.validation_messages.package_not_available')], 422);
        }
        $intent = $this->paymentService->createIntent($request->user(), $package, $request);
        return response()->json($intent);
    }
}
