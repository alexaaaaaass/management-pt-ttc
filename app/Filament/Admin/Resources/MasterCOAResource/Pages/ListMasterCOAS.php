<?php

namespace App\Filament\Admin\Resources\MasterCOAResource\Pages;

use App\Filament\Admin\Resources\CoaClassResource;
use App\Filament\Admin\Resources\MasterCOAResource;
use App\Filament\Admin\Resources\MetodeBayarResource;
use App\Models\MasterCOA;
use Filament\Actions;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListMasterCOAS extends ListRecords
{
    protected static string $resource = MasterCOAResource::class;

    public function getDefaultActiveTab(): string | int | null
    {
        return 'aktif';
    }

    public function getTabs(): array
    {
        return [
            'aktif' => Tab::make('Akun COA Aktif')
                ->badge(fn () => MasterCOA::where('status', 'aktif')->count())
                ->modifyQueryUsing(fn (Builder $query) => $query->whereNull('deleted_at')->where('status', 'aktif')),

            'nonaktif' => Tab::make('Akun Nonaktif')
                ->icon('heroicon-o-pause-circle')
                ->badge(fn () => MasterCOA::where('status', 'nonaktif')->count())
                ->badgeColor(fn () => MasterCOA::where('status', 'nonaktif')->exists() ? 'warning' : 'gray')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereNull('deleted_at')->where('status', 'nonaktif')),

            'terhapus' => Tab::make('Riwayat Akun Dihapus')
                ->icon('heroicon-o-trash')
                ->badge(fn () => MasterCOA::onlyTrashed()->count())
                ->badgeColor(fn () => MasterCOA::onlyTrashed()->exists() ? 'danger' : 'gray')
                ->modifyQueryUsing(fn (Builder $query) => $query->onlyTrashed()),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('coaClass')
                ->label('Master COA Class')
                ->icon('heroicon-o-tag')
                ->color('gray')
                ->url(fn (): string => CoaClassResource::getUrl('index')),

            Actions\Action::make('metodeBayar')
                ->label('Metode Pembayaran')
                ->icon('heroicon-o-credit-card')
                ->color('info')
                ->url(fn (): string => MetodeBayarResource::getUrl('index')),

            Actions\Action::make('importExcel')
                ->label('Import Excel')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('success')
                ->url(fn (): string => MasterCOAResource::getUrl('import')),

            Actions\CreateAction::make()
                ->label('+ Tambah Akun COA'),
        ];
    }
}