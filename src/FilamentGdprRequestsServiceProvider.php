<?php

namespace Rabbybubun\FilamentGdprRequests;

use Illuminate\Support\ServiceProvider;
use Rabbybubun\FilamentGdprRequests\Console\Commands\CheckDeadlinesCommand;

class FilamentGdprRequestsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__.'/../config/filament-gdpr-requests.php',
            'filament-gdpr-requests'
        );
    }

    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/filament-gdpr-requests.php' => config_path('filament-gdpr-requests.php'),
        ], 'filament-gdpr-requests-config');

        $migration = __DIR__.'/../database/migrations/create_gdpr_requests_table.php.stub';
        $target = database_path('migrations/'.date('Y_m_d_His').'_create_gdpr_requests_table.php');

        // Don't publish a second copy if one already exists.
        if (empty(glob(database_path('migrations/*_create_gdpr_requests_table.php')))) {
            $this->publishes([$migration => $target], 'filament-gdpr-requests-migrations');
        }

        $this->commands([CheckDeadlinesCommand::class]);

        // Filament is optional: only touch Filament classes when installed.
        // The resource itself is added to a panel by the user, either via
        // ->discoverResources() / ->resources([GdprRequests::resourceClass()])
        // or the GdprRequestsPlugin. Nothing here fatals without Filament.
        if (class_exists(\Filament\Resources\Resource::class)) {
            $this->app->singleton(
                'filament-gdpr-requests.resource',
                fn () => GdprRequests::resourceClass()
            );
        }
    }
}
