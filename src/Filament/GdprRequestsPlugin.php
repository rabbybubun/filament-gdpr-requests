<?php

namespace Rabbybubun\FilamentGdprRequests\Filament;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Rabbybubun\FilamentGdprRequests\Filament\Resources\GdprConsentResource;
use Rabbybubun\FilamentGdprRequests\Filament\Resources\GdprRequestResource;
use Rabbybubun\FilamentGdprRequests\Filament\Widgets\GdprStatsWidget;

/**
 * Optional Filament panel plugin.
 *
 * Only load this class when filament/filament is installed:
 *
 *   use Rabbybubun\FilamentGdprRequests\Filament\GdprRequestsPlugin;
 *
 *   ->plugins([GdprRequestsPlugin::make()])
 *
 * Registers the GDPR Requests + Consent Registry resources and the
 * dashboard stats widget (disable with config filament.widget=false).
 */
class GdprRequestsPlugin implements Plugin
{
    public static function make(): static
    {
        return app(static::class);
    }

    public function getId(): string
    {
        return 'filament-gdpr-requests';
    }

    public function register(Panel $panel): void
    {
        $panel->resources([
            GdprRequestResource::class,
            GdprConsentResource::class,
        ]);

        if ((bool) config('filament-gdpr-requests.filament.widget', true)) {
            $panel->widgets([GdprStatsWidget::class]);
        }
    }

    public function boot(Panel $panel): void
    {
        //
    }
}
