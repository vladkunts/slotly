<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();

        // Tests wipe the database, so refuse to run against anything but a test database.
        $database = $app['config']['database.connections.pgsql.database'];

        if (! preg_match('/_test(_\d+)?$/', $database)) {
            throw new RuntimeException("Refusing to run tests against database [{$database}].");
        }

        return $app;
    }
}
