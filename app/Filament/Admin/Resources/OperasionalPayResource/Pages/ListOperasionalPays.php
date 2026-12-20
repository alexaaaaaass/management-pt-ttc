<?php

namespace App\Filament\Admin\Resources\OperasionalPayResource\Pages;

use App\Filament\Admin\Pages\SalesCommissionPage;
use App\Filament\Admin\Resources\OperasionalPayResource;
use App\Models\OperasionalPay;
use App\Support\AppCache;
use Filament\Actions;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListOperasionalPays extends ListRecords
{
    protected static string $resource = OperasionalPayResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('salesCommission')
                ->label('Rekap Sales Commission')
                ->icon('heroicon-o-currency-dollar')
                ->color('warning')
                ->url(fn () => SalesCommissionPage::getUrl()),

            Actions\CreateAction::make()
                ->label('+ Operasional Keluar'),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return AppCache::badgeOperasionalPending() > 0 ? 'menunggu_acc' : 'disetujui';
    }

    public function getTabs(): array
    {
        $pendingCount = OperasionalPay::pendingApproval()->count();
        $approvedCount = OperasionalPay::approved()->count();
        $rejectedCount = OperasionalPay::rejected()->count();

        return [
            'menunggu_acc' => Tab::make('Menunggu ACC')
                ->badge($pendingCount > 0 ? $pendingCount : null)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->pendingApproval()),

            'disetujui' => Tab::make('Disetujui / Tercatat')
                ->badge($approvedCount > 0 ? $approvedCount : null)
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query) => $query->approved()),

            'ditolak' => Tab::make('Ditolak')
                ->badge($rejectedCount > 0 ? $rejectedCount : null)
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->rejected()),

            'semua' => Tab::make('Semua'),
        ];
    }
}
