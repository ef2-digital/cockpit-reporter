<?php

namespace HappyHorizon\Cockpit\Reporter\Collectors;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Predis\Client;
use Throwable;

class Runtime
{
    public function __invoke(): array
    {
        return [
            'php' => PHP_VERSION,
            'php_extensions' => $this->extensions(),
            'laravel' => app()->version(),
            'os' => $this->os(),
            'database' => $this->database(),
            'redis' => $this->redis(),
            'node' => $this->node(),
        ];
    }

    private function extensions(): array
    {
        $extensions = array_map('strtolower', get_loaded_extensions());
        sort($extensions);

        return $extensions;
    }

    private function os(): string
    {
        $release = @parse_ini_file('/etc/os-release') ?: [];

        return $release['PRETTY_NAME'] ?? PHP_OS_FAMILY.' '.php_uname('r');
    }

    private function database(): array
    {
        $connection = DB::connection();

        return [
            'driver' => $connection->getDriverName(),
            'version' => $connection->getServerVersion(),
            'connections' => $connection->threadCount(),
        ];
    }

    private function redis(): ?string
    {
        if (! extension_loaded('redis') && ! class_exists(Client::class)) {
            return null;
        }

        try {
            $info = Redis::connection()->command('info', ['server']);
        } catch (Throwable) {
            return null;
        }

        return $info['redis_version'] ?? $info['Server']['redis_version'] ?? null;
    }

    /**
     * Node often only exists on the build server, so report what the app asks for.
     */
    private function node(): array
    {
        $nvmrc = @file_get_contents(base_path('.nvmrc'));
        $package = json_decode((string) @file_get_contents(base_path('package.json')), true);

        return [
            'nvmrc' => $nvmrc === false ? null : trim($nvmrc),
            'engines' => $package['engines']['node'] ?? null,
        ];
    }
}
