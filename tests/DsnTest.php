<?php

use HappyHorizon\Cockpit\Reporter\Dsn;

it('reads the token and the reports endpoint from a DSN', function () {
    $dsn = Dsn::parse('https://abc123@cockpit.example.com');

    expect($dsn->token)->toBe('abc123')
        ->and($dsn->endpoint)->toBe('https://cockpit.example.com/api/reports');
});

it('keeps a port and a path', function () {
    expect(Dsn::parse('http://abc123@localhost:8080/monitor/')->endpoint)
        ->toBe('http://localhost:8080/monitor/api/reports');
});

it('refuses a DSN without a token', function (?string $dsn) {
    expect(Dsn::parse($dsn))->toBeNull();
})->with([null, '', 'https://cockpit.example.com', 'not a dsn']);

it('derives the deploys endpoint', function () {
    expect(Dsn::parse('http://abc123@localhost:8080/monitor')->deploysEndpoint)
        ->toBe('http://localhost:8080/monitor/api/deploys');
});
