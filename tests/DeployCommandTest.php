<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    Process::fake([
        '*rev-parse*' => Process::result("4f2c9e1a7b3d\n"),
        '*node*' => Process::result("v22.11.0\n"),
    ]);
});

it('sends the deploy with the commit and Node version it finds', function () {
    Http::fake(['cockpit.example.com/*' => Http::response(status: 201)]);

    $this->artisan('cockpit:deploy')->assertSuccessful();

    Http::assertSent(fn (Request $request) => $request->url() === 'https://cockpit.example.com/api/deploys'
        && $request->hasHeader('Authorization', 'Bearer secret-token')
        && $request->data() === [
            'environment' => 'production',
            'url' => 'https://shop.example.com',
            'commit' => '4f2c9e1a7b3d',
            'node' => 'v22.11.0',
        ]);
});

it('prefers the commit and Node version it is given', function () {
    Http::fake(['cockpit.example.com/*' => Http::response(status: 201)]);

    $this->artisan('cockpit:deploy', ['--commit' => 'abc123', '--node' => '20.18.0'])->assertSuccessful();

    Http::assertSent(fn (Request $request) => $request['commit'] === 'abc123' && $request['node'] === '20.18.0');
    Process::assertNothingRan();
});

it('leaves out what it cannot find', function () {
    Http::fake(['cockpit.example.com/*' => Http::response(status: 201)]);
    Process::fake([
        '*rev-parse*' => Process::result(errorOutput: 'not a git repository', exitCode: 128),
        '*node*' => Process::result(errorOutput: 'command not found', exitCode: 127),
    ]);

    $this->artisan('cockpit:deploy')->assertSuccessful();

    Http::assertSent(fn (Request $request) => $request->data() === [
        'environment' => 'production',
        'url' => 'https://shop.example.com',
    ]);
});

it('fails without a DSN', function () {
    config(['cockpit-reporter.dsn' => null]);

    $this->artisan('cockpit:deploy')->assertFailed();

    Http::assertNothingSent();
});

it('fails when Cockpit refuses the token', function () {
    Http::fake(['cockpit.example.com/*' => Http::response(['message' => 'Unauthenticated.'], 401)]);

    $this->artisan('cockpit:deploy')
        ->expectsOutputToContain('Cockpit refused the deploy (401): Unauthenticated.')
        ->assertFailed();
});

it('fails with the validation errors', function () {
    Http::fake(['cockpit.example.com/*' => Http::response([
        'message' => 'The given data was invalid.',
        'errors' => ['url' => ['The url must be a valid URL.']],
    ], 422)]);

    $this->artisan('cockpit:deploy')
        ->expectsOutputToContain('The url must be a valid URL.')
        ->assertFailed();
});

it('warns but does not block the deploy when Cockpit is unreachable', function () {
    Http::fake(fn () => throw new ConnectionException('Connection timed out'));

    $this->artisan('cockpit:deploy')
        ->expectsOutputToContain('Could not reach Cockpit')
        ->assertSuccessful();
});

it('treats a server error like an unreachable Cockpit', function () {
    Http::fake(['cockpit.example.com/*' => Http::response(status: 503)]);

    $this->artisan('cockpit:deploy')
        ->expectsOutputToContain('Cockpit answered 503')
        ->assertSuccessful();
});

it('fails when Cockpit is unreachable in strict mode', function () {
    Http::fake(fn () => throw new ConnectionException('Connection timed out'));

    $this->artisan('cockpit:deploy', ['--strict' => true])->assertFailed();
});
