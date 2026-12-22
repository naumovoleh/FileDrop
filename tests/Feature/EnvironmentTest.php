<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Tests\TestCase;

final class EnvironmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_interrupted_jobs_release_independent_schedule_locks_after_one_minute(): void
    {
        $this->freezeTime();
        $events = Schedule::events();
        $this->assertCount(2, $events);
        foreach ($events as $event) {
            $this->assertStringStartsWith('timeout --kill-after=5s 45s php artisan ', $event->command);
            $this->assertFalse($event->shouldSkipDueToOverlapping());
            $this->assertTrue($event->shouldSkipDueToOverlapping());
        }

        $this->travel(61)->seconds();
        foreach ($events as $event) {
            $this->assertFalse($event->shouldSkipDueToOverlapping());
        }
    }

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
