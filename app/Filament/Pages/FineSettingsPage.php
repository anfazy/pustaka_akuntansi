<?php

namespace App\Filament\Pages;

use App\Models\LibrarySetting;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class FineSettingsPage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'Pengaturan Denda';

    protected static ?string $title = 'Pengaturan Tarif Denda Perpustakaan';

    protected static ?string $slug = 'pengaturan-denda';

    protected static ?int $navigationSort = 90;

    protected static string $view = 'filament.pages.fine-settings-page';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            LibrarySetting::KEY_LATE_FINE_UMUM => LibrarySetting::getLateFineUmum(),
            LibrarySetting::KEY_LATE_FINE_TA => LibrarySetting::getLateFineTa(),
            LibrarySetting::KEY_LOST_FINE_TA_PKL => LibrarySetting::getLostFineTaPkl(),
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Tarif Denda Keterlambatan (Per Hari Kerja)')
                    ->description('Perubahan tarif akan langsung berlaku untuk transaksi peminjaman baru serta tampilan SOP & Tata Tertib. Transaksi lama yang sudah berjalan atau selesai tetap menggunakan tarif pada saat peminjaman dibuat.')
                    ->schema([
                        Forms\Components\Grid::make(2)
                            ->schema([
                                Forms\Components\TextInput::make(LibrarySetting::KEY_LATE_FINE_UMUM)
                                    ->label('Denda Buku Umum & Proposal/Laporan PKL')
                                    ->helperText('Berlaku untuk koleksi Non-TA/Skripsi, Proposal TA/PKL, dan Laporan PKL (Rp / hari kerja).')
                                    ->numeric()
                                    ->minValue(0)
                                    ->prefix('Rp')
                                    ->suffix('/ hari')
                                    ->required(),

                                Forms\Components\TextInput::make(LibrarySetting::KEY_LATE_FINE_TA)
                                    ->label('Denda Tugas Akhir / Skripsi')
                                    ->helperText('Berlaku untuk koleksi kategori TA / Skripsi (Rp / hari kerja).')
                                    ->numeric()
                                    ->minValue(0)
                                    ->prefix('Rp')
                                    ->suffix('/ hari')
                                    ->required(),
                            ]),
                    ]),

                Forms\Components\Section::make('Tarif Denda Kehilangan Buku')
                    ->description('Untuk Buku Umum yang hilang, peminjam wajib mengganti buku yang sama atau membayar nominal seharga buku (diinput manual saat pengembalian).')
                    ->schema([
                        Forms\Components\TextInput::make(LibrarySetting::KEY_LOST_FINE_TA_PKL)
                            ->label('Denda Kehilangan TA / Skripsi & Proposal / Laporan PKL (Flat)')
                            ->helperText('Nominal denda flat apabila peminjam menghilangkan koleksi TA/Skripsi atau Proposal/Laporan PKL.')
                            ->numeric()
                            ->minValue(0)
                            ->prefix('Rp')
                            ->required(),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $state = $this->form->getState();

        LibrarySetting::setValue(
            LibrarySetting::KEY_LATE_FINE_UMUM,
            (int) $state[LibrarySetting::KEY_LATE_FINE_UMUM],
            'Denda Keterlambatan Buku Umum & PKL (Rp / hari kerja)'
        );
        LibrarySetting::setValue(
            LibrarySetting::KEY_LATE_FINE_TA,
            (int) $state[LibrarySetting::KEY_LATE_FINE_TA],
            'Denda Keterlambatan TA / Skripsi (Rp / hari kerja)'
        );
        LibrarySetting::setValue(
            LibrarySetting::KEY_LOST_FINE_TA_PKL,
            (int) $state[LibrarySetting::KEY_LOST_FINE_TA_PKL],
            'Denda Kehilangan TA / Skripsi & Proposal/Laporan PKL (Rp flat)'
        );

        Notification::make()
            ->title('Tarif Denda Berhasil Diperbarui')
            ->body('Tarif baru telah disimpan dan otomatis berlaku untuk peminjaman baru serta halaman Tata Tertib.')
            ->success()
            ->send();
    }
}
