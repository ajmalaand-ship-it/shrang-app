<?php

namespace Tests\Feature\Auth;

use Illuminate\Support\Env;
use Tests\TestCase;

class ProductionSessionConfigurationTest extends TestCase
{
    public function test_production_default_is_secure_without_changing_session_contract(): void
    {
        $beforeEnv = $_ENV['APP_ENV'] ?? null;
        $beforeServer = $_SERVER['APP_ENV'] ?? null;
        try {
            // Read the configuration array only. Never boot a production application or connect a DB.
            $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'production';
            $session = require base_path('config/session.php');
            $this->assertTrue($session['secure']);
            $this->assertTrue($session['http_only']);
            $this->assertSame('lax', $session['same_site']);
            $this->assertSame(120, $session['lifetime']);
            $this->assertSame('/', $session['path']);
            $this->assertNull($session['domain']);
        } finally {
            if ($beforeEnv === null) { unset($_ENV['APP_ENV']); } else { $_ENV['APP_ENV'] = $beforeEnv; }
            if ($beforeServer === null) { unset($_SERVER['APP_ENV']); } else { $_SERVER['APP_ENV'] = $beforeServer; }
        }
        $this->assertSame('testing', Env::get('APP_ENV'));
    }
}
