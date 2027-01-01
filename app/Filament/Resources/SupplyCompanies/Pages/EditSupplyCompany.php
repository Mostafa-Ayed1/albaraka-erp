<?php

namespace App\Filament\Resources\SupplyCompanies\Pages;

use App\Filament\Resources\SupplyCompanies\SupplyCompanyResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditSupplyCompany extends EditRecord
{
    protected static string $resource = SupplyCompanyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->label('حذف'),
        ];
    }
}
