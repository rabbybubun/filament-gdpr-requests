<?php

namespace Rabbybubun\FilamentGdprRequests\Filament\Resources\GdprRequestResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Rabbybubun\FilamentGdprRequests\Filament\Resources\GdprRequestResource;

class EditGdprRequest extends EditRecord
{
    protected static string $resource = GdprRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            GdprRequestResource::exportAction(),
            GdprRequestResource::erasureAction(),
            GdprRequestResource::anonymizeAction(),
            Actions\DeleteAction::make(),
        ];
    }
}
