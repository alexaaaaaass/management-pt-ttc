<?php

namespace App\Filament\Admin\Resources\UserResource\Pages;

use App\Filament\Admin\Resources\UserResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['sync_karyawan_nama'] = true;

        return $data;
    }

    protected function afterSave(): void
    {
        $record = $this->getRecord();
        $syncKaryawan = (bool) ($this->data['sync_karyawan_nama'] ?? true);

        if ($syncKaryawan && $record->wasChanged('name')) {
            $karyawan = $record->karyawan;
            if ($karyawan && filled($record->name) && $karyawan->nama !== $record->name) {
                $karyawan->updateQuietly(['nama' => $record->name]);
            }
        }
    }
}
