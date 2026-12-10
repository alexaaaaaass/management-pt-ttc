<?php

namespace App\Filament\Admin\Resources\MasterCOAResource\Pages;

use App\Filament\Admin\Resources\MasterCOAResource;
use App\Models\MasterCOA;
use App\Services\Finance\TreasuryService;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditMasterCOA extends EditRecord
{
    protected static string $resource = MasterCOAResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\RestoreAction::make()
                ->label('Pulihkan Akun'),
            Actions\DeleteAction::make()
                ->hidden(fn ($record) => $record->trashed() || ! app(TreasuryService::class)->canDeleteCoa($record))
                ->before(fn (MasterCOA $record, Actions\DeleteAction $action) => MasterCOAResource::guardSingleCoaDeletion($record, $action)),
            Actions\ForceDeleteAction::make()
                ->label('Hapus Permanen')
                ->hidden(fn ($record) => ! $record->trashed() || ! app(TreasuryService::class)->canDeleteCoa($record))
                ->before(fn (MasterCOA $record, Actions\ForceDeleteAction $action) => MasterCOAResource::guardSingleCoaDeletion($record, $action, true)),
        ];
    }
}
