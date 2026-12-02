<?php

namespace Tests\Feature;

use RuntimeException;
use Tests\TestCase;

/** The suite must never run against the real ember_house database. */
class TestDatabaseGuardTest extends TestCase
{
    public function test_the_suite_is_running_on_the_test_database(): void
    {
        $this->assertSame('ember_house_test', config('database.connections.pgsql.database'));
    }

    public function test_the_guard_refuses_a_real_database(): void
    {
        config(['database.connections.pgsql.database' => 'ember_house']);

        $this->expectException(RuntimeException::class);
        $this->guardAgainstRealDatabase();
    }
}
