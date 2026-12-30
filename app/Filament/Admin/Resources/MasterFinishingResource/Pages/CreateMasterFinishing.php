<?php

namespace App\Filament\Admin\Resources\MasterFinishingResource\Pages;

use App\Filament\Admin\Concerns\ProductionPartialFormHelper;
use App\Filament\Admin\Resources\MasterFinishingResource;
use App\Services\Production\DailyProductionReportService;
use Filament\Resources\Pages\CreateRecord;

class CreateMasterFinishing extends CreateRecord
{
    protected static string $resource = MasterFinishingResource::class;

    protected function afterFill(): void
    {
        $spkId = (int) request()->query('spk_id', 0);
        if ($spkId > 0) {
            $defaults = ProductionPartialFormHelper::buildQuickContinueDefaults(
                $spkId,
                DailyProductionReportService::STATION_FINISHING
            );
            $this->form->fill(array_merge($this->data ?? [], $defaults));
        }
    }

    protected function afterCreate(): void
    {
        $this->record->syncWasteSummary();
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
