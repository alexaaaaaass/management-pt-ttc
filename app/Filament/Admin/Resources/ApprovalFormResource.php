<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\ApprovalFormResource\Pages;
use App\Models\ApprovalForm;
use App\Models\Customer;
use App\Models\FinishGoodItem;
use App\Services\Marketing\MarketingWorkflowService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ApprovalFormResource extends Resource
{
    protected static ?string $model = ApprovalForm::class;
    protected static ?string $navigationGroup = 'Marketing';
    protected static ?int $navigationSort = 2;
    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-check';
    protected static ?string $navigationLabel = 'Approval Form';
    protected static ?string $modelLabel = 'Approval Form';
    protected static ?string $pluralModelLabel = 'Approval Forms';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Tabs::make('Approval Form Tabs')
                ->tabs([
                    // Tab 1: Informasi Dokumen & Customer
                    Forms\Components\Tabs\Tab::make('Informasi Dokumen')
                        ->icon('heroicon-o-document-text')
                        ->schema([
                            Forms\Components\Grid::make(3)->schema([
                                Forms\Components\Select::make('customer_id')
                                    ->label('Customer')
                                    ->relationship('customer', 'nama_customer')
                                    ->searchable()
                                    ->preload()
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                        if (!$state) return;
                                        $cust = Customer::find($state);
                                        if ($cust) {
                                            if (!$get('form_no')) {
                                                $set('form_no', ApprovalForm::generateFormNo($cust));
                                            }
                                            if (!$get('order_id')) {
                                                $set('order_id', ApprovalForm::generateOrderId($cust));
                                            }
                                        }
                                    }),

                                Forms\Components\TextInput::make('form_no')
                                    ->label('Form No')
                                    ->placeholder('AF-26-IV-C005-003')
                                    ->required()
                                    ->unique(ignoreRecord: true),

                                Forms\Components\TextInput::make('order_id')
                                    ->label('Order ID')
                                    ->placeholder('OR-26-IV-C005-003')
                                    ->required(),
                            ]),

                            Forms\Components\Grid::make(3)->schema([
                                Forms\Components\DatePicker::make('tanggal')
                                    ->label('Tanggal')
                                    ->default(now())
                                    ->required(),

                                Forms\Components\TextInput::make('lead_time')
                                    ->label('Lead Time')
                                    ->placeholder('Contoh: 21 Hari Kerja'),

                                Forms\Components\Select::make('status')
                                    ->label('Status Dokumen')
                                    ->options([
                                        'draft'              => 'Draft (Penyusunan)',
                                        'reviewed_marketing' => 'Reviewed Marketing',
                                        'approved_produksi'  => 'Approved Produksi',
                                        'converted_to_oc'    => 'Converted to Order Confirmation',
                                        'cancelled'          => 'Batal',
                                    ])
                                    ->default('draft')
                                    ->disabled(fn (string $operation): bool => $operation === 'create')
                                    ->dehydrated(true)
                                    ->helperText(fn (string $operation): ?string => $operation === 'create'
                                        ? 'Dokumen baru otomatis berstatus Draft.'
                                        : null)
                                    ->required(),
                            ]),
                        ]),

                    // Tab 2: Spesifikasi Item & Checklist Teknis
                    Forms\Components\Tabs\Tab::make('Spesifikasi Produk & Teknis')
                        ->icon('heroicon-o-swatch')
                        ->schema([
                            Forms\Components\Repeater::make('items')
                                ->relationship('items')
                                ->label('Daftar Spesifikasi Produk & Teknis')
                                ->addActionLabel('+ Tambah Spesifikasi Item')
                                ->schema([
                                    Forms\Components\Grid::make(3)->schema([
                                        Forms\Components\Select::make('finish_good_item_id')
                                            ->label('Pilih dari Finish Good (opsional)')
                                            ->relationship('finishGoodItem', 'nama_barang')
                                            ->searchable()
                                            ->preload()
                                            ->live()
                                            ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                                if (!$state) return;
                                                $fg = FinishGoodItem::find($state);
                                                if ($fg) {
                                                    $currentItemName = trim((string) ($get('item_name') ?? ''));
                                                    if ($currentItemName === '' && strtoupper(trim((string) $fg->nama_barang)) !== 'KERTAS IVORY') {
                                                        $set('item_name', $fg->nama_barang);
                                                    }
                                                    $set('jenis', $fg->jenis);
                                                    $set('komponen', $fg->komponen);
                                                    $set('isi', $fg->isi);
                                                    $set('kertas', $fg->spesifikasi_kertas);
                                                    $set('warna', $fg->warna);
                                                    $set('finishing', $fg->finishing);
                                                }
                                            }),

                                        Forms\Components\TextInput::make('item_name')
                                            ->label('Nama Item')
                                            ->placeholder('Contoh: PDW88 Sliding Luar')
                                            ->required()
                                            ->columnSpan(['lg' => 2]),
                                    ]),

                                    Forms\Components\Placeholder::make('plate_archive_hint')
                                        ->hiddenLabel()
                                        ->visible(function (callable $get): bool {
                                            $fgId = $get('finish_good_item_id');
                                            if (! $fgId) {
                                                return false;
                                            }

                                            return \App\Models\PracetakPlateArchive::where('finish_good_item_id', $fgId)
                                                ->whereIn('status_kondisi', ['tersimpan', 'dipakai_printing'])
                                                ->exists();
                                        })
                                        ->content(function (callable $get) {
                                            $archive = \App\Models\PracetakPlateArchive::where('finish_good_item_id', $get('finish_good_item_id'))
                                                ->whereIn('status_kondisi', ['tersimpan', 'dipakai_printing'])
                                                ->latest('id')
                                                ->first();

                                            if (! $archive) {
                                                return '';
                                            }

                                            return new \Illuminate\Support\HtmlString(
                                                '<div style="padding: 8px 12px; border-radius: 8px; border: 1px solid rgba(16,185,129,0.35); background: rgba(16,185,129,0.08); font-size: 12px; color: #10b981; font-weight: 600;">'
                                                . 'Arsip Plate Repeat Order Tersedia: <strong>' . e($archive->kode_arsip) . '</strong>'
                                                . ' · Lokasi: <strong>' . e($archive->lokasi_rak ?: '-') . '</strong>'
                                                . ' (' . (int) $archive->jumlah_warna . ' Warna, dipakai ' . (int) $archive->jumlah_dipakai . '×). Biaya plate di Order Confirmation otomatis disarankan Rp 0.'
                                                . '</div>'
                                            );
                                        })
                                        ->columnSpanFull(),

                                    Forms\Components\Grid::make(4)->schema([
                                        Forms\Components\TextInput::make('jenis')
                                            ->label('Jenis')
                                            ->placeholder('Contoh: SKT / SKM'),

                                        Forms\Components\TextInput::make('komponen')
                                            ->label('Komponen')
                                            ->placeholder('Contoh: Etiket / Inner / Sliding'),

                                        Forms\Components\TextInput::make('isi')
                                            ->label('Isi (Batang)')
                                            ->placeholder('Contoh: 20'),

                                        Forms\Components\TextInput::make('kertas')
                                            ->label('Kertas')
                                            ->placeholder('Contoh: Metalize / Ivory'),
                                    ]),

                                    Forms\Components\Grid::make(4)->schema([
                                        Forms\Components\TextInput::make('warna')
                                            ->label('Warna')
                                            ->placeholder('Contoh: 5'),

                                        Forms\Components\TextInput::make('finishing')
                                            ->label('Finishing')
                                            ->placeholder('Spot UV, Emboss, Lem, Cutting')
                                            ->columnSpan(['lg' => 2]),

                                        Forms\Components\TextInput::make('qty')
                                            ->label('Qty (Pcs)')
                                            ->quantityMask(0)
                                            ->default(0)
                                            ->required(),
                                    ]),

                                    Forms\Components\Section::make('Checklist Kesiapan Teknis')
                                        ->description('Centang checklist internal berikut sebelum ACC produksi')
                                        ->schema([
                                            Forms\Components\Grid::make(4)->schema([
                                                Forms\Components\Checkbox::make('cek_desain')
                                                    ->label('1. Desain Siap'),
                                                Forms\Components\Checkbox::make('cek_plate')
                                                    ->label('2. Plate Siap'),
                                                Forms\Components\Checkbox::make('cek_produksi')
                                                    ->label('3. Produksi Siap'),
                                                Forms\Components\Checkbox::make('cek_qc')
                                                    ->label('4. QC Pass'),
                                            ]),
                                        ])
                                        ->compact(),
                                ])
                                ->columnSpanFull()
                                ->defaultItems(1),
                        ]),

                    // Tab 3: Catatan & Persetujuan
                    Forms\Components\Tabs\Tab::make('Catatan & Persetujuan')
                        ->icon('heroicon-o-pencil-square')
                        ->schema([
                            Forms\Components\Textarea::make('catatan_produksi')
                                ->label('Catatan Produksi')
                                ->rows(4)
                                ->default("Perhatikan warna cetak\nFinishing harus Presisi\nQC Sebelum pengemasan")
                                ->columnSpanFull(),

                            Forms\Components\FileUpload::make('file_design')
                                ->label('Upload Foto / Mockup Desain Etiket (Opsional)')
                                ->helperText('Unggah foto/desain prove cetak dari customer jika ada. Gambar ini akan otomatis muncul pada lembar cetak Approval Form.')
                                ->image()
                                ->directory('approval-forms/designs')
                                ->disk('public')
                                ->maxSize(10240)
                                ->imagePreviewHeight('250')
                                ->downloadable()
                                ->openable()
                                ->columnSpanFull(),

                            Forms\Components\Grid::make(2)->schema([
                                Forms\Components\TextInput::make('disetujui_marketing')
                                    ->label('Disetujui Marketing (Nama Terang)')
                                    ->placeholder('Nama Penanggung Jawab Marketing'),

                                Forms\Components\TextInput::make('disetujui_produksi')
                                    ->label('Disetujui Produksi (Nama Terang)')
                                    ->placeholder('Nama Penanggung Jawab Produksi'),
                            ]),
                        ]),
                ])
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('form_no')
                    ->label('Form No')
                    ->searchable()
                    ->copyable()
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('order_id')
                    ->label('Order ID')
                    ->searchable(),

                Tables\Columns\TextColumn::make('customer.nama_customer')
                    ->label('Customer')
                    ->searchable(),

                Tables\Columns\TextColumn::make('tanggal')
                    ->label('Tanggal')
                    ->date('d/m/Y')
                    ->sortable(),

                Tables\Columns\TextColumn::make('items_count')
                    ->counts('items')
                    ->label('Jml Item')
                    ->badge()
                    ->color('gray'),

                Tables\Columns\TextColumn::make('bom_status')
                    ->label('Kesiapan BOM')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'complete' => 'success',
                        'partial'  => 'info',
                        'pending'  => 'warning',
                        default    => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'complete' => 'BOM LENGKAP',
                        'partial'  => 'BOM SEBAGIAN',
                        'pending'  => 'BOM BELUM DIATUR',
                        default    => 'BELUM ADA ITEM',
                    }),

                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'draft'              => 'gray',
                        'reviewed_marketing' => 'info',
                        'approved_produksi'  => 'warning',
                        'converted_to_oc'    => 'success',
                        'cancelled'          => 'danger',
                        default              => 'secondary',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'draft'              => 'DRAFT',
                        'reviewed_marketing' => 'REVIEWED MARKETING',
                        'approved_produksi'  => 'APPROVED PRODUKSI',
                        'converted_to_oc'    => 'TERBIT ORDER CONFIRMATION',
                        'cancelled'          => 'BATAL',
                        default              => strtoupper($state),
                    }),

                Tables\Columns\TextColumn::make('ttd_status')
                    ->label('TTD Approval')
                    ->badge()
                    ->getStateUsing(function (ApprovalForm $record): string {
                        $m = $record->isDigitallyApproved('marketing');
                        $p = $record->isDigitallyApproved('produksi');
                        if ($m && $p) {
                            return 'Mkt & Prod ACC';
                        }
                        if ($m) {
                            return 'Marketing ACC';
                        }
                        if ($p) {
                            return 'Produksi ACC';
                        }

                        return 'Menunggu ACC';
                    })
                    ->color(function (ApprovalForm $record): string {
                        $m = $record->isDigitallyApproved('marketing');
                        $p = $record->isDigitallyApproved('produksi');

                        return ($m && $p) ? 'success' : (($m || $p) ? 'info' : 'gray');
                    }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('customer_id')
                    ->label('Customer')
                    ->relationship('customer', 'nama_customer'),

                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'draft'              => 'Draft',
                        'reviewed_marketing' => 'Reviewed Marketing',
                        'approved_produksi'  => 'Approved Produksi',
                        'converted_to_oc'    => 'Converted to OC',
                        'cancelled'          => 'Batal',
                    ]),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('preview_pdf')
                        ->label('Preview PDF')
                        ->icon('heroicon-o-eye')
                        ->color('info')
                        ->url(fn (ApprovalForm $record) => route('approval-form.preview', $record))
                        ->openUrlInNewTab(),

                    Tables\Actions\Action::make('download_pdf')
                        ->label('Download PDF')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->color('primary')
                        ->url(fn (ApprovalForm $record) => route('approval-form.download', $record)),

                    Tables\Actions\Action::make('approve_marketing')
                        ->label('Approve Marketing (TTD)')
                        ->icon('heroicon-o-check-badge')
                        ->color('success')
                        ->visible(fn (ApprovalForm $record): bool => ! $record->isDigitallyApproved('marketing')
                            && app(\App\Services\Signature\DigitalSignatureService::class)->canApprove(auth()->user(), 'approve_approval::form'))
                        ->modalHeading(fn (ApprovalForm $record): string => "Approve Marketing ({$record->form_no})")
                        ->modalDescription('Tanda tangan digital Anda akan otomatis terpasang pada kotak "Disetujui Marketing" di PDF Approval Form.')
                        ->modalSubmitActionLabel('Setujui & Pasang TTD')
                        ->modalSubmitAction(fn ($action) => $action->color('primary'))
                        ->form([
                            \App\Support\Filament\DigitalApprovalUi::signaturePreviewPlaceholder(),
                            Forms\Components\Textarea::make('approval_note')
                                ->label('Catatan (Opsional)')
                                ->rows(2)
                                ->maxLength(500),
                        ])
                        ->action(function (ApprovalForm $record, array $data): void {
                            $user = auth()->user();
                            app(\App\Services\Signature\DigitalSignatureService::class)->approve(
                                $record,
                                $user,
                                'approve_approval::form',
                                $data['approval_note'] ?? null,
                                'marketing'
                            );

                            $update = ['disetujui_marketing' => $user->name];
                            if ($record->status === 'draft') {
                                $update['status'] = 'reviewed_marketing';
                            }
                            $record->update($update);

                            Notification::make()
                                ->title("Approval Marketing ({$record->form_no}) berhasil")
                                ->body('TTD digital otomatis terpasang di PDF Approval Form.')
                                ->success()
                                ->send();
                        }),

                    Tables\Actions\Action::make('approve_produksi')
                        ->label('Approve Produksi (TTD)')
                        ->icon('heroicon-o-check-badge')
                        ->color('success')
                        ->visible(fn (ApprovalForm $record): bool => ! $record->isDigitallyApproved('produksi')
                            && app(\App\Services\Signature\DigitalSignatureService::class)->canApprove(auth()->user(), 'approve_approval::form'))
                        ->modalHeading(fn (ApprovalForm $record): string => "Approve Produksi ({$record->form_no})")
                        ->modalDescription('Tanda tangan digital Anda akan otomatis terpasang pada kotak "Disetujui Produksi" di PDF Approval Form.')
                        ->modalSubmitActionLabel('Setujui & Pasang TTD')
                        ->modalSubmitAction(fn ($action) => $action->color('primary'))
                        ->form([
                            \App\Support\Filament\DigitalApprovalUi::signaturePreviewPlaceholder(),
                            Forms\Components\Textarea::make('approval_note')
                                ->label('Catatan (Opsional)')
                                ->rows(2)
                                ->maxLength(500),
                        ])
                        ->action(function (ApprovalForm $record, array $data): void {
                            $user = auth()->user();
                            app(\App\Services\Signature\DigitalSignatureService::class)->approve(
                                $record,
                                $user,
                                'approve_approval::form',
                                $data['approval_note'] ?? null,
                                'produksi'
                            );

                            $update = ['disetujui_produksi' => $user->name];
                            if (in_array($record->status, ['draft', 'reviewed_marketing'], true)) {
                                $update['status'] = 'approved_produksi';
                            }
                            $record->update($update);

                            Notification::make()
                                ->title("Approval Produksi ({$record->form_no}) berhasil")
                                ->body('TTD digital otomatis terpasang di PDF Approval Form.')
                                ->success()
                                ->send();
                        }),

                    Tables\Actions\Action::make('revoke_af_approval')
                        ->label('Batalkan Approval TTD')
                        ->icon('heroicon-o-arrow-uturn-left')
                        ->color('warning')
                        ->visible(fn (ApprovalForm $record): bool => ($record->isDigitallyApproved('marketing') || $record->isDigitallyApproved('produksi'))
                            && app(\App\Services\Signature\DigitalSignatureService::class)->canApprove(auth()->user(), 'approve_approval::form'))
                        ->form(fn (ApprovalForm $record): array => [
                            Forms\Components\Select::make('slot')
                                ->label('Slot yang Dibatalkan')
                                ->options(array_filter([
                                    'marketing' => $record->isDigitallyApproved('marketing') ? 'Disetujui Marketing' : null,
                                    'produksi'  => $record->isDigitallyApproved('produksi') ? 'Disetujui Produksi' : null,
                                ]))
                                ->required(),
                            Forms\Components\Textarea::make('revoke_reason')
                                ->label('Alasan Pembatalan')
                                ->required()
                                ->rows(2),
                        ])
                        ->action(function (ApprovalForm $record, array $data): void {
                            app(\App\Services\Signature\DigitalSignatureService::class)->revoke(
                                $record,
                                auth()->user(),
                                'approve_approval::form',
                                $data['revoke_reason'] ?? null,
                                (string) ($data['slot'] ?? 'marketing')
                            );

                            Notification::make()
                                ->title("Approval {$record->form_no} dibatalkan")
                                ->warning()
                                ->send();
                        }),

                    // Action set BOM Finish Good oleh operator / PPIC
                    Tables\Actions\Action::make('set_bom')
                        ->label('Set BOM Finish Good')
                        ->icon('heroicon-o-queue-list')
                        ->color('primary')
                        ->visible(fn (ApprovalForm $record): bool => $record->bom_status !== 'complete')
                        ->tooltip('Rancang atau buka Bill of Materials di Finish Good berdasarkan Approval Form ini')
                        ->modalHeading(fn (ApprovalForm $record) => "Pilih Item untuk Mengatur BOM ({$record->form_no})")
                        ->modalDescription('Pilih item spesifikasi yang ingin disiapkan atau diatur resep bahan baku (BOM)-nya. Toggle di bawah hanya membuat Master Produk; resep BOM tetap perlu diisi pada masing-masing produk.')
                        ->modalSubmitActionLabel('Buka Form BOM Finish Good')
                        ->form(function (ApprovalForm $record) {
                            $items = $record->items;
                            if ($items->isEmpty()) {
                                return [
                                    Forms\Components\Placeholder::make('no_items')
                                        ->content('Belum ada item spesifikasi pada Approval Form ini.'),
                                ];
                            }

                            $firstMissingBom = $items->first(function ($item): bool {
                                return ! ($item->finish_good_item_id && $item->finishGoodItem && $item->finishGoodItem->hasCompleteBom());
                            });

                            return [
                                Forms\Components\Select::make('approval_form_item_id')
                                    ->label('Pilih Item Spesifikasi')
                                    ->options(function () use ($items) {
                                        return $items->mapWithKeys(function ($item) {
                                            $hasFg = $item->finish_good_item_id && $item->finishGoodItem;
                                            $bomStatus = $hasFg ? $item->finishGoodItem->bom_status : 'no_fg';
                                            $status = match ($bomStatus) {
                                                'complete'   => '[BOM Lengkap]',
                                                'incomplete' => '[Qty BOM Belum Lengkap]',
                                                'empty'      => '[Belum ada BOM]',
                                                default      => '[Master FG Belum Dibuat]',
                                            };
                                            return [$item->id => "{$item->item_name} - {$status}"];
                                        });
                                    })
                                    ->default($firstMissingBom?->id ?? $items->first()?->id)
                                    ->required(),

                                Forms\Components\Toggle::make('create_all_fg')
                                    ->label('Siapkan Master Finish Good untuk seluruh item sekaligus')
                                    ->default(true)
                                    ->visible(fn () => ! $record->hasAllFinishGoods())
                                    ->helperText('Otomatis mendaftarkan Master Finish Good saja untuk item lain yang belum dibuat (resep BOM tetap diisi per item).'),
                            ];
                        })
                        ->action(function (ApprovalForm $record, array $data) {
                            $service = app(MarketingWorkflowService::class);
                            $selectedItemId = $data['approval_form_item_id'] ?? null;
                            $createAll = $data['create_all_fg'] ?? false;

                            if (! $selectedItemId) {
                                Notification::make()
                                    ->title('Tidak Ada Item Dipilih')
                                    ->body('Silakan pilih salah satu item spesifikasi terlebih dahulu.')
                                    ->warning()
                                    ->send();
                                return;
                            }

                            if ($createAll) {
                                foreach ($record->items as $item) {
                                    $service->createOrLinkFinishGoodFromApprovalFormItem($item);
                                }
                            }

                            $selectedItem = $record->items()->find($selectedItemId);
                            if (! $selectedItem) {
                                return;
                            }

                            $fg = $service->createOrLinkFinishGoodFromApprovalFormItem($selectedItem);

                            Notification::make()
                                ->title('Master Finish Good Siap!')
                                ->body("Produk '{$fg->nama_barang}' siap diatur. Silakan lengkapi resep BOM pada Tahap 4.")
                                ->success()
                                ->send();

                            return redirect(FinishGoodItemResource::getUrl('edit', ['record' => $fg]));
                        }),

                    Tables\Actions\Action::make('preorder_pracetak')
                        ->label('Pre-Order Pra Cetak (Trial/Prove)')
                        ->icon('heroicon-o-paint-brush')
                        ->color('info')
                        ->action(function (ApprovalForm $record) {
                            $existing = \App\Models\PracetakProcess::where('approval_form_id', $record->id)->latest('id')->first();
                            if ($existing) {
                                return redirect(PracetakProcessResource::getUrl('edit', ['record' => $existing]));
                            }

                            return redirect(PracetakProcessResource::getUrl('create', ['approval_form_id' => $record->id]));
                        }),

                    Tables\Actions\Action::make('generate_oc')
                        ->label('Generate Order Confirmation')
                        ->icon('heroicon-o-arrow-right-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->visible(fn (ApprovalForm $record): bool => ! $record->hasOrderConfirmation())
                        ->modalHeading('Generate Order Confirmation')
                        ->modalDescription('Apakah Anda yakin ingin membuat Order Confirmation dari Approval Form ini? Seluruh data spesifikasi item akan otomatis di-copy.')
                        ->modalSubmitActionLabel('Ya, Terbitkan OC')
                        ->action(function (ApprovalForm $record) {
                            $service = app(MarketingWorkflowService::class);
                            $oc = $service->generateOrderConfirmationFromApprovalForm($record);

                            Notification::make()
                                ->title('Order Confirmation Berhasil Dibuat!')
                                ->body("Dokumen No: {$oc->doc_no} berhasil dibuat. Silakan lengkapi harga satuan.")
                                ->success()
                                ->send();

                            return redirect(OrderConfirmationResource::getUrl('edit', ['record' => $oc]));
                        }),

                    Tables\Actions\EditAction::make(),
                    Tables\Actions\DeleteAction::make(),
                ])
                ->label('Aksi')
                ->icon('heroicon-m-ellipsis-vertical')
                ->size('sm')
                ->color('primary')
                ->button()
                ->dropdownPlacement('bottom-end'),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with([
                'customer',
                'items.finishGoodItem.materials',
                'orderConfirmation',
                'digitalApprovals',
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListApprovalForms::route('/'),
            'create' => Pages\CreateApprovalForm::route('/create'),
            'edit'   => Pages\EditApprovalForm::route('/{record}/edit'),
        ];
    }
}
