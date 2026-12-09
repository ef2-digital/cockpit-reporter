<?php

namespace HappyHorizon\Cockpit\Reporter\Commands;

use HappyHorizon\Cockpit\Reporter\Dsn;
use HappyHorizon\Cockpit\Reporter\Report;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class ReportCommand extends Command
{
    public const NAME = 'cockpit:report';

    private const DAILY_KEY = 'cockpit-reporter:daily-reported';

    protected $signature = self::NAME.' {--daily : Also send the installed packages and composer audit}';

    protected $description = 'Send a health report to Cockpit';

    public function handle(Report $report): int
    {
        $dsn = Dsn::parse(config('cockpit-reporter.dsn'));

        if (! $dsn) {
            $this->components->error('MONITORING_DSN is missing or invalid. Copy it from the project page in Cockpit.');

            return self::FAILURE;
        }

        $daily = $this->option('daily') || ! Cache::has(self::DAILY_KEY);

        try {
            $response = Http::timeout(config('cockpit-reporter.timeout'))
                ->acceptJson()
                ->withToken($dsn->token)
                ->post($dsn->endpoint, $report->build($daily));
        } catch (ConnectionException $exception) {
            $this->components->error("Could not reach Cockpit: {$exception->getMessage()}");

            return self::FAILURE;
        }

        if ($response->failed()) {
            $this->components->error("Cockpit refused the report ({$response->status()}): {$response->body()}");

            return self::FAILURE;
        }

        if ($daily) {
            Cache::put(self::DAILY_KEY, true, now()->addDay());
        }

        $this->components->info('Report sent.');

        return self::SUCCESS;
    }
}
