<?php

namespace App\Filament\Admin\Resources\OperasionalPayResource\Pages;

use App\Filament\Admin\Resources\OperasionalPayResource;
use App\Models\OperasionalPay;
use App\Services\Finance\TreasuryService;
use Filament\Actions;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewOperasionalPay extends ViewRecord
{
    protected static string $resource = OperasionalPayResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('acc_pengajuan')
                ->label('ACC & Pilih COA')
                ->icon('heroicon-m-check')
                ->color('success')
                ->visible(fn (): bool => $this->record instanceof OperasionalPay
                    && $this->record->isPendingApproval()
                    && OperasionalPayResource::canApproveOrReject())
                ->modalHeading(fn (): string => 'ACC Pengajuan ' . $this->record->kode_transaksi)
                ->modalDescription('Tentukan akun Kas/Bank pembayar dan pos COA Beban/Aset untuk menyetujui dan memposting ke Buku Besar.')
                ->modalSubmitActionLabel('Setujui & Posting')
                ->modalWidth('3xl')
                ->form(fn (): array => OperasionalPayResource::approveFormSchema($this->record))
                ->action(function (array $data): void {
                    app(TreasuryService::class)->approveOperasional($this->record, $data);
                    $this->refreshFormData([
                        'approval_status',
                        'account_kas_id',
                        'account_beban_id',
                        'nominal',
                        'approved_by',
                        'approved_at',
                        'approval_notes',
                    ]);

                    Notification::make()
                        ->title('Pengajuan Di-ACC & Diposting')
                        ->body("{$this->record->kode_transaksi} berhasil disetujui dan masuk ke Buku Besar.")
                        ->success()
                        ->send();
                }),

            Actions\Action::make('tolak_pengajuan')
                ->label('Tolak')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->outlined()
                ->visible(fn (): bool => $this->record instanceof OperasionalPay
                    && $this->record->isPendingApproval()
                    && OperasionalPayResource::canApproveOrReject())
                ->modalHeading(fn (): string => 'Tolak Pengajuan ' . $this->record->kode_transaksi)
                ->modalSubmitActionLabel('Tolak Pengajuan')
                ->modalWidth('md')
                ->form([
                    Textarea::make('rejected_reason')
                        ->label('Alasan Penolakan')
                        ->required()
                        ->rows(3),
                ])
                ->action(function (array $data): void {
                    app(TreasuryService::class)->rejectOperasional($this->record, (string) $data['rejected_reason']);
                    $this->refreshFormData([
                        'approval_status',
                        'rejected_by',
                        'rejected_at',
                        'rejected_reason',
                    ]);

                    Notification::make()
                        ->title('Pengajuan Ditolak')
                        ->body("{$this->record->kode_transaksi} telah ditolak tanpa mutasi jurnal.")
                        ->warning()
                        ->send();
                }),

            Actions\Action::make('preview_pdf')
                ->label('Voucher PDF')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->outlined()
                ->visible(fn (): bool => $this->record instanceof OperasionalPay && $this->record->isApproved())
                ->url(fn () => route('finance.voucher.operasional.preview', $this->record))
                ->openUrlInNewTab(),

            Actions\EditAction::make()
                ->visible(fn (): bool => $this->record instanceof OperasionalPay && $this->record->isApproved()),
        ];
    }
}
