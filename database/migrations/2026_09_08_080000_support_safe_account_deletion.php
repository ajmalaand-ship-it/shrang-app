<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $financial = ['payment_orders', 'credit_transactions', 'credit_reservations'];

    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->timestamp('deletion_started_at')->nullable());
        foreach ($this->financial as $name) {
            Schema::table($name, function (Blueprint $t): void {
                $t->dropForeign(['user_id']);
                $t->uuid('user_id')->nullable()->change();
                $t->uuid('deleted_account_reference')->nullable()->index();
                $t->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            });
        }
        // Deleting an administrator must not remove another person's feature placement.
        Schema::table('clip_features', function (Blueprint $t): void {
            $t->dropForeign(['featured_by']);
            $t->uuid('featured_by')->nullable()->change();
            $t->foreign('featured_by')->references('id')->on('users')->nullOnDelete();
        });
        Schema::create('account_deletions', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $t->string('state', 32);
            $t->json('manifest')->nullable();
            $t->string('failure_code', 64)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        // Fail before any DDL: an old cascade/non-null schema cannot represent retained truth.
        foreach ($this->financial as $name) {
            if (DB::table($name)->whereNull('user_id')->orWhereNotNull('deleted_account_reference')->exists()) {
                throw new RuntimeException('Retained financial evidence requires forward recovery; schema rollback refused.');
            }
        }
        if (DB::table('account_deletions')->exists() || DB::table('clip_features')->whereNull('featured_by')->exists()) {
            throw new RuntimeException('Deletion evidence requires forward recovery; schema rollback refused.');
        }
        Schema::drop('account_deletions');
        foreach ($this->financial as $name) {
            Schema::table($name, function (Blueprint $t): void {
                $t->dropForeign(['user_id']);
                $t->dropColumn('deleted_account_reference');
                $t->uuid('user_id')->nullable(false)->change();
                $t->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }
        Schema::table('clip_features', function (Blueprint $t): void {
            $t->dropForeign(['featured_by']);
            $t->uuid('featured_by')->nullable(false)->change();
            $t->foreign('featured_by')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('deletion_started_at'));
    }
};
