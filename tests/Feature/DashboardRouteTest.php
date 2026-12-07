<?php

namespace Tests\Feature;

use App\Http\Controllers\DashboardController;
use App\Models\Clip;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class DashboardRouteTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->rebuildIsolatedMediaSchema();
        (require database_path('migrations/2026_05_24_133600_create_credit_reservations_table.php'))->up();
        Http::preventStrayRequests();
    }

    public function test_authenticated_dashboard_still_renders_the_same_page(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        Clip::create(['user_id' => $user->id, 'title' => 'Synthetic dashboard clip', 'slug' => 'dashboard-fixture', 'status' => 'ready']);
        $this->actingAs($user)->get('/dashboard')->assertOk()
            ->assertViewIs('pages.dashboard.index')->assertViewHas('filter', 'ready')
            ->assertSee('Synthetic dashboard clip');
    }

    public function test_guest_dashboard_still_redirects_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_one_dashboard_declaration_retains_its_name_controller_and_auth(): void
    {
        $source = file_get_contents(base_path('routes/web.php'));
        $this->assertSame(1, preg_match_all("/Route::get\\('\/dashboard'/", $source));
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => $route->uri() === 'dashboard');
        $this->assertCount(1, $routes);
        $route = $routes->first();
        $this->assertSame('dashboard', $route->getName());
        $this->assertSame(DashboardController::class.'@index', $route->getActionName());
        $this->assertContains('auth', $route->gatherMiddleware());
        $this->assertSame(['GET', 'HEAD'], $route->methods());
    }
}
