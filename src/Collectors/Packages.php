<?php

namespace HappyHorizon\Cockpit\Reporter\Collectors;

class Packages
{
    public function __invoke(): ?array
    {
        $lock = json_decode((string) @file_get_contents(base_path('composer.lock')), true);

        if (! is_array($lock)) {
            return null;
        }

        $packages = fn (string $key, bool $dev) => array_map(fn (array $package) => [
            'name' => $package['name'],
            'version' => $package['version'],
            'dev' => $dev,
        ], $lock[$key] ?? []);

        return [...$packages('packages', false), ...$packages('packages-dev', true)];
    }
}
