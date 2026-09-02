<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CreditPackage;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreditPackageController extends Controller
{
    public function index()
    {
        $packages = CreditPackage::orderBy('sort_order')->get();
        $createToken = old('create_token') ?: Crypt::encryptString((string) Str::uuid());

        return view('pages.admin.packages.index', compact('packages', 'createToken'));
    }

    public function store(Request $request)
    {
        $validated = $this->validatePackage($request, true);
        $packageId = $this->packageIdFromToken($validated['create_token']);

        try {
            DB::transaction(function () use ($request, $validated, $packageId): void {
                $package = new CreditPackage;
                $package->id = $packageId;
                $package->fill([
                    'name' => $validated['name'],
                    'credits' => $validated['credits'],
                    'price_cents' => $validated['price_cents'],
                    'currency' => 'USD',
                    'sort_order' => $validated['sort_order'],
                    'is_active' => true,
                ]);
                $package->save();
                $this->audit($request, 'credit_package.created', $package, null, $package->auditState());
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (CreditPackage::query()->whereKey($packageId)->exists()) {
                return redirect()->route('admin.packages.index')->with('success', 'Package was already created from this request.');
            }

            throw $exception;
        }

        return redirect()->route('admin.packages.index')->with('success', 'Package created.');
    }

    public function update(Request $request, CreditPackage $package)
    {
        $validated = $this->validatePackage($request);

        DB::transaction(function () use ($request, $validated, $package): void {
            $locked = CreditPackage::query()->whereKey($package->id)->lockForUpdate()->firstOrFail();
            $before = $locked->auditState();
            $locked->update([
                'name' => $validated['name'],
                'credits' => $validated['credits'],
                'price_cents' => $validated['price_cents'],
                'currency' => 'USD',
                'sort_order' => $validated['sort_order'],
            ]);
            $this->audit($request, 'credit_package.updated', $locked, $before, $locked->fresh()->auditState());
        });

        return redirect()->route('admin.packages.index')->with('success', 'Package updated.');
    }

    public function setState(Request $request, CreditPackage $package)
    {
        $validated = $request->validate(['state' => ['required', 'in:activate,deactivate']]);
        $desired = $validated['state'] === 'activate';
        $changed = false;

        DB::transaction(function () use ($request, $package, $desired, &$changed): void {
            $locked = CreditPackage::query()->whereKey($package->id)->lockForUpdate()->firstOrFail();
            if ((bool) $locked->is_active === $desired) {
                return;
            }
            $before = $locked->auditState();
            $locked->update(['is_active' => $desired]);
            $this->audit(
                $request,
                $desired ? 'credit_package.activated' : 'credit_package.deactivated',
                $locked,
                $before,
                $locked->fresh()->auditState(),
            );
            $changed = true;
        });

        $label = $desired ? 'active' : 'inactive';

        return redirect()->route('admin.packages.index')->with(
            'success',
            $changed ? 'Package '.($desired ? 'activated.' : 'deactivated.') : "Package is already {$label}.",
        );
    }

    public function destroy(Request $request, CreditPackage $package)
    {
        $deleted = DB::transaction(function () use ($request, $package): bool {
            $locked = CreditPackage::query()->whereKey($package->id)->lockForUpdate()->firstOrFail();
            $hasOrders = DB::table('payment_orders')->where('credit_package_id', $locked->id)->exists();
            if ($hasOrders) {
                return false;
            }
            $before = $locked->auditState();
            $this->audit($request, 'credit_package.deleted', $locked, $before, null);
            $locked->delete();

            return true;
        });

        if (! $deleted) {
            return redirect()->route('admin.packages.index')
                ->withErrors(['delete' => 'Cannot delete a package that has payment history. Disable it instead.']);
        }

        return redirect()->route('admin.packages.index')->with('success', 'Package deleted.');
    }

    private function validatePackage(Request $request, bool $creating = false): array
    {
        $request->merge([
            'price_dollars' => trim((string) $request->input('price_dollars')),
            'currency' => strtoupper(trim((string) $request->input('currency'))),
        ]);
        $rules = [
            'name' => ['required', 'string', 'max:100'],
            'credits' => ['required', 'integer', 'min:1', 'max:'.CreditPackage::TECHNICAL_INT_MAX],
            'price_dollars' => ['required', 'string', 'regex:/^(?:0|[1-9][0-9]*)(?:\.[0-9]{1,2})?$/'],
            'currency' => ['required', 'in:USD'],
            'sort_order' => ['required', 'integer'],
        ];
        if ($creating) {
            $rules['create_token'] = ['required', 'string'];
        }
        $validated = $request->validate($rules);
        $validated['price_cents'] = $this->priceToCents($validated['price_dollars']);

        return $validated;
    }

    private function priceToCents(string $price): int
    {
        [$whole, $fraction] = array_pad(explode('.', $price, 2), 2, '');
        $cents = ltrim($whole.str_pad($fraction, 2, '0'), '0');
        $cents = $cents === '' ? '0' : $cents;
        $maximum = (string) CreditPackage::TECHNICAL_INT_MAX;
        if ($cents === '0' || strlen($cents) > strlen($maximum) || (strlen($cents) === strlen($maximum) && strcmp($cents, $maximum) > 0)) {
            throw ValidationException::withMessages(['price_dollars' => 'Price must be at least $0.01 and fit the signed-INT cents storage limit.']);
        }

        return (int) $cents;
    }

    private function packageIdFromToken(string $token): string
    {
        try {
            $packageId = Crypt::decryptString($token);
        } catch (DecryptException) {
            throw ValidationException::withMessages(['create_token' => 'The package create request is invalid or expired. Refresh and try again.']);
        }
        if (! Str::isUuid($packageId)) {
            throw ValidationException::withMessages(['create_token' => 'The package create request is invalid or expired. Refresh and try again.']);
        }

        return $packageId;
    }

    private function audit(Request $request, string $action, CreditPackage $package, ?array $before, ?array $after): void
    {
        AuditLog::create([
            'actor_id' => $request->user()->id,
            'actor_type' => 'admin',
            'action' => $action,
            'target_type' => 'credit_package',
            'target_id' => $package->id,
            'before' => $before,
            'after' => $after,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'created_at' => now(),
        ]);
    }
}
