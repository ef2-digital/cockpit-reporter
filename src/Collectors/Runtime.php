<?php

namespace HappyHorizon\Cockpit\Reporter\Collectors;

use Illuminate\Database\Connection;
use Illuminate\Database\MySqlConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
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

    /**
     * Caught here rather than by the report, so a database that's down doesn't take the PHP and Laravel versions with it.
     */
    private function database(): array
    {
        try {
            $connection = DB::connection();

            return [
                'driver' => $this->driver($connection),
                'version' => $connection->getServerVersion(),
                'connections' => $connection->threadCount(),
            ];
        } catch (Throwable $exception) {
            return ['error' => Str::limit($exception->getMessage(), 300)];
        }
    }

    /**
     * MariaDB behind the mysql driver: Laravel strips "MariaDB" from its server version, so name it here.
     */
    private function driver(Connection $connection): string
    {
        return $connection instanceof MySqlConnection && $connection->isMaria()
            ? 'mariadb'
            : $connection->getDriverName();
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
