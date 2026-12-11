<?php

namespace HappyHorizon\Cockpit\Reporter\Commands;

use HappyHorizon\Cockpit\Reporter\Dsn;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Throwable;

class DeployCommand extends Command
{
    protected $signature = 'cockpit:deploy
        {--commit= : The deployed commit (default: git rev-parse HEAD)}
        {--node= : The Node version the assets were built with (default: node --version)}
        {--strict : Fail when Cockpit cannot be reached}';

    protected $description = 'Tell Cockpit about a deploy, with its commit and Node version';

    public function handle(): int
    {
        $dsn = Dsn::parse(config('cockpit-reporter.dsn'));

        if (! $dsn) {
            $this->components->error('MONITORING_DSN is missing or invalid. Copy it from the project page in Cockpit.');

            return self::FAILURE;
        }

        $deploy = array_filter([
            'environment' => config('app.env'),
            'url' => config('app.url'),
            'commit' => $this->option('commit') ?: $this->output(['git', 'rev-parse', 'HEAD']),
            'node' => $this->option('node') ?: $this->output(['node', '--version']),
        ], filled(...));

        try {
            $response = Http::timeout(config('cockpit-reporter.timeout'))
                ->acceptJson()
                ->withToken($dsn->token)
                ->post($dsn->deploysEndpoint, $deploy);
        } catch (ConnectionException $exception) {
            return $this->unreachable($exception->getMessage());
        }

        if ($response->serverError()) {
            return $this->unreachable("Cockpit answered {$response->status()}");
        }

        if ($response->failed()) {
            $this->components->error("Cockpit refused the deploy ({$response->status()}): {$this->reason($response)}");

            return self::FAILURE;
        }

        $this->components->info('Deploy sent.');

        return self::SUCCESS;
    }

    private function output(array $command): ?string
    {
        try {
            $result = Process::path(base_path())->timeout(10)->run($command);
        } catch (Throwable) {
            return null;
        }

        return $result->successful() ? trim($result->output()) : null;
    }

    /**
     * A deploy must not fail because the monitoring is down, unless the caller asks for it.
     */
    private function unreachable(string $reason): int
    {
        if ($this->option('strict')) {
            $this->components->error("Could not reach Cockpit: {$reason}");

            return self::FAILURE;
        }

        $this->components->warn("Could not reach Cockpit, the deploy was not recorded: {$reason}");

        return self::SUCCESS;
    }

    private function reason(Response $response): string
    {
        $errors = $response->json('errors');
        $errors = is_array($errors) ? implode(' ', Arr::flatten($errors)) : '';

        return $errors ?: ($response->json('message') ?? $response->body());
    }
}
