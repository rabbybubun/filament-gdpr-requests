<?php

namespace Rabbybubun\FilamentGdprRequests\Filament;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Rabbybubun\FilamentGdprRequests\Filament\Resources\GdprRequestResource;

/**
 * Optional Filament panel plugin.
 *
 * Only load this class when filament/filament is installed:
 *
 *   use Rabbybubun\FilamentGdprRequests\Filament\GdprRequestsPlugin;
 *
 *   ->plugins([GdprRequestsPlugin::make()])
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
        $panel->resources([GdprRequestResource::class]);
    }

    public function boot(Panel $panel): void
    {
        //
    }
}
