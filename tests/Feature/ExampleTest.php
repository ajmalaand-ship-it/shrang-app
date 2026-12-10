<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rebuildIsolatedMediaSchema();
        Schema::table('clip_features', fn (Blueprint $table) => $table->integer('sort_order')->nullable());
        (require database_path('migrations/2026_12_06_060000_add_legal_acceptance_and_feature_permission.php'))->up();
    }

    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }
}
