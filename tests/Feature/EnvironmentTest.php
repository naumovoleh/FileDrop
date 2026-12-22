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
}
