<?php

namespace App\Filament\Admin\Resources\UserResource\Pages;

use App\Filament\Admin\Resources\UserResource;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function afterCreate(): void
    {
        $record = $this->getRecord();
        $uploaded = $this->data['signature_upload'] ?? null;
        if (is_array($uploaded)) {
            $uploaded = reset($uploaded) ?: null;
        }

        if (is_string($uploaded) && trim($uploaded) !== '') {
            app(\App\Services\Signature\DigitalSignatureService::class)
                ->saveFromUploadedFile($record, $uploaded, 'local', $record->signature_title);
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
