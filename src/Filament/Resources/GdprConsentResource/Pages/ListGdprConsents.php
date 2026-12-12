<?php

namespace Rabbybubun\FilamentGdprRequests\Filament\Resources\GdprConsentResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Rabbybubun\FilamentGdprRequests\Filament\Resources\GdprConsentResource;

class ListGdprConsents extends ListRecords
{
    protected static string $resource = GdprConsentResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()];
    }
}
