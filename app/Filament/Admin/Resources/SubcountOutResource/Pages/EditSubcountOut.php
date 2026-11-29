<?php

namespace App\Filament\Admin\Resources\SubcountOutResource\Pages;

use App\Filament\Admin\Resources\SubcountOutResource;
use App\Services\Subcontract\SubcontractService;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditSubcountOut extends EditRecord
{
    protected static string $resource = SubcountOutResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['items'] = $this->record->items->map(function ($item) {
            $arr = $item->toArray();
            $arr['harga_jasa'] = \App\Support\MoneyHelper::format((float) ($item->harga_jasa ?? 0), 2) ?? '0';

            return $arr;
        })->all();

        return $data;
    }

    protected function handleRecordUpdate(\Illuminate\Database\Eloquent\Model $record, array $data): \Illuminate\Database\Eloquent\Model
    {
        $items = $data['items'] ?? [];
        unset($data['items']);

        $record->update($data);

        $record->items()->delete();
        foreach ($items as $item) {
            $item['harga_jasa'] = round((float) (\App\Support\MoneyHelper::clean($item['harga_jasa'] ?? 0) ?? 0), 2);
            $record->items()->create($item);
        }

        return $record;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->hidden(fn ($record) => !app(SubcontractService::class)->canDeleteSubcountOut($record))
                ->using(fn ($record) => app(SubcontractService::class)->deleteSubcountOut($record)),
        ];
    }
}
