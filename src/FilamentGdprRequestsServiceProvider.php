<?php

namespace Rabbybubun\FilamentGdprRequests;

use Illuminate\Support\ServiceProvider;
use Rabbybubun\FilamentGdprRequests\Console\Commands\CheckDeadlinesCommand;
use Rabbybubun\FilamentGdprRequests\Console\Commands\SendSlaRemindersCommand;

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
        // Dashboard widget view (only rendered when Filament is present).
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'filament-gdpr-requests');

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/filament-gdpr-requests.php' => config_path('filament-gdpr-requests.php'),
        ], 'filament-gdpr-requests-config');

        $this->publishes([
            __DIR__.'/../resources/views' => resource_path('views/vendor/filament-gdpr-requests'),
        ], 'filament-gdpr-requests-views');

        // Publish each migration once; never a second copy.
        $migrations = [];
        foreach ([
            'create_gdpr_requests_table' => __DIR__.'/../database/migrations/create_gdpr_requests_table.php.stub',
            'create_gdpr_consents_table' => __DIR__.'/../database/migrations/create_gdpr_consents_table.php.stub',
        ] as $name => $stub) {
            if (empty(glob(database_path('migrations/*_'.$name.'.php')))) {
                $migrations[$stub] = database_path('migrations/'.date('Y_m_d_His').'_'.$name.'.php');
            }
        }
        if ($migrations !== []) {
            $this->publishes($migrations, 'filament-gdpr-requests-migrations');
        }

        $this->commands([
            CheckDeadlinesCommand::class,
            SendSlaRemindersCommand::class,
        ]);

        // Filament is optional: only touch Filament classes when installed.
        // Resources/widget are added to a panel by the user, either via
        // ->resources(array_filter([GdprRequests::resourceClass(), ...]))
        // or the GdprRequestsPlugin. Nothing here fatals without Filament.
        if (class_exists(\Filament\Resources\Resource::class)) {
            $this->app->singleton(
                'filament-gdpr-requests.resource',
                fn () => GdprRequests::resourceClass()
            );
            $this->app->singleton(
                'filament-gdpr-requests.consent-resource',
                fn () => GdprRequests::consentResourceClass()
            );
            $this->app->singleton(
                'filament-gdpr-requests.widget',
                fn () => GdprRequests::widgetClass()
            );
        }
    }
}
