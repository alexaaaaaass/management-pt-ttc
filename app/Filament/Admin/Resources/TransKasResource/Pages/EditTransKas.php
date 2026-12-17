<?php

namespace App\Filament\Admin\Resources\TransKasResource\Pages;

use App\Filament\Admin\Resources\TransKasResource;
use App\Services\Finance\TreasuryService;
use Carbon\Carbon;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditTransKas extends EditRecord
{
    protected static string $resource = TransKasResource::class;

    public function getHeading(): string
    {
        return $this->record?->tipe_transaksi === 'KAS_KELUAR'
            ? 'Transaksi Kas Keluar'
            : 'Transaksi Kas Masuk';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('open_source')
                ->label('Buka Transaksi Asal')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('info')
                ->visible(fn (): bool => (bool) $this->record?->isMirror())
                ->url(fn (): string => $this->record->mirror_source_type === 'TRANS_BANK'
                    ? \App\Filament\Admin\Resources\TransKasBankResource::getUrl('edit', ['record' => $this->record->mirror_source_id])
                    : TransKasResource::getUrl('edit', ['record' => $this->record->mirror_source_id])),

            Actions\DeleteAction::make()
                ->hidden(fn ($record): bool => (bool) $record?->isMirror())
                ->using(fn ($record) => app(TreasuryService::class)->deleteKas($record)),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (! empty($data['tanggal_transaksi'])) {
            $data['periode'] = Carbon::parse($data['tanggal_transaksi'])->format('F Y');
        }

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(TreasuryService::class)->updateKas($record, $data);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index', [
            'activeTab' => $this->record?->tipe_transaksi ?? 'KAS_MASUK',
        ]);
    }
}
