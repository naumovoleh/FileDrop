<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use LogicException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        if ($app['db']->connection()->getDatabaseName() !== 'filedrop_test') {
            throw new LogicException('Tests require the isolated filedrop_test database.');
        }

        return $app;
    }
}
