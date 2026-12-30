<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Monolog\Handler\TestHandler;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Refuse to run database traits (RefreshDatabase etc.) against anything
     * but the in-memory SQLite database from phpunit.xml. This server runs
     * the live site, so a stray config cache must never reach MySQL.
     */
    protected function setUpTraits()
    {
        $connection = config('database.default');
        $database = config("database.connections.{$connection}.database");

        if (! app()->environment('testing') || $connection !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException(
                "Refusing to run tests against [{$connection}:{$database}] in [".app()->environment().'].'
                .' Run `php artisan config:clear` or check phpunit.xml.'
            );
        }

        return parent::setUpTraits();
    }

    /**
     * Keep tests off the outside world: the archive disk points at the real
     * Storage Box mount, and the WhatsApp/OneDrive clients at real APIs.
     */
    protected function setUp(): void
    {
        parent::setUp();

        // Tests must not add to the real record of access differences.
        config(['logging.channels.access' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);

        config(['filesystems.disks.storagebox.root' => storage_path('framework/testing/storagebox')]);
        Http::preventStrayRequests();
    }
}
