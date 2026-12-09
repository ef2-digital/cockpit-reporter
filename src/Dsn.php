<?php

namespace HappyHorizon\Cockpit\Reporter;

final class Dsn
{
    public function __construct(
        public readonly string $token,
        public readonly string $endpoint,
    ) {}

    /**
     * Reads a DSN like https://<token>@cockpit.example.com into the token and the reports endpoint.
     */
    public static function parse(?string $dsn): ?self
    {
        $parts = parse_url(trim((string) $dsn));

        if (! isset($parts['scheme'], $parts['host'], $parts['user'])) {
            return null;
        }

        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = rtrim($parts['path'] ?? '', '/');

        return new self(
            rawurldecode($parts['user']),
            "{$parts['scheme']}://{$parts['host']}{$port}{$path}/api/reports",
        );
    }
}
