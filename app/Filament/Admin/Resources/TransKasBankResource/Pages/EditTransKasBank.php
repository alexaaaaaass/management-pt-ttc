<?php

namespace App\Filament\Admin\Resources\TransKasBankResource\Pages;

use App\Filament\Admin\Resources\TransKasBankResource;
use App\Services\Finance\TreasuryService;
use Carbon\Carbon;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditTransKasBank extends EditRecord
{
    protected static string $resource = TransKasBankResource::class;

    public function getHeading(): string
    {
        return $this->record?->tipe_transaksi === 'BANK_KELUAR'
            ? 'Transaksi Bank Keluar'
            : 'Transaksi Bank Masuk';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('open_source')
                ->label('Buka Transaksi Asal')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('info')
                ->visible(fn (): bool => (bool) $this->record?->isMirror())
                ->url(fn (): string => $this->record->mirror_source_type === 'TRANS_KAS'
                    ? \App\Filament\Admin\Resources\TransKasResource::getUrl('edit', ['record' => $this->record->mirror_source_id])
                    : TransKasBankResource::getUrl('edit', ['record' => $this->record->mirror_source_id])),

            Actions\DeleteAction::make()
                ->hidden(fn ($record): bool => (bool) $record?->isMirror())
                ->using(fn ($record) => app(TreasuryService::class)->deleteBank($record)),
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
        return app(TreasuryService::class)->updateBank($record, $data);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index', [
            'activeTab' => $this->record?->tipe_transaksi ?? 'BANK_MASUK',
        ]);
    }
}
