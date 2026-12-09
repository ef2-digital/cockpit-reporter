<?php

return [

    /*
     * The project's DSN from Cockpit, for example https://<token>@cockpit.example.com.
     * Without it, nothing is reported.
     */
    'dsn' => env('MONITORING_DSN'),

    /*
     * The queues to report, as "connection:queue". Empty reports the default queue of the default connection.
     */
    'queues' => array_filter(explode(',', (string) env('MONITORING_QUEUES', ''))),

    /*
     * The composer binary for the daily `composer audit`. The scheduler's PATH is often minimal, so set a full path if needed.
     */
    'composer' => env('MONITORING_COMPOSER', 'composer'),

    'timeout' => 10,

];
