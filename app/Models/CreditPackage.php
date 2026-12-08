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

    public function displayName(): string
    {
        $name = \App\Services\InterfaceFormat::named('ui.credit_packages.'.$this->getKey(), $this->name);

        return in_array(app()->getLocale(), ['ps', 'ur', 'fa', 'ar', 'hi'], true) && $name === $this->name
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
