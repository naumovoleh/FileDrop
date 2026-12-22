<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class EnvironmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_and_isolated_mysql_schema(): void
    {
        $this->get('/')->assertOk()->assertSee('FileDrop');
        $this->assertSame('filedrop_test', DB::scalar('SELECT DATABASE()'));
        $this->assertDatabaseCount('sessions', 0);
        $this->assertDatabaseCount('cache', 0);
    }

    public function test_browser_session_cookie_is_secure_over_https(): void
    {
        $response = $this->get('https://localhost/')->assertOk();
        $cookie = $response->getCookie(config('session.cookie'), decrypt: false);
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isSecure());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertSame(0, $cookie->getExpiresTime());
    }

    public function test_throttle_limits_requests_and_allows_a_later_retry(): void
    {
        $this->freezeTime();
        for ($i = 0; $i < 120; $i++) {
            $this->get('/')->assertOk();
        }
        $this->get('/my-files')->assertTooManyRequests()->assertHeader('Retry-After');
        $this->travel(61)->seconds();
        $this->get('/my-files')->assertOk();
    }
}
