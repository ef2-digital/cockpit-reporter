<?php

namespace HappyHorizon\Cockpit\Reporter;

use HappyHorizon\Cockpit\Reporter\Commands\DeployCommand;
use HappyHorizon\Cockpit\Reporter\Commands\ReportCommand;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class ReporterServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('cockpit-reporter')
            ->hasConfigFile()
            ->hasCommands([ReportCommand::class, DeployCommand::class]);
    }

    public function packageBooted(): void
    {
        Event::subscribe(TaskHistory::class);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            if (blank(config('cockpit-reporter.dsn'))) {
                return;
            }

            $schedule->command(ReportCommand::class)
                ->everyMinute()
                ->withoutOverlapping(5)
                ->runInBackground();
        });
    }
}
