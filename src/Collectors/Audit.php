<?php

namespace HappyHorizon\Cockpit\Reporter\Collectors;

use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

class Audit
{
    public function __invoke(): array
    {
        // Sent rather than left out, so Cockpit drops the last audit instead of keeping it...
        if (config('cockpit-reporter.composer') === false) {
            return ['disabled' => true];
        }

        $result = Process::path(base_path())
            ->timeout(120)
            ->run([config('cockpit-reporter.composer'), 'audit', '--locked', '--format=json', '--no-interaction']);

        $audit = json_decode($result->output(), true);

        if (! is_array($audit)) {
            return ['error' => Str::limit(trim($result->errorOutput()) ?: 'composer audit gave no output', 300)];
        }

        return [
            'advisories' => collect((array) ($audit['advisories'] ?? []))->flatten(1)->map(fn (array $advisory) => [
                'package' => $advisory['packageName'],
                'title' => $advisory['title'],
                'cve' => $advisory['cve'] ?? null,
                'severity' => $advisory['severity'] ?? null,
                'link' => $advisory['link'] ?? null,
            ])->values()->all(),
            'abandoned' => array_keys($audit['abandoned'] ?? []),
        ];
    }
}
