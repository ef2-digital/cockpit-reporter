<?php

use HappyHorizon\Cockpit\Reporter\Collectors\Scheduler;
use Illuminate\Console\Events\ScheduledBackgroundTaskFinished;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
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

it('keeps a background task running until it has finished', function () {
    $this->freezeSecond();
    $task = app(Schedule::class)->command('inspire')->name('import-feeds')->everyMinute()->withoutOverlapping()->runInBackground();
    $report = fn () => collect((new Scheduler)())->keyBy('name')['import-feeds'];

    event(new ScheduledTaskStarting($task));
    event(new ScheduledTaskFinished($task, 0.01));

    expect($report())->toMatchArray(['status' => 'running', 'duration_ms' => null]);

    $this->travel(3)->seconds();
    $task->exitCode = 0;
    event(new ScheduledBackgroundTaskFinished($task));

    expect($report())->toMatchArray(['status' => 'succeeded', 'duration_ms' => 3000]);
});

it('leaves the duration of a background task unknown when its runs may overlap', function () {
    $this->freezeSecond();
    $task = app(Schedule::class)->command('inspire')->name('import-feeds')->everyMinute()->runInBackground();
    $report = fn () => collect((new Scheduler)())->keyBy('name')['import-feeds'];

    event(new ScheduledTaskStarting($task));
    $this->travel(1)->minutes();
    event(new ScheduledTaskStarting($task));
    $task->exitCode = 0;
    event(new ScheduledBackgroundTaskFinished($task));

    expect($report())->toMatchArray(['status' => 'succeeded', 'duration_ms' => null]);
});
