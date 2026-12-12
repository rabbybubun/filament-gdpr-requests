<?php

namespace Rabbybubun\FilamentGdprRequests\Filament\Resources\GdprConsentResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Rabbybubun\FilamentGdprRequests\Filament\Resources\GdprConsentResource;

class EditGdprConsent extends EditRecord
{
    protected static string $resource = GdprConsentResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\DeleteAction::make()];
    }
}
