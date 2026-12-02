<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Runs before RefreshDatabase and the other testing traits.
     * Tests wipe the database they run on, so refuse to start unless it is a test database.
     */
    protected function setUpTraits()
    {
        $this->guardAgainstRealDatabase();

        return parent::setUpTraits();
    }

    protected function guardAgainstRealDatabase(): void
    {
        $connection = config('database.default');
        $database = (string) config("database.connections.{$connection}.database");

        $isTestDatabase = $database === ':memory:' || str_ends_with($database, '_test');

        if (! $isTestDatabase) {
            throw new RuntimeException(
                "Refusing to run tests on database [{$database}]. Tests wipe their database, so it must be a *_test database. ".
                'If settings are cached, run: php artisan config:clear'
            );
        }
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
