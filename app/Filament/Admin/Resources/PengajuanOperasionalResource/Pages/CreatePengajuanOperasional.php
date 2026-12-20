<?php

namespace App\Filament\Admin\Resources\PengajuanOperasionalResource\Pages;

use App\Filament\Admin\Resources\PengajuanOperasionalResource;
use App\Services\Finance\TreasuryService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreatePengajuanOperasional extends CreateRecord
{
    protected static string $resource = PengajuanOperasionalResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(TreasuryService::class)->submitOperasionalRequest($data, sendNotification: false);
    }

    protected function afterCreate(): void
    {
        if ($this->record) {
            $treasury = app(TreasuryService::class);
            $treasury->recalculateOperasionalTotalFromItems($this->record, false);
            $treasury->notifyFinanceOperasionalRequest($this->record);
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
