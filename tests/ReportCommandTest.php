<?php

use HappyHorizon\Cockpit\Reporter\Commands\ReportCommand;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    Http::fake(['cockpit.example.com/*' => Http::response(status: 202)]);
    Process::fake(['*' => Process::result(json_encode([
        'advisories' => ['guzzlehttp/guzzle' => [[
            'packageName' => 'guzzlehttp/guzzle',
            'title' => 'Header leak',
            'cve' => 'CVE-2022-0001',
            'severity' => 'high',
            'link' => 'https://example.com/advisory',
        ]]],
        'abandoned' => ['old/package' => null],
    ]), exitCode: 1)]);
});

it('pushes a schema 1 report with the DSN token', function () {
    $this->artisan('cockpit:report')->assertSuccessful();

    Http::assertSent(fn (Request $request) => $request->url() === 'https://cockpit.example.com/api/reports'
        && $request->hasHeader('Authorization', 'Bearer secret-token')
        && $request['schema'] === 1
        && $request['environment'] === 'production'
        && $request['url'] === 'https://shop.example.com'
        && $request['runtime']['php'] === PHP_VERSION
        && $request['runtime']['laravel'] === app()->version()
        && $request['runtime']['database']['driver'] === 'sqlite'
        && $request['services']['cache'] === ['ok' => true]
        && $request['config']['queue_connection'] === 'database');
});

it('sends the packages and composer audit once a day', function () {
    $this->artisan('cockpit:report')->assertSuccessful();
    $this->artisan('cockpit:report')->assertSuccessful();

    $reports = Http::recorded()->map(fn ($pair) => $pair[0]->data());

    expect($reports[0])->toHaveKeys(['packages', 'audit'])
        ->and($reports[0]['audit']['advisories'][0])->toMatchArray(['package' => 'guzzlehttp/guzzle', 'cve' => 'CVE-2022-0001'])
        ->and($reports[0]['audit']['abandoned'])->toBe(['old/package'])
        ->and($reports[1])->not->toHaveKeys(['packages', 'audit']);
});

it('skips composer audit when composer is turned off', function () {
    config(['cockpit-reporter.composer' => false]);

    $this->artisan('cockpit:report')->assertSuccessful();

    Process::assertNothingRan();
    Http::assertSent(fn (Request $request) => $request['audit'] === ['disabled' => true]
        && array_key_exists('packages', $request->data()));
});

it('fails without a DSN', function () {
    config(['cockpit-reporter.dsn' => null]);

    $this->artisan('cockpit:report')->assertFailed();

    Http::assertNothingSent();
});

it('fails when Cockpit refuses the report', function () {
    config(['cockpit-reporter.dsn' => 'https://wrong-token@other.example.com']);
    Http::fake(['other.example.com/*' => Http::response(['message' => 'Unauthenticated.'], 401)]);

    $this->artisan('cockpit:report')->assertFailed();
});

it('schedules itself every minute, even in maintenance mode', function () {
    $task = collect(app(Schedule::class)->events())
        ->first(fn ($task) => str_contains((string) $task->command, ReportCommand::NAME));

    expect($task->expression)->toBe('* * * * *')
        ->and($task->runsInMaintenanceMode())->toBeTrue();
});

it('reports maintenance mode', function () {
    app()->maintenanceMode()->activate([]);

    $this->artisan('cockpit:report')->assertSuccessful();

    app()->maintenanceMode()->deactivate();
    $this->artisan('cockpit:report')->assertSuccessful();

    $reports = Http::recorded()->map(fn ($pair) => $pair[0]->data());

    expect($reports[0]['maintenance'])->toBeTrue()
        ->and($reports[1]['maintenance'])->toBeFalse();
});
