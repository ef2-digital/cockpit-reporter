<?php

use HappyHorizon\Cockpit\Reporter\Collectors\Runtime;

it('reports the database driver and version', function () {
    expect((new Runtime)()['database'])->toMatchArray(['driver' => 'sqlite'])
        ->toHaveKey('version');
});

it('still reports PHP and Laravel when the database is down', function () {
    config(['database.connections.broken' => ['driver' => 'pgsql', 'host' => '127.0.0.1', 'port' => 1, 'database' => 'none']]);
    config(['database.default' => 'broken']);

    $runtime = (new Runtime)();
    config(['database.default' => 'testing']);

    expect($runtime['php'])->toBe(PHP_VERSION)
        ->and($runtime['laravel'])->toBe(app()->version())
        ->and($runtime['database'])->toHaveKey('error');
});
