<?php

namespace HappyHorizon\Cockpit\Reporter;

use HappyHorizon\Cockpit\Reporter\Collectors\Audit;
use HappyHorizon\Cockpit\Reporter\Collectors\Configuration;
use HappyHorizon\Cockpit\Reporter\Collectors\Packages;
use HappyHorizon\Cockpit\Reporter\Collectors\Queues;
use HappyHorizon\Cockpit\Reporter\Collectors\Runtime;
use HappyHorizon\Cockpit\Reporter\Collectors\Scheduler;
use HappyHorizon\Cockpit\Reporter\Collectors\Sentry;
use HappyHorizon\Cockpit\Reporter\Collectors\Services;
use Illuminate\Support\Str;
use Throwable;

class Report
{
    public const SCHEMA = 1;

    /**
     * @param  bool  $daily  Adds the slower or larger parts: installed packages and `composer audit`.
     */
    public function build(bool $daily = false): array
    {
        $report = [
            'schema' => self::SCHEMA,
            'environment' => config('app.env'),
            'url' => config('app.url'),
            'reported_at' => now()->toIso8601String(),
            'maintenance' => app()->isDownForMaintenance(),
            'runtime' => $this->collect(Runtime::class),
            'scheduler' => $this->collect(Scheduler::class),
            'queues' => $this->collect(Queues::class),
            'services' => $this->collect(Services::class),
            'sentry' => $this->collect(Sentry::class),
            'config' => $this->collect(Configuration::class),
        ];

        if ($daily) {
            $report['packages'] = $this->collect(Packages::class);
            $report['audit'] = $this->collect(Audit::class);
        }

        return $report;
    }

    /**
     * One broken part shouldn't stop the rest of the report.
     */
    private function collect(string $collector): mixed
    {
        try {
            return app($collector)();
        } catch (Throwable $exception) {
            return ['error' => Str::limit($exception->getMessage(), 300)];
        }
    }
}
