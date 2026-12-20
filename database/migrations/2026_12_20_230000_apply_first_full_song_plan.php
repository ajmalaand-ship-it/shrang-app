<?php

use App\Models\AuditLog;
use App\Models\CreditTransaction;
use App\Models\User;
use App\Services\AdminSettingsService;
use App\Services\CreditService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            // Serialize with signup grants. A rerun must never open a new eligibility window.
            DB::table('signup_bonus_state')->where('id', 1)->lockForUpdate()->firstOrFail();
            if (AuditLog::where('action', 'first_full_song.applied')->exists()) {
                return;
            }

            app(AdminSettingsService::class)->setPricing('free_tier_bonus', 10, null, 'system');
            $credits = app(CreditService::class);
            $count = 0;
            $candidates = User::where('role', '!=', 'admin')->where('credit_balance', 4)
                ->whereNull('deletion_started_at')->orderBy('id')->pluck('id');
            foreach ($candidates as $id) {
                $user = User::whereKey($id)->lockForUpdate()->first();
                if (! $user || $user->role === 'admin' || $user->deletion_started_at || (int) $user->credit_balance !== 4) {
                    continue;
                }

                // Refunded purchases still count. Receiving someone else's gift is not a purchase.
                if (DB::table('payment_orders')->where('user_id', $id)
                    ->where(fn ($q) => $q->whereNotNull('paid_at')->orWhereIn('status', ['paid', 'refunded']))
                    ->lockForUpdate()->first()
                    || CreditTransaction::where('user_id', $id)
                        ->whereIn('reason', ['stripe_payment', 'first-full-song top-up'])->lockForUpdate()->first()) {
                    continue;
                }
                $credits->manualAdjust($user, 6, 'first-full-song top-up', 'system');
                $count++;
            }
            AuditLog::create([
                'actor_type' => 'system', 'action' => 'first_full_song.applied', 'target_type' => 'pricing',
                'after' => ['recipients' => $count, 'credits_each' => 6], 'created_at' => now(),
            ]);
        }, 3);
    }

    public function down(): void
    {
        throw new RuntimeException('Reversing credited balances requires owner approval.');
    }
};
