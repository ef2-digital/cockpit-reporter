<?php

namespace HappyHorizon\Cockpit\Reporter\Collectors;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Predis\Client;
use Throwable;

class Services
{
    public function __invoke(): array
    {
        return [
            'cache' => $this->check(function () {
                $value = Str::random();
                Cache::put('cockpit-reporter:cache-check', $value, 60);

                return Cache::get('cockpit-reporter:cache-check') === $value;
            }),
            'redis' => extension_loaded('redis') || class_exists(Client::class)
                ? $this->check(fn () => (bool) Redis::connection()->ping())
                : null,
        ];
    }

    private function check(callable $check): array
    {
        try {
            return $check() ? ['ok' => true] : ['ok' => false, 'message' => 'Unexpected response'];
        } catch (Throwable $exception) {
            return ['ok' => false, 'message' => Str::limit($exception->getMessage(), 300)];
        }
    }
}
