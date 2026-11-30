<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AnggotaResource\Pages;
use App\Models\Anggota;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class AnggotaResource extends Resource
{
    protected static ?string $model = Anggota::class;

    protected static ?string $slug = 'anggota';

    // Mengatur nama menu dan label menjadi "Anggota"
    protected static ?string $navigationLabel = 'Anggota';

    protected static ?string $pluralModelLabel = 'Anggota';

    protected static ?string $modelLabel = 'Anggota';

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?int $navigationSort = 1;

    // Form Input / Edit Data Anggota (Semua kolom wajib diisi)
    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('nim_no_anggota')
                    ->label('NIM / No. Anggota')
                    ->required()
                    ->unique(ignoreRecord: true),
                Forms\Components\TextInput::make('nama')
                    ->label('Nama Lengkap')
                    ->required(),
                Forms\Components\Select::make('program_studi')
                    ->label('Program Studi')
                    ->options([
                        'Komputerisasi Akuntansi (S. Tr)' => 'Komputerisasi Akuntansi (S. Tr)',
                        'Perbankan Syariah (S. Tr)' => 'Perbankan Syariah (S. Tr)',
                        'Analisis Keuangan (S. Tr)' => 'Analisis Keuangan (S. Tr)',
                        'Akuntansi Manajerial (S. Tr)' => 'Akuntansi Manajerial (S. Tr)',
                        'Akuntansi (D3)' => 'Akuntansi (D3)',
                        'Keuangan dan Perbankan (D3)' => 'Keuangan dan Perbankan (D3)',
                    ])
                    ->required()
                    ->searchable()
                // Agar bisa diketik/dicari jika pilihannya banyak
                    ->native(false),
                Forms\Components\TextInput::make('kelas')
                    ->label('Kelas')
                    ->required(),
                Forms\Components\TextInput::make('tahun_angkatan')
                    ->label('Tahun Angkatan')
                    ->numeric()
                    ->required(),
                // Diubah menjadi wajib diisi (required)
                Forms\Components\TextInput::make('no_hp')
                    ->label('No. HP')
                    ->tel()
                    ->required(),
                Forms\Components\TextInput::make('email')
                    ->label('Email')
                    ->email()
                    ->required()
                    ->unique(ignoreRecord: true),
                // Diubah menjadi wajib diisi (required)
                Forms\Components\Textarea::make('alamat')
                    ->label('Alamat Lengkap')
                    ->required()
                    ->columnSpanFull(),
                Forms\Components\TextInput::make('kota')
                    ->label('Kota / Kabupaten')
                    ->required()
                    ->maxLength(100),
                Forms\Components\Section::make('Keamanan Akun & Kata Sandi')
                    ->description('Buat kata sandi awal saat menambah anggota baru, atau ubah kata sandi jika mahasiswa lupa sandi.')
                    ->columns(2)
                    ->schema(self::getPasswordFormFields(false)),
            ]);
    }

    /**
     * Komponen field kata sandi & konfirmasi untuk form anggota dan aksi ubah sandi.
     *
     * @return array<int, Forms\Components\TextInput>
     */
    protected static function getPasswordFormFields(bool $alwaysRequired = false): array
    {
        return [
            Forms\Components\TextInput::make('password')
                ->label(fn (?string $operation = null): string => ($alwaysRequired || $operation !== 'create') ? 'Kata Sandi Baru' : 'Kata Sandi')
                ->password()
                ->revealable()
                ->required(fn (?string $operation = null): bool => $alwaysRequired || $operation === 'create')
                ->minLength(8)
                ->same('password_confirmation')
                ->dehydrated(fn (?string $state): bool => filled($state))
                ->placeholder(fn (?string $operation = null): string => ($alwaysRequired || $operation !== 'create') ? 'Minimal 8 karakter' : 'Minimal 8 karakter')
                ->helperText(fn (?string $operation = null): string => ($alwaysRequired || $operation !== 'create') ? ($alwaysRequired ? 'Minimal 8 karakter.' : 'Kosongkan jika tidak ingin mengubah kata sandi.') : 'Sandi awal untuk masuk ke portal mahasiswa (minimal 8 karakter).')
                ->validationMessages([
                    'min' => 'Kata sandi minimal 8 karakter.',
                    'same' => 'Konfirmasi kata sandi tidak cocok.',
                ]),
            Forms\Components\TextInput::make('password_confirmation')
                ->label(fn (?string $operation = null): string => ($alwaysRequired || $operation !== 'create') ? 'Konfirmasi Kata Sandi Baru' : 'Konfirmasi Kata Sandi')
                ->password()
                ->revealable()
                ->required(fn (Forms\Get $get, ?string $operation = null): bool => $alwaysRequired || $operation === 'create' || filled($get('password')))
                ->dehydrated(false)
                ->placeholder('Ketik ulang kata sandi'),
        ];
    }

    // Tabel, Pencarian, & Filter Data
    public static function table(Table $table): Table
    {
        return $table
            // Menerjemahkan placeholder pencarian dan teks saat data kosong
            ->searchPlaceholder('Cari (NIM / Nama...)')
            ->emptyStateHeading('Belum ada data anggota')
            ->emptyStateDescription('Silakan tambah anggota baru atau impor dari Excel.')
            ->columns([
                Tables\Columns\TextColumn::make('nim_no_anggota')
                    ->label('NIM / No. Anggota')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('nama')
                    ->label('Nama')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('program_studi')
                    ->label('Program Studi')
                    ->searchable(),
                Tables\Columns\TextColumn::make('kelas')
                    ->label('Kelas')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('tahun_angkatan')
                    ->label('Angkatan')
                    ->sortable(),
                Tables\Columns\TextColumn::make('no_hp')
                    ->label('No. HP'),
                Tables\Columns\TextColumn::make('email')
                    ->label('Email')
                    ->searchable(),
                Tables\Columns\IconColumn::make('email_verified_at')
                    ->label('Terverifikasi')
                    ->boolean(),
                Tables\Columns\TextColumn::make('active_loans_count')
                    ->counts('activeLoans')
                    ->label('Tanggungan')
                    ->badge()
                    ->formatStateUsing(fn (int $state): string => $state > 0 ? "{$state} Aktif" : '0')
                    ->color(fn (int $state): string => $state > 0 ? 'warning' : 'gray')
                    ->sortable(),
                Tables\Columns\TextColumn::make('kota')
                    ->label('Kota')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('alamat')
                    ->label('Alamat')
                    ->limit(35)
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                // Filter berdasarkan Kelas, Prodi, dan Angkatan
                Tables\Filters\SelectFilter::make('kelas')
                    ->label('Filter Kelas')
                    ->options([
                        'KA-A' => 'KA-A',
                        'KA-B' => 'KA-B',
                        'KA-C' => 'KA-C',
                        'KA-D' => 'KA-D',
                        'KA-IUP' => 'KA-IUP',
                        'PS-A' => 'PS-A',
                        'PS-B' => 'PS-B',
                        'PS-C' => 'PS-C',
                        'PS-D' => 'PS-D',
                        'KU-A' => 'KU-A',
                        'KU-B' => 'KU-B',
                        'KU-C' => 'KU-C',
                        'KU-D' => 'KU-D',
                        'AM-A' => 'AM-A',
                        'AM-B' => 'AM-B',
                        'AM-C' => 'AM-C',
                        'AM-D' => 'AM-D',
                        'AK-A' => 'AK-A',
                        'AK-A' => 'AK-A',
                        'AK-B' => 'AK-B',
                        'AK-C' => 'AK-C',
                        'AK-D' => 'AK-D',
                        'AK-E' => 'AK-E',
                        'AK-F' => 'AK-F',
                        'KP-A' => 'KP-A',
                        'KP-B' => 'KP-A',
                        'KP-C' => 'KP-B',
                        'KP-D' => 'KP-D',
                    ]),
                Tables\Filters\SelectFilter::make('program_studi')
                    ->label('Filter Program Studi')
                    ->options([
                        'Komputerisasi Akuntansi (S. Tr)' => 'Komputerisasi Akuntansi (S. Tr)',
                        'Perbankan Syariah (S. Tr)' => 'Perbankan Syariah (S. Tr)',
                        'Analisis Keuangan (S. Tr)' => 'Analisis Keuangan (S. Tr)',
                        'Akuntansi Manajerial (S. Tr)' => 'Akuntansi Manajerial (S. Tr)',
                        'Akuntansi (D3)' => 'Akuntansi (D3)',
                        'Keuangan dan Perbankan (D3)' => 'Keuangan dan Perbankan (D3)',
                    ]),
                Tables\Filters\SelectFilter::make('tahun_angkatan')
                    ->label('Filter Tahun Angkatan')
                    ->options([
                        '2023' => '2023',
                        '2024' => '2024',
                        '2025' => '2025',
                        '2026' => '2026',
                    ]),
            ])
            ->actions([
                // Mengubah tombol Edit, Ubah Sandi, dan Hapus beserta peringatannya ke Bahasa Indonesia
                Tables\Actions\Action::make('ubahSandi')
                    ->label('Ubah Sandi')
                    ->icon('heroicon-m-key')
                    ->color('warning')
                    ->modalHeading(fn (Anggota $record): string => "Ubah Kata Sandi — {$record->nama}")
                    ->modalDescription(fn (Anggota $record): string => "Atur ulang kata sandi masuk portal untuk NIM {$record->nim_no_anggota}.")
                    ->modalSubmitActionLabel('Simpan Kata Sandi')
                    ->modalCancelActionLabel('Batal')
                    ->form(self::getPasswordFormFields(true))
                    ->action(function (Anggota $record, array $data): void {
                        $record->update([
                            'password' => $data['password'],
                        ]);

                        Notification::make()
                            ->title('Kata Sandi Berhasil Diubah')
                            ->body("Kata sandi untuk {$record->nama} ({$record->nim_no_anggota}) telah diperbarui.")
                            ->success()
                            ->send();
                    }),
                Tables\Actions\EditAction::make()
                    ->label('Ubah'),
                Tables\Actions\DeleteAction::make()
                    ->label('Hapus')
                    ->modalHeading('Hapus Anggota')
                    ->modalDescription('Apakah kamu yakin ingin menghapus data anggota ini?')
                    ->modalSubmitActionLabel('Ya, Hapus')
                    ->modalCancelActionLabel('Batal')
                    ->disabled(fn (Anggota $record): bool => ($record->active_loans_count ?? $record->activeLoans()->count()) > 0)
                    ->tooltip(fn (Anggota $record): ?string => (($record->active_loans_count ?? $record->activeLoans()->count()) > 0) ? 'Anggota masih memiliki tanggungan peminjaman aktif dan tidak dapat dihapus' : null)
                    ->before(function (Tables\Actions\DeleteAction $action, Anggota $record): void {
                        if ($record->hasActiveLoanObligations()) {
                            Notification::make()
                                ->title('Anggota Masih Memiliki Tanggungan')
                                ->body("Anggota \"{$record->nama}\" tidak dapat dihapus karena masih memiliki tanggungan booking atau peminjaman buku aktif.")
                                ->danger()
                                ->send();

                            $action->cancel();
                        }
                    }),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make()
                        ->label('Hapus Terpilih')
                        ->modalHeading('Hapus Anggota Terpilih')
                        ->modalDescription('Apakah kamu yakin ingin menghapus data anggota yang dipilih?')
                        ->modalSubmitActionLabel('Ya, Hapus')
                        ->modalCancelActionLabel('Batal')
                        ->action(function (Collection $records): void {
                            $deleted = 0;
                            $blocked = 0;

                            foreach ($records as $record) {
                                if ($record->hasActiveLoanObligations()) {
                                    $blocked++;

                                    continue;
                                }

                                if ($record->delete()) {
                                    $deleted++;
                                }
                            }

                            if ($blocked > 0) {
                                Notification::make()
                                    ->title("{$blocked} Anggota Tidak Dapat Dihapus")
                                    ->body('Anggota yang masih memiliki tanggungan booking atau peminjaman buku aktif tidak boleh dihapus.'.($deleted > 0 ? " {$deleted} anggota lainnya berhasil dihapus." : ''))
                                    ->warning()
                                    ->send();
                            } else {
                                Notification::make()
                                    ->title('Anggota Berhasil Dihapus')
                                    ->body("{$deleted} anggota terpilih berhasil dihapus.")
                                    ->success()
                                    ->send();
                            }
                        }),
                ]),
            ]);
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
            'index' => Pages\ListAnggota::route('/'),
            'create' => Pages\CreateAnggota::route('/create'),
            'edit' => Pages\EditAnggota::route('/{record}/edit'),
        ];
    }
}
