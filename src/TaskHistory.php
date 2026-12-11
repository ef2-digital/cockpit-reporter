<?php

namespace HappyHorizon\Cockpit\Reporter;

use Illuminate\Console\Application as Artisan;
use Illuminate\Console\Events\ScheduledBackgroundTaskFinished;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Remembers the last run of every scheduled task, one cache key per task so parallel tasks don't overwrite each other.
 */
class TaskHistory
{
    public function subscribe(Dispatcher $events): array
    {
        return [
            ScheduledTaskStarting::class => 'starting',
            ScheduledTaskFinished::class => 'finished',
            ScheduledBackgroundTaskFinished::class => 'finished',
            ScheduledTaskFailed::class => 'failed',
        ];
    }

    public function starting(ScheduledTaskStarting $event): void
    {
        $this->put($event->task, [
            'last_started_at' => now()->toIso8601String(),
            'last_finished_at' => null,
            'duration_ms' => null,
            'status' => 'running',
            'exit_code' => null,
            'message' => null,
        ]);
    }

    public function finished(ScheduledTaskFinished|ScheduledBackgroundTaskFinished $event): void
    {
        // The scheduler fires "finished" as soon as it has started a background task, so that one waits for `schedule:finish`.
        if ($event instanceof ScheduledTaskFinished && $event->task->runInBackground) {
            return;
        }

        $failed = ! in_array($event->task->exitCode, [null, 0], true);

        $this->put($event->task, [
            'last_finished_at' => now()->toIso8601String(),
            'duration_ms' => $event instanceof ScheduledTaskFinished
                ? (int) round($event->runtime * 1000)
                : $this->msSinceStart($event->task),
            'status' => $failed ? 'failed' : 'succeeded',
            'exit_code' => $event->task->exitCode,
            'message' => $failed ? "Exited with code {$event->task->exitCode}" : null,
        ]);
    }

    /**
     * A command with a non-zero exit code fires "finished" first and then "failed", so this overrides the result.
     */
    public function failed(ScheduledTaskFailed $event): void
    {
        $runtime = $event->runtime ?? null;

        $this->put($event->task, array_filter([
            'last_finished_at' => now()->toIso8601String(),
            'duration_ms' => $runtime === null ? null : (int) round($runtime * 1000),
            'status' => 'failed',
            'message' => Str::limit($event->exception->getMessage(), 500),
        ], fn ($value) => $value !== null));
    }

    /**
     * A background task finishes in another process, which only knows when it started from the cache (to the second).
     * When runs may overlap, a newer run can have replaced that start, so the duration is left unknown.
     */
    private function msSinceStart(Event $task): ?int
    {
        if (! $task->withoutOverlapping) {
            return null;
        }

        $started = self::get($task)['last_started_at'] ?? null;

        return $started === null ? null : (int) Carbon::parse($started)->diffInMilliseconds(now(), absolute: true);
    }

    public static function get(Event $task): array
    {
        return Cache::get(self::key($task), []);
    }

    public static function name(Event $task): string
    {
        if ($task->description) {
            return $task->description;
        }

        $command = str_replace([Artisan::phpBinary(), Artisan::artisanBinary()], ['php', 'artisan'], (string) $task->command);

        return Str::after($command, 'php artisan ') ?: $task->getSummaryForDisplay();
    }

    private function put(Event $task, array $values): void
    {
        Cache::forever(self::key($task), array_merge(self::get($task), $values));
    }

    private static function key(Event $task): string
    {
        return 'cockpit-reporter:task:'.sha1($task->expression.self::name($task));
    }
}
