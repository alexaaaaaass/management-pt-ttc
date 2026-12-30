<?php

namespace App\Filament\Admin\Resources\OrderConfirmationResource\Pages;

use App\Filament\Admin\Resources\OrderConfirmationResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditOrderConfirmation extends EditRecord
{
    protected static string $resource = OrderConfirmationResource::class;

    protected ?float $previousGrandTotal = null;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('approve_oc')
                ->label('Approve OC (TTD)')
                ->icon('heroicon-o-check-badge')
                ->color('success')
                ->visible(fn (): bool => ! $this->record->isDigitallyApproved()
                    && app(\App\Services\Signature\DigitalSignatureService::class)->canApprove(auth()->user(), 'approve_order::confirmation'))
                ->modalHeading(fn (): string => "Approve Order Confirmation ({$this->record->doc_no})")
                ->modalDescription('Persetujuan ini otomatis memasang tanda tangan digital Anda pada kotak "Diketahui" di PDF Order Confirmation.')
                ->modalSubmitActionLabel('Setujui & Pasang TTD')
                ->modalSubmitAction(fn ($action) => $action->color('primary'))
                ->form([
                    \App\Support\Filament\DigitalApprovalUi::signaturePreviewPlaceholder(),
                    \Filament\Forms\Components\Textarea::make('approval_note')
                        ->label('Catatan Approval (Opsional)')
                        ->rows(2)
                        ->maxLength(500),
                ])
                ->action(function (array $data): void {
                    app(\App\Services\Signature\DigitalSignatureService::class)->approve(
                        $this->record,
                        auth()->user(),
                        'approve_order::confirmation',
                        $data['approval_note'] ?? null,
                        'primary'
                    );

                    \Filament\Notifications\Notification::make()
                        ->title("Order Confirmation {$this->record->doc_no} disetujui")
                        ->body('Tanda tangan digital Anda otomatis aktif pada dokumen PDF.')
                        ->success()
                        ->send();
                }),

            Actions\Action::make('preview_pdf')
                ->label('Preview PDF')
                ->icon('heroicon-o-eye')
                ->color('info')
                ->url(fn () => route('order-confirmation.preview', $this->record))
                ->openUrlInNewTab(),

            Actions\Action::make('download_pdf')
                ->label('Download PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('primary')
                ->url(fn () => route('order-confirmation.download', $this->record)),

            Actions\Action::make('deal_convert')
                ->label('Deal -> Create SO')
                ->icon('heroicon-o-check-badge')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Customer Deal & Lanjut Buat Sales Order')
                ->modalDescription('Apakah Customer telah menyetujui Order Confirmation ini? Status Order Confirmation akan ditandai DEAL dan Anda akan langsung diarahkan ke form pembuatan Sales Order untuk melengkapi data komersial dan BOM.')
                ->modalSubmitActionLabel('Ya, Lanjut ke Form Sales Order')
                ->visible(fn () => !in_array($this->record->status, ['converted_to_so', 'rejected']))
                ->action(function () {
                    $marketingService = app(\App\Services\Marketing\MarketingWorkflowService::class);
                    $progress = $marketingService->getOrderConfirmationProgress($this->record);

                    if ($progress['unconverted_count'] === 0 && $this->record->sales_order_id && $this->record->salesOrder) {
                        \Filament\Notifications\Notification::make()
                            ->title('Semua Item Sales Order Sudah Dibuat')
                            ->body("Semua item dalam Order Confirmation ini sudah terhubung ke Sales Order. Mengarahkan ke halaman edit Sales Order ({$this->record->salesOrder->no_sales_order})...")
                            ->warning()
                            ->send();

                        return redirect(\App\Filament\Admin\Resources\SalesOrderResource::getUrl('edit', ['record' => $this->record->sales_order_id]));
                    }

                    $this->record->update(['status' => 'deal']);

                    \Filament\Notifications\Notification::make()
                        ->title('Status Order Confirmation: Customer Deal')
                        ->body('Silakan periksa dan lengkapi data Sales Order (mata uang, syarat pembayaran, toleransi, dll) sebelum disimpan.')
                        ->success()
                        ->send();

                    return redirect(\App\Filament\Admin\Resources\SalesOrderResource::getUrl('create', ['oc_id' => $this->record->id]));
                }),

            Actions\DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        if (empty($data['disetujui_customer'])) {
            $data['disetujui_customer'] = $this->record->customer?->nama_customer ?: $this->record->customer?->nama_pic;
        }

        return $data;
    }

    protected function beforeSave(): void
    {
        $this->previousGrandTotal = (float) ($this->record->grand_total ?? 0);
    }

    protected function afterSave(): void
    {
        $this->record->recalculateTotals();
        $this->record->refresh();

        $newGrandTotal = (float) ($this->record->grand_total ?? 0);
        if (
            $this->previousGrandTotal !== null
            && abs($this->previousGrandTotal - $newGrandTotal) >= 0.01
            && $this->record->isDigitallyApproved()
        ) {
            app(\App\Services\Signature\DigitalSignatureService::class)->resetOnEdit(
                $this->record,
                auth()->user(),
                sprintf(
                    'Total Order Confirmation berubah dari Rp %s menjadi Rp %s sehingga approval direset.',
                    number_format($this->previousGrandTotal, 0, ',', '.'),
                    number_format($newGrandTotal, 0, ',', '.')
                )
            );

            \Filament\Notifications\Notification::make()
                ->title('Approval OC Direset Otomatis')
                ->body('Karena nilai penawaran berubah, TTD digital dilepas dan OC perlu di-approve ulang.')
                ->warning()
                ->send();
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
