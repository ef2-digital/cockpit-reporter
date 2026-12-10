<?php

namespace HappyHorizon\Cockpit\Reporter\Collectors;

use Sentry\Laravel\ServiceProvider;

class Sentry
{
    public function __invoke(): array
    {
        $dsn = (string) config('sentry.dsn');
        $path = trim((string) parse_url($dsn, PHP_URL_PATH), '/');

        return [
            'dsn_set' => $dsn !== '',
            'sdk_installed' => class_exists(ServiceProvider::class),
            'project_id' => $path === '' ? null : basename($path),
        ];
    }
}
