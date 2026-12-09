<?php

use HappyHorizon\Cockpit\Reporter\Collectors\Scheduler;
use Illuminate\Console\Scheduling\Schedule;

it('reports every scheduled task with the result of its last run', function () {
    $schedule = app(Schedule::class);
    $schedule->call(fn () => null)->name('prune-carts')->everyMinute();
    $schedule->call(fn () => throw new RuntimeException('Mail server unreachable'))->name('send-invoices')->everyMinute();
    $schedule->command('inspire')->daily();

    $this->artisan('schedule:run');

    $tasks = collect((new Scheduler)())->keyBy('name');

    expect($tasks->keys()->all())->toEqualCanonicalizing(['prune-carts', 'send-invoices', 'inspire'])
        ->and($tasks['prune-carts'])->toMatchArray(['status' => 'succeeded', 'expression' => '* * * * *'])
        ->and($tasks['prune-carts']['duration_ms'])->toBeInt()
        ->and($tasks['send-invoices'])->toMatchArray(['status' => 'failed', 'message' => 'Mail server unreachable'])
        ->and($tasks['inspire'])->not->toHaveKey('status');
});

it('tells tasks with the same name apart by their schedule', function () {
    $schedule = app(Schedule::class);
    $schedule->command('inspire')->hourly();
    $schedule->command('inspire')->daily();

    expect(collect((new Scheduler)())->pluck('name')->all())
        ->toBe(['inspire (0 * * * *)', 'inspire (0 0 * * *)']);
});
