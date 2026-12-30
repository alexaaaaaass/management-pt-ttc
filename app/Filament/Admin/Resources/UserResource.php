<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\UserResource\Pages;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Hash;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationGroup = 'Manajemen Akses';

    protected static ?string $navigationLabel = 'Pengguna';

    protected static ?string $modelLabel = 'Pengguna';

    protected static ?string $pluralModelLabel = 'Pengguna';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Informasi Akun')
                    ->description('Data profil dan kredensial login pengguna.')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('Nama Pengguna')
                            ->required()
                            ->maxLength(255),

                        Forms\Components\TextInput::make('email')
                            ->label('Alamat Email')
                            ->email()
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),

                        Forms\Components\TextInput::make('password')
                            ->label('Password')
                            ->password()
                            ->revealable()
                            ->dehydrateStateUsing(fn ($state) => filled($state) ? Hash::make($state) : null)
                            ->dehydrated(fn ($state) => filled($state))
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->helperText(fn (string $operation): string => $operation === 'edit'
                                ? 'Kosongkan jika tidak ingin mengubah password.'
                                : 'Gunakan password yang aman dan mudah diingat.'
                            ),

                        Forms\Components\Toggle::make('sync_karyawan_nama')
                            ->label(fn (?User $record): string => $record?->karyawan
                                ? "Perbarui juga nama di Master Karyawan ({$record->karyawan->nama})"
                                : 'Perbarui juga nama di Master Karyawan')
                            ->helperText('Jika aktif, perubahan Nama Pengguna ikut memperbarui nama pada data Karyawan terhubung.')
                            ->default(true)
                            ->dehydrated(false)
                            ->columnSpanFull()
                            ->visible(fn (string $operation, ?User $record): bool => $operation === 'edit' && (bool) $record?->karyawan),
                    ])
                    ->columns(2),

                Forms\Components\Section::make('Hak Akses & Role')
                    ->description('Tetapkan wewenang operasional pengguna berdasarkan peran.')
                    ->schema([
                        Forms\Components\Select::make('roles')
                            ->label('Role / Peran')
                            ->relationship('roles', 'name')
                            ->multiple()
                            ->preload()
                            ->searchable()
                            ->required()
                            ->helperText('Pilih satu atau lebih role untuk menentukan hak akses menu dan data di sistem.'),
                    ]),

                Forms\Components\Section::make('Tanda Tangan Digital (PDF Approval)')
                    ->description('Opsional: atur jabatan dan file gambar TTD pengguna untuk dokumen yang disetujui. File otomatis dipindah ke penyimpanan privat.')
                    ->collapsible()
                    ->collapsed(fn (?User $record): bool => ! (bool) $record?->hasSignature())
                    ->schema([
                        Forms\Components\TextInput::make('signature_title')
                            ->label('Jabatan pada Dokumen')
                            ->placeholder('Contoh: Direktur, Marketing Manager, Finance Manager')
                            ->maxLength(120),

                        Forms\Components\FileUpload::make('signature_upload')
                            ->label('Unggah Gambar Tanda Tangan (PNG / JPG)')
                            ->helperText('Gunakan PNG transparan atau latar putih bersih (maks. 2 MB). User juga dapat membuat TTD sendiri di menu Tanda Tangan Saya.')
                            ->image()
                            ->disk('local')
                            ->directory('tmp-signatures')
                            ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])
                            ->maxSize(2048)
                            ->dehydrated(false),

                        Forms\Components\Placeholder::make('current_signature_preview')
                            ->label('Tanda Tangan Tersimpan Saat Ini')
                            ->visible(fn (?User $record): bool => (bool) $record?->hasSignature())
                            ->content(function (?User $record): \Illuminate\Support\HtmlString {
                                if (! $record || ! $record->signature_data_uri) {
                                    return new \Illuminate\Support\HtmlString('');
                                }

                                return new \Illuminate\Support\HtmlString(
                                    '<div style="display: inline-block; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 8px; padding: 8px 14px;">'
                                    . '<img src="' . $record->signature_data_uri . '" alt="TTD ' . e($record->name) . '" style="max-height: 52px; max-width: 180px; width: auto; height: auto; display: block;" />'
                                    . '</div>'
                                );
                            }),

                        Forms\Components\Toggle::make('remove_signature')
                            ->label('Hapus tanda tangan tersimpan saat ini')
                            ->default(false)
                            ->dehydrated(false)
                            ->visible(fn (?User $record): bool => (bool) $record?->hasSignature()),
                    ])
                    ->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Nama')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('email')
                    ->label('Email')
                    ->searchable()
                    ->sortable()
                    ->copyable(),

                Tables\Columns\TextColumn::make('karyawan.nama')
                    ->label('Karyawan Terhubung')
                    ->formatStateUsing(fn ($state, User $record) => $record->karyawan ? "{$record->karyawan->nama} ({$record->karyawan->nip})" : null)
                    ->placeholder('Belum ditautkan')
                    ->badge()
                    ->color(fn ($state) => filled($state) ? 'info' : 'gray')
                    ->searchable(),

                Tables\Columns\TextColumn::make('roles.name')
                    ->label('Role')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'super_admin' => 'danger',
                        'direktur'    => 'warning',
                        'hrd', 'finance' => 'success',
                        'karyawan'    => 'info',
                        'panel_user'  => 'gray',
                        default       => 'primary',
                    }),

                Tables\Columns\TextColumn::make('signature_status')
                    ->label('TTD Digital')
                    ->badge()
                    ->getStateUsing(fn (User $record): string => $record->hasSignature() ? 'Tersedia' : 'Belum Diatur')
                    ->color(fn (string $state): string => $state === 'Tersedia' ? 'success' : 'gray'),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Terdaftar')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('roles')
                    ->label('Role')
                    ->relationship('roles', 'name')
                    ->preload(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->before(function ($record, Tables\Actions\DeleteAction $action) {
                        if ($record->id === auth()->id()) {
                            \Filament\Notifications\Notification::make()
                                ->title('Tidak dapat menghapus akun sendiri!')
                                ->danger()
                                ->send();
                            $action->cancel();
                        }
                    }),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return parent::getEloquentQuery()->with(['karyawan', 'roles']);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit'   => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
