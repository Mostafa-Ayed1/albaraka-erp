<?php

namespace App\Filament\Resources\SupplyCompanies\Pages;

use App\Filament\Resources\SupplyCompanies\SupplyCompanyResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSupplyCompanies extends ListRecords
{
    protected static string $resource = SupplyCompanyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('إضافة شركة مستلزمات'),
        ];
    }
}
