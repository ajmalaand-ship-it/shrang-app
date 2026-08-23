<?php

namespace Tests\Feature\Credits;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class RepairMissingCreditTablesMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        self::assertSame('sqlite', config('database.default'));
        self::assertSame(':memory:', config('database.connections.sqlite.database'));

        Schema::dropAllTables();
        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
        });
    }

    public function test_existing_tables_and_rows_are_unchanged(): void
    {
        $this->runOriginalCreditMigrations();
        $userId = (string) Str::uuid();
        $jobId = (string) Str::uuid();
        $reservationId = (string) Str::uuid();
        $transactionId = (string) Str::uuid();
        $now = now();

        DB::table('users')->insert(['id' => $userId]);
        DB::table('credit_reservations')->insert([
            'id' => $reservationId,
            'user_id' => $userId,
            'generation_job_id' => $jobId,
            'amount' => 10,
            'status' => 'held',
            'expires_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('credit_transactions')->insert([
            'id' => $transactionId,
            'user_id' => $userId,
            'type' => 'debit',
            'amount' => 10,
            'reason' => 'migration preservation fixture',
            'created_at' => $now,
        ]);

        $before = $this->creditRows();
        $this->repairMigration()->up();

        self::assertSame($before, $this->creditRows());
    }

    public function test_missing_tables_are_created_with_expected_schema(): void
    {
        $this->repairMigration()->up();

        self::assertTrue(Schema::hasTable('credit_reservations'));
        self::assertTrue(Schema::hasTable('credit_transactions'));
        $this->assertExpectedSchemas();
    }

    public function test_only_missing_reservations_table_is_created(): void
    {
        $this->runOriginalCreditMigrations();
        Schema::drop('credit_reservations');
        $transactionsBefore = $this->tableDefinition('credit_transactions');

        $this->repairMigration()->up();

        self::assertTrue(Schema::hasTable('credit_reservations'));
        self::assertSame($transactionsBefore, $this->tableDefinition('credit_transactions'));
        $this->assertExpectedSchemas();
    }

    public function test_only_missing_transactions_table_is_created(): void
    {
        $this->runOriginalCreditMigrations();
        Schema::drop('credit_transactions');
        $reservationsBefore = $this->tableDefinition('credit_reservations');

        $this->repairMigration()->up();

        self::assertTrue(Schema::hasTable('credit_transactions'));
        self::assertSame($reservationsBefore, $this->tableDefinition('credit_reservations'));
        $this->assertExpectedSchemas();
    }

    private function assertExpectedSchemas(): void
    {
        self::assertSame(
            ['id', 'user_id', 'generation_job_id', 'amount', 'status', 'expires_at', 'committed_at', 'released_at', 'created_at', 'updated_at'],
            Schema::getColumnListing('credit_reservations')
        );
        self::assertSame(
            ['id', 'user_id', 'payment_order_id', 'type', 'amount', 'reason', 'reference_id', 'created_at'],
            Schema::getColumnListing('credit_transactions')
        );

        foreach (['credit_reservations', 'credit_transactions'] as $table) {
            $definition = $this->tableDefinition($table);
            self::assertSame(['id'], $definition['primary_columns']);
            self::assertContains(['columns' => ['id'], 'unique' => true], $definition['indexes']);
            self::assertContains(
                ['foreign_table' => 'users', 'from' => 'user_id', 'to' => 'id', 'on_delete' => 'CASCADE'],
                $definition['foreign_keys']
            );
        }
    }

    private function runOriginalCreditMigrations(): void
    {
        (require database_path('migrations/2026_05_24_133600_create_credit_reservations_table.php'))->up();
        (require database_path('migrations/2026_05_24_133637_create_credit_transactions_table.php'))->up();
    }

    private function repairMigration(): object
    {
        return require database_path('migrations/2026_08_22_000000_repair_missing_credit_tables.php');
    }

    private function creditRows(): array
    {
        return [
            'reservations' => DB::table('credit_reservations')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            'transactions' => DB::table('credit_transactions')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
        ];
    }

    private function tableDefinition(string $table): array
    {
        $columns = DB::select("PRAGMA table_info('{$table}')");
        $foreignKeys = DB::select("PRAGMA foreign_key_list('{$table}')");
        $indexes = array_map(function ($index): array {
            $indexColumns = DB::select("PRAGMA index_info('{$index->name}')");

            return [
                'columns' => array_map(fn ($column): string => $column->name, $indexColumns),
                'unique' => (bool) $index->unique,
            ];
        }, DB::select("PRAGMA index_list('{$table}')"));

        return [
            'columns' => array_map(fn ($column): array => [
                'name' => $column->name,
                'type' => $column->type,
                'not_null' => (int) $column->notnull,
                'default' => $column->dflt_value,
                'primary' => (int) $column->pk,
            ], $columns),
            'primary_columns' => array_values(array_map(
                fn ($column): string => $column->name,
                array_filter($columns, fn ($column): bool => (int) $column->pk > 0)
            )),
            'indexes' => $indexes,
            'foreign_keys' => array_map(fn ($foreign): array => [
                'foreign_table' => $foreign->table,
                'from' => $foreign->from,
                'to' => $foreign->to,
                'on_delete' => $foreign->on_delete,
            ], $foreignKeys),
        ];
    }
}
