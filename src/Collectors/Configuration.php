<?php

namespace HappyHorizon\Cockpit\Reporter\Collectors;

use Barryvdh\Debugbar\ServiceProvider;

/**
 * Raw settings only: Cockpit decides which values are a problem in which environment.
 */
class Configuration
{
    public function __invoke(): array
    {
        $log = config('logging.default');

        return [
            'app_debug' => (bool) config('app.debug'),
            'debugbar' => $this->debugbarEnabled(),
            'log_channel' => $log,
            'log_stack' => config("logging.channels.{$log}.driver") === 'stack'
                ? array_values((array) config("logging.channels.{$log}.channels"))
                : null,
            'queue_connection' => config('queue.default'),
            'mail_mailer' => config('mail.default'),
        ];
    }

    /**
     * Debugbar follows APP_DEBUG unless DEBUGBAR_ENABLED says otherwise...
     */
    private function debugbarEnabled(): bool
    {
        if (! class_exists(ServiceProvider::class)) {
            return false;
        }

        return (bool) (config('debugbar.enabled') ?? config('app.debug'));
    }
}
