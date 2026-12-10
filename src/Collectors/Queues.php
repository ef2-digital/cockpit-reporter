<?php

namespace HappyHorizon\Cockpit\Reporter\Collectors;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Throwable;

class Queues
{
    private const LATEST_FAILED = 5;

    public function __invoke(): array
    {
        return [
            'connection' => config('queue.default'),
            'disabled' => config('cockpit-reporter.queues') === false,
            'queues' => array_map($this->queue(...), $this->names()),
            'failed_jobs' => $this->failedJobs(),
            'horizon' => $this->horizon(),
        ];
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    private function names(): array
    {
        $names = config('cockpit-reporter.queues');

        if ($names === false) {
            return [];
        }

        // A sync or null connection never holds jobs, so there's nothing to measure...
        if (! $names && in_array(config('queue.default'), ['sync', 'null'], true)) {
            return [];
        }

        $names = $names ?: [config('queue.default')];

        return array_map(function (string $name) {
            [$connection, $queue] = array_pad(explode(':', trim($name), 2), 2, null);

            return [$connection, $queue ?? config("queue.connections.{$connection}.queue", 'default')];
        }, $names);
    }

    private function queue(array $name): array
    {
        [$connection, $queue] = $name;
        $result = ['connection' => $connection, 'queue' => $queue];

        try {
            $driver = Queue::connection($connection);
            $oldest = method_exists($driver, 'creationTimeOfOldestPendingJob')
                ? $driver->creationTimeOfOldestPendingJob($queue)
                : null;

            $result['pending'] = method_exists($driver, 'pendingSize') ? $driver->pendingSize($queue) : $driver->size($queue);
            $result['oldest_pending_at'] = $oldest ? Carbon::createFromTimestamp($oldest)->toIso8601String() : null;
        } catch (Throwable $exception) {
            $result['error'] = Str::limit($exception->getMessage(), 300);
        }

        $result['failed'] = $this->failedTable()?->where('connection', $connection)->where('queue', $queue)->count();

        return $result;
    }

    private function failedJobs(): ?array
    {
        $table = $this->failedTable();

        if (! $table) {
            return null;
        }

        $latest = (clone $table)->latest('failed_at')->limit(self::LATEST_FAILED)->get();

        return [
            'count' => $table->count(),
            'latest' => $latest->map(fn ($job) => [
                'connection' => $job->connection,
                'queue' => $job->queue,
                'job' => json_decode($job->payload, true)['displayName'] ?? null,
                'message' => Str::limit(Str::before($job->exception, "\n"), 300),
                'failed_at' => Carbon::parse($job->failed_at)->toIso8601String(),
            ])->all(),
        ];
    }

    private function failedTable(): ?\Illuminate\Database\Query\Builder
    {
        if (! in_array(config('queue.failed.driver'), ['database', 'database-uuids'], true)) {
            return null;
        }

        try {
            return DB::connection(config('queue.failed.database'))->table(config('queue.failed.table', 'failed_jobs'));
        } catch (Throwable) {
            return null;
        }
    }

    private function horizon(): ?array
    {
        if (! class_exists(\Laravel\Horizon\Horizon::class)) {
            return null;
        }

        $masters = collect(app(\Laravel\Horizon\Contracts\MasterSupervisorRepository::class)->all());
        $supervisors = collect(app(\Laravel\Horizon\Contracts\SupervisorRepository::class)->all());

        $status = match (true) {
            $masters->isEmpty() => 'inactive',
            $masters->every(fn ($master) => $master->status === 'paused') => 'paused',
            default => 'running',
        };

        return [
            'status' => $status,
            'supervisors' => $supervisors->map(fn ($supervisor) => [
                'name' => $supervisor->name,
                'status' => $supervisor->status,
                'processes' => array_sum((array) $supervisor->processes),
            ])->values()->all(),
        ];
    }
}
