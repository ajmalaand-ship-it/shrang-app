<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class CreditPackage extends Model
{
    use HasUuids;

    public const TECHNICAL_INT_MAX = 2147483647;

    protected $fillable = [
        'name', 'credits', 'price_cents',
        'currency', 'is_active', 'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public static function activePacks(): \Illuminate\Database\Eloquent\Collection
    {
        return self::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
    }

    public static function songOffer(User $user): ?array
    {
        $package = self::offerPackages($user)->first();
        if (!$package) return null;

        $count = app(\App\Services\PricingService::class)->packageSongs($package->credits);
        $price = \App\Services\InterfaceFormat::price($package->price_cents, $package->currency);
        return [
            'package' => $package,
            'credits' => \App\Services\ArabicCount::points($package->credits, 'ui.home.credits_word', group: true),
            'price' => in_array(app()->getLocale(), ['ar','fa','fa-ir','ps','ur'], true) ? "\u{2066}{$price}\u{2069}" : $price,
            'n' => \App\Services\InterfaceFormat::number($count ?? 0),
        ];
    }

    public static function offerPackages(User $user): \Illuminate\Support\Collection
    {
        $preferred = self::recommendedFor($user);
        if (!$preferred) return collect();

        return self::where('is_active', true)->where('currency', $preferred->currency)
            ->where('price_cents', '>', 0)->where('credits', '>', 0)
            ->orderBy('price_cents')->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$preferred->id])
            ->orderBy('sort_order')->orderBy('id')->limit(3)->get();
    }

    public static function recommendedFor(User $user): ?self
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('credit_packages')) {
            return null;
        }

        $active = self::activePacks();
        if ($active->isEmpty()) {
            return null;
        }

        $last = PaymentOrder::where('user_id', $user->id)->where('status', 'paid')
            ->whereNotNull('paid_at')->latest('paid_at')->value('credit_package_id');

        // Preserve the existing tie-breaker only when several packs share the lowest price.
        $minimum = $active->min('price_cents');
        return $active->firstWhere('id', $last)
            ?? $active->first(fn ($pack) => $pack->price_cents === $minimum && strcasecmp(trim($pack->name), 'Starter') === 0)
            ?? $active->firstWhere('price_cents', $minimum);
    }

    public function displayName(): string
    {
        $name = \App\Services\InterfaceFormat::named('ui.credit_packages.'.$this->getKey(), $this->name);

        return \App\Services\LanguageService::usesTranslatedInterface() && $name === $this->name
            ? \App\Services\InterfaceFormat::named('ui.home_package_names.'.$name, $name)
            : $name;
    }

    public function auditState(): array
    {
        return [
            'name' => (string) $this->name,
            'credits' => (int) $this->credits,
            'price_cents' => (int) $this->price_cents,
            'currency' => (string) $this->currency,
            'is_active' => (bool) $this->is_active,
            'sort_order' => (int) $this->sort_order,
        ];
    }
}
