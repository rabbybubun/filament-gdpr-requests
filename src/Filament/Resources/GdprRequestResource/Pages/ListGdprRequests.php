<?php

namespace Rabbybubun\FilamentGdprRequests\Filament\Resources\GdprRequestResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Rabbybubun\FilamentGdprRequests\Filament\Resources\GdprRequestResource;

class ListGdprRequests extends ListRecords
{
    protected static string $resource = GdprRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
