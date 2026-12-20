<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class ReportAccounts
{
    private const OWNERS = ['editor@hindara.com', 'ajmalaand@gmail.com', 'aandwawrina@gmail.com'];

    public function __construct(public readonly bool $exclude) {}

    public static function internal(?\App\Models\User $user): bool
    {
        return $user && (in_array($user->role, ['admin', 'super_admin'], true) || $user->is_test
            || in_array(strtolower(trim((string) $user->email)), self::OWNERS, true));
    }

    public static function selection(): self
    {
        $request = request();
        $key = 'reports.exclude_tests';
        if ($request->hasSession() && in_array($request->query('exclude'), ['0', '1'], true)) {
            $request->session()->put($key, $request->boolean('exclude'));
        }

        return new self($request->hasSession() ? $request->session()->get($key, true) : true);
    }

    public static function internalIds(): \Illuminate\Database\Query\Builder
    {
        return DB::table('users')->select('id')->whereIn('role', ['admin', 'super_admin'])->orWhere('is_test', true)
            ->orWhereIn(DB::raw('LOWER(TRIM(email))'), self::OWNERS);
    }

    // Anonymous or deleted owners cannot be identified as test accounts.
    public function apply(Builder|\Illuminate\Database\Query\Builder $query, string $column = 'user_id'): Builder|\Illuminate\Database\Query\Builder
    {
        if ($this->exclude) {
            $query->where(fn ($q) => $q->whereNull($column)->orWhereNotIn($column, self::internalIds()));
        }

        return $query;
    }
}
