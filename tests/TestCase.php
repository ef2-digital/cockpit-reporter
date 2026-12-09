<?php

namespace HappyHorizon\Cockpit\Reporter\Tests;

use HappyHorizon\Cockpit\Reporter\ReporterServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [ReporterServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set([
            'app.env' => 'production',
            'app.url' => 'https://shop.example.com',
            'cache.default' => 'array',
            'database.default' => 'testing',
            'queue.default' => 'database',
            'queue.failed.driver' => 'database-uuids',
            'queue.failed.database' => 'testing',
            'cockpit-reporter.dsn' => 'https://secret-token@cockpit.example.com',
        ]);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(dirname(__DIR__).'/vendor/orchestra/testbench-core/laravel/migrations');
    }
}
