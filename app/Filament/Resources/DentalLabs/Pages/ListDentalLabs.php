<?php

namespace App\Filament\Resources\DentalLabs\Pages;

use App\Filament\Resources\DentalLabs\DentalLabResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListDentalLabs extends ListRecords
{
    protected static string $resource = DentalLabResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('إضافة شركة تركيبات'),
        ];
    }
}
