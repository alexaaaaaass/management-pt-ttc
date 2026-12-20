<?php

namespace App\Filament\Admin\Resources\PengajuanOperasionalResource\Pages;

use App\Filament\Admin\Resources\PengajuanOperasionalResource;
use App\Services\Finance\TreasuryService;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditPengajuanOperasional extends EditRecord
{
    protected static string $resource = PengajuanOperasionalResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\ViewAction::make(),
            Actions\DeleteAction::make()
                ->label('Batalkan Pengajuan')
                ->using(fn ($record) => app(TreasuryService::class)->deleteOperasional($record)),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        // Pastikan pemohon divisi tidak bisa mengubah status approval atau menyisipkan COA
        unset($data['approval_status'], $data['account_kas_id'], $data['account_beban_id'], $data['approved_by'], $data['approved_at']);

        return app(TreasuryService::class)->updateOperasional($record, $data);
    }

    protected function afterSave(): void
    {
        if ($this->record) {
            app(TreasuryService::class)->recalculateOperasionalTotalFromItems($this->record, false);
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
