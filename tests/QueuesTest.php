<?php

use HappyHorizon\Cockpit\Reporter\Collectors\Queues;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

it('reports pending jobs, the oldest one and failed jobs', function () {
    Carbon::setTestNow('2026-01-01 12:00:00');
    Queue::connection('database')->pushRaw('{"displayName":"App\\\\Jobs\\\\SendInvoice"}', 'default');
    Carbon::setTestNow('2026-01-01 12:10:00');
    Queue::connection('database')->pushRaw('{"displayName":"App\\\\Jobs\\\\SendInvoice"}', 'default');

    DB::table('failed_jobs')->insert([
        'uuid' => Str::uuid(),
        'connection' => 'database',
        'queue' => 'default',
        'payload' => '{"displayName":"App\\\\Jobs\\\\SendInvoice"}',
        'exception' => "RuntimeException: Mail server unreachable\n#0 stack trace",
        'failed_at' => '2026-01-01 11:00:00',
    ]);

    $report = (new Queues)();

    expect($report['queues'])->toBe([[
        'connection' => 'database',
        'queue' => 'default',
        'pending' => 2,
        // Laravel 11 can't tell when the oldest pending job was queued...
        'oldest_pending_at' => method_exists(Queue::connection('database'), 'creationTimeOfOldestPendingJob')
            ? '2026-01-01T12:00:00+00:00'
            : null,
        'failed' => 1,
    ]])
        ->and($report['failed_jobs']['count'])->toBe(1)
        ->and($report['failed_jobs']['latest'][0])->toMatchArray([
            'job' => 'App\\Jobs\\SendInvoice',
            'message' => 'RuntimeException: Mail server unreachable',
        ])
        ->and($report['horizon'])->toBeNull();
});

it('reports the queues named in the config', function () {
    config(['cockpit-reporter.queues' => ['database:emails', 'database']]);

    expect(collect((new Queues)()['queues'])->pluck('queue')->all())->toBe(['emails', 'default']);
});

it('reports no queues when they are turned off', function () {
    config(['cockpit-reporter.queues' => false]);

    expect((new Queues)())->toMatchArray(['disabled' => true, 'queues' => []]);
});

it('reads nothing about queues when they are turned off', function () {
    config(['cockpit-reporter.queues' => false]);
    Schema::drop('failed_jobs');

    expect((new Queues)())->toMatchArray(['disabled' => true, 'failed_jobs' => null, 'horizon' => null]);
});

it('skips the default queue when the connection is sync', function () {
    config(['queue.default' => 'sync']);

    expect((new Queues)())->toMatchArray(['disabled' => false, 'queues' => []]);
});

it('reads false from the environment as turned off', function () {
    putenv('MONITORING_QUEUES=false');

    expect((require __DIR__.'/../config/cockpit-reporter.php')['queues'])->toBeFalse();

    putenv('MONITORING_QUEUES=redis:default,redis:emails');

    expect((require __DIR__.'/../config/cockpit-reporter.php')['queues'])->toBe(['redis:default', 'redis:emails']);

    putenv('MONITORING_QUEUES');
});
