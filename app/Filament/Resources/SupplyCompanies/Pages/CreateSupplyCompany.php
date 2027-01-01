<?php

namespace App\Filament\Resources\SupplyCompanies\Pages;

use App\Filament\Resources\SupplyCompanies\SupplyCompanyResource;
use App\Services\SupplyCompanyService;
use App\Support\Money;
use Filament\Resources\Pages\CreateRecord;

class CreateSupplyCompany extends CreateRecord
{
    protected static string $resource = SupplyCompanyResource::class;

    protected function afterCreate(): void
    {
        $rawAmount = $this->data['opening_amount_egp'] ?? null;
        if (! filled($rawAmount)) {
            return;
        }

        $piasters = Money::toPiasters($rawAmount);
        if ($piasters <= 0) {
            return;
        }

        $desc = filled($this->data['opening_description'] ?? null)
            ? trim((string) $this->data['opening_description'])
            : 'رصيد افتتاحي / فاتورة أولى';

        $ref = filled($this->data['opening_reference'] ?? null)
            ? trim((string) $this->data['opening_reference'])
            : null;

        app(SupplyCompanyService::class)->recordCharge(
            company: $this->record,
            amountPiasters: $piasters,
            description: $desc,
            by: auth()->user(),
            reference: $ref,
        );
    }
}
