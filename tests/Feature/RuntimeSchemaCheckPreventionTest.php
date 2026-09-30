<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * TMP-FULL-01: request and job paths must not query the schema at runtime.
 * Each schema inspection makes MySQL build an on-disk temporary table in /tmp.
 */
final class RuntimeSchemaCheckPreventionTest extends TestCase
{
    public static function hotPathFiles(): array
    {
        return [
            'generation job status changes' => ['app/Models/GenerationJob.php'],
            'guarded account-owned inserts' => ['app/Models/Concerns/GuardsAccountCreation.php'],
            'webhook inserts' => ['app/Models/WebhookEvent.php'],
            'generation start and output' => ['app/Services/AccountWriteGuard.php'],
            'signed-in session saves' => ['app/Http/Middleware/DeletionAwareSession.php'],
        ];
    }

    #[DataProvider('hotPathFiles')]
    public function test_hot_path_source_has_no_runtime_schema_inspection(string $path): void
    {
        $source = file_get_contents(base_path($path));

        $this->assertIsString($source);
        $this->assertDoesNotMatchRegularExpression('/Schema::|getSchemaBuilder|information_schema|getColumnListing/', $source);
    }
}
