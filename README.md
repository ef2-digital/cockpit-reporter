# Cockpit reporter

Reports the health of a Laravel app to Cockpit: scheduled tasks, queues, versions, services and a few configuration values. The app pushes a JSON report every minute, so it needs no public endpoint and works behind a firewall. When the reports stop, Cockpit knows the scheduler (or the server) is down.

Requires PHP 8.2+ and Laravel 11 or newer.

## Installation

```bash
composer require happy-horizon/cockpit-reporter
```

Copy the DSN from the project page in Cockpit into `.env`:

```ini
MONITORING_DSN=https://<token>@cockpit.example.com
```

That's it. The package schedules `php artisan cockpit:report` every minute, so the app's scheduler must run (`* * * * * php artisan schedule:run`). It keeps running in maintenance mode, so Cockpit can tell `php artisan down` apart from a stopped scheduler. Every server and environment of the app uses the same DSN: Cockpit creates the environment from `APP_ENV` and `APP_URL` on its first report.

Run `php artisan cockpit:report` by hand to check the connection.

### Deploys

Add this to the deploy script or CI job, after the deploy:

```bash
php artisan cockpit:deploy
```

It tells Cockpit the environment (`APP_ENV`), the URL (`APP_URL`), the commit (`git rev-parse HEAD`) and the Node version the assets were built with (`node --version`). Node often exists only on the build server, so Cockpit checks this version instead of the one the app declares. When git or node is not available where the command runs, pass the values yourself, or the command leaves them out:

```bash
php artisan cockpit:deploy --commit="$CI_COMMIT_SHA" --node="$(node --version)"
```

A wrong DSN or invalid data fails the command. When Cockpit can't be reached, it only warns and exits with 0, so the monitoring never blocks a deploy. Pass `--strict` to fail instead.

## Settings

All optional:

| Variable | Default | |
| --- | --- | --- |
| `MONITORING_QUEUES` | the default queue | Queues to report, as `connection:queue`, comma-separated. For example `redis:default,redis:emails`. Set `false` for an app that runs no queues. With a `sync` connection no queue is reported. |
| `MONITORING_COMPOSER` | `composer` | The composer binary for the daily `composer audit`. The scheduler often has a minimal `PATH`, so use a full path when needed. Set `false` to skip the audit, for example on a server without composer. |

Publish the config file with `php artisan vendor:publish --tag=cockpit-reporter-config`.

## What it reports

Every minute:

- **Maintenance mode:** whether the app is down with `php artisan down`.
- **Scheduler:** every scheduled task with its last start, finish, duration and result, from Laravel's scheduled-task events.
- **Queues:** per queue the pending jobs, when the oldest pending job was queued (Laravel 12+), and failed jobs; the latest failed jobs; Horizon status and supervisors when Horizon is installed.
- **Runtime:** PHP version and extensions, Laravel, OS, database driver, version and connection count, Redis version, and the Node version the app asks for (`.nvmrc`, `engines` in `package.json`).
- **Services:** whether the cache and Redis respond.
- **Sentry:** whether a DSN is set, whether the SDK is installed, and the Sentry project ID.
- **Configuration:** `APP_DEBUG`, Debugbar, the log channel, the queue connection and the mailer. Cockpit decides which values are a problem in which environment.

Once a day: the packages from `composer.lock` and the result of `composer audit`.

The payload is versioned (`"schema": 1`), so Cockpit keeps accepting reports from older versions of this package.

## Tests

```bash
composer install
composer check
```

`composer check` runs Pint (`composer lint` fixes the style), PHPStan with Larastan, and the Pest tests. CI runs the same on every push and pull request, with the tests on Laravel 11, 12 and 13.
