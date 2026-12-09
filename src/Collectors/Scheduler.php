<?php

namespace HappyHorizon\Cockpit\Reporter\Collectors;

use HappyHorizon\Cockpit\Reporter\Commands\ReportCommand;
use HappyHorizon\Cockpit\Reporter\TaskHistory;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

class Scheduler
{
    public function __invoke(): array
    {
        $tasks = collect(app(Schedule::class)->events())
            ->reject(fn (Event $task) => str_contains((string) $task->command, ReportCommand::NAME))
            ->map(fn (Event $task) => [
                'name' => TaskHistory::name($task),
                'expression' => $task->expression,
                'timezone' => (string) ($task->timezone ?? config('app.timezone')),
                ...TaskHistory::get($task),
            ]);

        return $tasks
            ->groupBy('name')
            ->flatMap(fn ($same) => $same->count() === 1 ? $same : $same->map(fn ($task) => [
                ...$task,
                'name' => "{$task['name']} ({$task['expression']})",
            ]))
            ->values()
            ->all();
    }
}
