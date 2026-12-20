<?php

namespace App\Filament\Admin\Resources\PengajuanOperasionalResource\Pages;

use App\Filament\Admin\Resources\PengajuanOperasionalResource;
use App\Models\OperasionalPay;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewPengajuanOperasional extends ViewRecord
{
    protected static string $resource = PengajuanOperasionalResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('preview_voucher')
                ->label('Voucher PDF')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->outlined()
                ->visible(fn (): bool => $this->record instanceof OperasionalPay && $this->record->isApproved())
                ->url(fn () => route('finance.voucher.operasional.preview', $this->record))
                ->openUrlInNewTab(),

            Actions\EditAction::make()
                ->visible(fn (): bool => PengajuanOperasionalResource::canEdit($this->record)),
        ];
    }
}
