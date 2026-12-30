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

        $sigService = app(\App\Services\Signature\DigitalSignatureService::class);
        $uploaded = $this->data['signature_upload'] ?? null;
        if (is_array($uploaded)) {
            $uploaded = reset($uploaded) ?: null;
        }

        if (is_string($uploaded) && trim($uploaded) !== '') {
            $sigService->saveFromUploadedFile($record, $uploaded, 'local', $record->signature_title);
        } elseif (! empty($this->data['remove_signature'])) {
            $sigService->deleteUserSignature($record);
        }
    }
}
