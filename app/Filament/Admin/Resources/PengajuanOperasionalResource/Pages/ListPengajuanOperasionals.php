<?php

namespace App\Filament\Admin\Resources\PengajuanOperasionalResource\Pages;

use App\Filament\Admin\Resources\PengajuanOperasionalResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListPengajuanOperasionals extends ListRecords
{
    protected static string $resource = PengajuanOperasionalResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('+ Ajukan Operasional'),
        ];
    }
}
