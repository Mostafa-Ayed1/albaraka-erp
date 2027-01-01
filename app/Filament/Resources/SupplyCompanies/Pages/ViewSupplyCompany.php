<?php

namespace App\Filament\Resources\SupplyCompanies\Pages;

use App\Filament\Resources\SupplyCompanies\Actions\SupplyCompanyActions;
use App\Filament\Resources\SupplyCompanies\SupplyCompanyResource;
use Filament\Resources\Pages\ViewRecord;

class ViewSupplyCompany extends ViewRecord
{
    protected static string $resource = SupplyCompanyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            SupplyCompanyActions::addCharge(),
            SupplyCompanyActions::pay(),
        ];
    }
}
