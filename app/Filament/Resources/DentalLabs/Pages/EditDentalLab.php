<?php

namespace App\Filament\Resources\DentalLabs\Pages;

use App\Filament\Resources\DentalLabs\DentalLabResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditDentalLab extends EditRecord
{
    protected static string $resource = DentalLabResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->label('أرشفة'),
        ];
    }
}
