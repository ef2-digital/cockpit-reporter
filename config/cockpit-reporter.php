<?php

return [

    /*
     * The project's DSN from Cockpit, for example https://<token>@cockpit.example.com.
     * Without it, nothing is reported.
     */
    'dsn' => env('MONITORING_DSN'),

    /*
     * The queues to report, as "connection:queue". Empty reports the default queue of the default connection,
     * unless that connection is sync. False reports no queues, for apps that don't run any.
     */
    'queues' => ($queues = env('MONITORING_QUEUES')) === false ? false : array_filter(explode(',', (string) $queues)),

    /*
     * The composer binary for the daily `composer audit`. The scheduler's PATH is often minimal, so set a full path if needed.
     * False skips the audit, for servers without composer.
     */
    'composer' => env('MONITORING_COMPOSER', 'composer'),

    'timeout' => 10,

];
