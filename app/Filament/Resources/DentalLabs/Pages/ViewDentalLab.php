<?php

namespace App\Filament\Resources\DentalLabs\Pages;

use App\Filament\Resources\DentalLabs\Actions\DentalLabActions;
use App\Filament\Resources\DentalLabs\DentalLabResource;
use Filament\Resources\Pages\ViewRecord;

class ViewDentalLab extends ViewRecord
{
    protected static string $resource = DentalLabResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DentalLabActions::pay(),
        ];
    }
}
