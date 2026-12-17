<?php

namespace App\Filament\Admin\Resources\InvoiceResource\Pages;

use App\Filament\Admin\Resources\InvoiceResource;
use App\Services\Finance\InvoiceService;
use Filament\Actions;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewInvoice extends ViewRecord
{
    protected static string $resource = InvoiceResource::class;

    protected static string $view = 'view-invoice';

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('approve_invoice')
                ->label('Approve Invoice')
                ->icon('heroicon-o-check-badge')
                ->color('success')
                ->visible(fn (): bool => ! $this->record->is_approved
                    && app(InvoiceService::class)->canApproveInvoice(auth()->user()))
                ->modalHeading('Approve Invoice')
                ->modalDescription(fn (): string => "Setujui penerbitan invoice {$this->record->kode_invoice} senilai Rp " . number_format((float) ($this->record->grand_total ?? 0), 0, ',', '.') . '?')
                ->modalSubmitActionLabel('Ya, Setujui')
                ->form([
                    Textarea::make('approval_note')
                        ->label('Catatan Approval (Opsional)')
                        ->placeholder('Contoh: Sudah dicek sesuai Surat Jalan & PO customer')
                        ->rows(2)
                        ->maxLength(500),
                ])
                ->action(function (array $data): void {
                    app(InvoiceService::class)->approveInvoice(
                        $this->record,
                        auth()->user(),
                        $data['approval_note'] ?? null
                    );

                    $this->record->refresh();

                    Notification::make()
                        ->title("Invoice {$this->record->kode_invoice} disetujui")
                        ->body('Status approval dan riwayat audit log telah diperbarui.')
                        ->success()
                        ->send();
                }),

            Actions\Action::make('revoke_approval')
                ->label('Batalkan Approval')
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('gray')
                ->outlined()
                ->visible(fn (): bool => $this->record->is_approved
                    && app(InvoiceService::class)->canApproveInvoice(auth()->user()))
                ->requiresConfirmation()
                ->modalHeading('Batalkan Approval Invoice')
                ->modalDescription('Status approval akan dikembalikan ke Menunggu Approval dan tercatat di log audit.')
                ->form([
                    Textarea::make('reason')
                        ->label('Alasan Pembatalan (Opsional)')
                        ->rows(2)
                        ->maxLength(500),
                ])
                ->action(function (array $data): void {
                    app(InvoiceService::class)->revokeApproval(
                        $this->record,
                        auth()->user(),
                        $data['reason'] ?? null
                    );

                    $this->record->refresh();

                    Notification::make()
                        ->title("Approval {$this->record->kode_invoice} dibatalkan")
                        ->warning()
                        ->send();
                }),

            Actions\Action::make('preview_pdf')
                ->label('Preview PDF')
                ->icon('heroicon-o-document')
                ->color('warning')
                ->url(fn () => route('invoice.preview', $this->record))
                ->openUrlInNewTab(),

            Actions\Action::make('download_pdf')
                ->label('Download PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->url(fn () => route('invoice.download', $this->record)),

            Actions\EditAction::make(),
        ];
    }
}
