<?php

namespace App\Filament\Admin\Resources\PoBillingResource\Pages;

use App\Filament\Admin\Resources\PoBillingResource;
use App\Filament\Admin\Resources\PoBillPayResource;
use App\Models\PoBilling;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewPoBilling extends ViewRecord
{
    protected static string $resource = PoBillingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('bayar_tagihan')
                ->label('Bayar Tagihan')
                ->icon('heroicon-o-banknotes')
                ->color('success')
                ->visible(fn (PoBilling $record): bool => (float) $record->sisa_tagihan > 0)
                ->url(fn (PoBilling $record): string => PoBillPayResource::getUrl('create', ['po_billing_id' => $record->id])),

            Actions\EditAction::make()
                ->label('Edit Tagihan'),
        ];
    }
}
