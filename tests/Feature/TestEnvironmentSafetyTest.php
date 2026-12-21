<?php

namespace Tests\Feature;

use Tests\TestCase;

class TestEnvironmentSafetyTest extends TestCase
{
    /**
     * Guards against running RefreshDatabase on a real database, for example
     * when a production config cache is picked up instead of phpunit.xml.
     */
    public function test_tests_run_against_in_memory_sqlite(): void
    {
        $this->assertSame('testing', app()->environment());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
    }
}
