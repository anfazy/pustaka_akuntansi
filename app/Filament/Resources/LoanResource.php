<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LoanResource\Pages;
use App\Models\Anggota;
use App\Models\Book;
use App\Models\Loan;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

class LoanResource extends Resource
{
    protected static ?string $model = Loan::class;

    protected static ?string $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static ?string $navigationLabel = 'Peminjaman & Pengembalian';

    protected static ?string $modelLabel = 'Peminjaman';

    protected static ?string $pluralModelLabel = 'Peminjaman & Pengembalian Buku';

    protected static ?int $navigationSort = 3;

    public static function getNavigationBadge(): ?string
    {
        $bookingCount = static::getModel()::where('status', 'booked')
            ->where('created_at', '>=', now()->subHours(24))
            ->count();

        if ($bookingCount > 0) {
            return "{$bookingCount} Booking";
        }

        $activeCount = static::getModel()::whereIn('status', ['dipinjam', 'terlambat'])->count();

        return $activeCount > 0 ? (string) $activeCount : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        $bookingCount = static::getModel()::where('status', 'booked')
            ->where('created_at', '>=', now()->subHours(24))
            ->count();

        return $bookingCount > 0 ? 'info' : 'warning';
    }

    public static function getEloquentQuery(): Builder
    {
        // 1. Otomatis batalkan booking dari web mahasiswa yang tidak diambil melebihi 1x24 jam (sekaligus kembalikan stok)
        Loan::expireStaleBookings();

        // 2. Sinkronisasi otomatis dua arah antara 'dipinjam' dan 'terlambat' sesuai tanggal jatuh tempo
        static::getModel()::with('book')
            ->whereIn('status', ['dipinjam', 'terlambat'])
            ->where('is_lost', false)
            ->get()
            ->each(function (Loan $loan): void {
                if ($loan->isOverdue() && $loan->status !== 'terlambat') {
                    $loan->updateQuietly(['status' => 'terlambat']);
                } elseif (! $loan->isOverdue() && $loan->status === 'terlambat') {
                    $loan->updateQuietly(['status' => 'dipinjam']);
                }
            });

        return parent::getEloquentQuery();
    }

    protected static function getBookCategoryLabel(?Book $book): string
    {
        if (! $book) {
            return '-';
        }

        $categoryName = $book->category?->nama
            ?? $book->category?->name
            ?? $book->category?->judul;

        return filled($categoryName) ? $categoryName : $book->collection_type_label;
    }

    /**
     * Hitung rincian durasi pinjam & perpanjangan (hari kerja) berdasarkan koleksi buku.
     *
     * @return array{base: int, extra: int, total: int}
     */
    protected static function resolveDurationBreakdown(?Book $book, bool $isExtended): array
    {
        $baseDays = $book?->getLoanDurationWeekdays()
            ?? (($book?->collection_type === 'ta_skripsi') ? 14 : 7);
        $extraDays = $isExtended ? $baseDays : 0;

        return [
            'base' => $baseDays,
            'extra' => $extraDays,
            'total' => $baseDays + $extraDays,
        ];
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Identitas Peminjam (Anggota & Kartu)')
                    ->description('Cari anggota berdasarkan Nama atau NIM dengan kartu identitas resmi. Maksimal 2 buku aktif per NIM.')
                    ->schema([
                        Forms\Components\Select::make('anggota_id')
                            ->label('Cari Berdasarkan Nama Anggota')
                            ->relationship('anggota', 'nama')
                            ->searchable(['nama', 'nim_no_anggota'])
                            ->preload()
                            ->live()
                            ->afterStateUpdated(function (Forms\Set $set, ?string $state): void {
                                if ($state) {
                                    $anggota = Anggota::find($state);
                                    $set('member_nim', $anggota?->nim_no_anggota);
                                } else {
                                    $set('member_nim', null);
                                }
                            })
                            ->required(),

                        Forms\Components\Select::make('member_nim')
                            ->label('Cari Berdasarkan NIM / No. Anggota')
                            ->searchable()
                            ->getSearchResultsUsing(fn (string $search): array => Anggota::query()
                                ->whereNotNull('nim_no_anggota')
                                ->where(fn ($q) => $q->where('nim_no_anggota', 'like', "%{$search}%")->orWhere('nama', 'like', "%{$search}%"))
                                ->orderBy('nim_no_anggota')
                                ->limit(30)
                                ->pluck('nim_no_anggota', 'nim_no_anggota')
                                ->toArray())
                            ->getOptionLabelUsing(fn ($value): ?string => $value)
                            ->live()
                            ->afterStateUpdated(function (Forms\Set $set, ?string $state): void {
                                if ($state) {
                                    $anggota = Anggota::where('nim_no_anggota', trim($state))->first();
                                    $set('anggota_id', $anggota?->id);
                                } else {
                                    $set('anggota_id', null);
                                }
                            })
                            ->required()
                            ->rules([
                                fn (?Loan $record): \Closure => function (string $attribute, $value, \Closure $fail) use ($record) {
                                    if (! $value) {
                                        return;
                                    }
                                    $activeCount = Loan::where('member_nim', trim($value))
                                        ->where(function ($q): void {
                                            $q->whereIn('status', ['dipinjam', 'terlambat'])
                                                ->orWhere(function ($sub): void {
                                                    $sub->where('status', 'booked')
                                                        ->where('created_at', '>=', now()->subHours(24));
                                                });
                                        })
                                        ->when($record, fn ($q) => $q->where('id', '!=', $record->id))
                                        ->count();

                                    if ($activeCount >= 2) {
                                        $fail("Mahasiswa dengan NIM {$value} sudah memiliki {$activeCount} buku aktif/booking. SOP perpustakaan: maksimal 2 buku per kartu.");
                                    }
                                },
                            ]),

                        Forms\Components\Select::make('card_type')
                            ->label('Jenis Kartu Identitas yang Dijaminkan')
                            ->options([
                                'KTM' => 'KTM (Kartu Tanda Mahasiswa)',
                                'Kartu Perpustakaan' => 'Kartu Perpustakaan',
                                'Kartu Asuransi' => 'Kartu Asuransi',
                            ])
                            ->default('KTM')
                            ->required(),

                        Forms\Components\Placeholder::make('detail_anggota_terpilih')
                            ->label('Detail Informasi Anggota')
                            ->columnSpanFull()
                            ->content(function (Forms\Get $get): HtmlString {
                                $anggotaId = $get('anggota_id');
                                if (! $anggotaId) {
                                    return new HtmlString('<span class="text-xs text-gray-500 dark:text-gray-400 italic">Pilih nama, NIM, atau kode booking terlebih dahulu untuk menampilkan detail lengkap.</span>');
                                }

                                $anggota = Anggota::find($anggotaId);
                                if (! $anggota) {
                                    return new HtmlString('<span class="text-xs text-danger-600 dark:text-danger-400">Data anggota tidak ditemukan.</span>');
                                }

                                $nama = e($anggota->nama ?: '-');
                                $nim = e($anggota->nim_no_anggota ?: '-');
                                $kelas = e($anggota->kelas ?: '-');
                                $prodi = e($anggota->program_studi ?: '-');
                                $angkatan = e($anggota->tahun_angkatan ?: '-');
                                $noHp = e($anggota->no_hp ?: '-');
                                $email = e($anggota->email ?: '-');
                                $alamat = e($anggota->alamat ?: '-');

                                return new HtmlString("
                                    <div style='display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px 24px;' class='p-4 rounded-xl bg-gray-50 dark:bg-white/5 ring-1 ring-gray-950/10 dark:ring-white/10 text-sm'>
                                        <div>
                                            <div class='text-xs text-gray-500 dark:text-gray-400'>Nama Lengkap</div>
                                            <div class='font-semibold text-gray-950 dark:text-white'>{$nama}</div>
                                        </div>
                                        <div>
                                            <div class='text-xs text-gray-500 dark:text-gray-400'>NIM / No. Anggota</div>
                                            <div class='font-semibold text-gray-950 dark:text-white'>{$nim}</div>
                                        </div>
                                        <div>
                                            <div class='text-xs text-gray-500 dark:text-gray-400'>Kelas</div>
                                            <div class='font-semibold text-gray-950 dark:text-white'>{$kelas}</div>
                                        </div>
                                        <div>
                                            <div class='text-xs text-gray-500 dark:text-gray-400'>Program Studi</div>
                                            <div class='font-semibold text-gray-950 dark:text-white'>{$prodi}</div>
                                        </div>
                                        <div>
                                            <div class='text-xs text-gray-500 dark:text-gray-400'>Tahun Angkatan</div>
                                            <div class='font-semibold text-gray-950 dark:text-white'>{$angkatan}</div>
                                        </div>
                                        <div>
                                            <div class='text-xs text-gray-500 dark:text-gray-400'>No. HP / WhatsApp</div>
                                            <div class='font-semibold text-gray-950 dark:text-white'>{$noHp}</div>
                                        </div>
                                        <div>
                                            <div class='text-xs text-gray-500 dark:text-gray-400'>Email</div>
                                            <div class='font-semibold text-gray-950 dark:text-white break-all'>{$email}</div>
                                        </div>
                                        <div>
                                            <div class='text-xs text-gray-500 dark:text-gray-400'>Alamat</div>
                                            <div class='font-semibold text-gray-950 dark:text-white'>{$alamat}</div>
                                        </div>
                                    </div>
                                ");
                            }),
                    ])
                    ->columns(3),

                Forms\Components\Section::make('Detail Buku, Kode Transaksi & Masa Peminjaman')
                    ->description('Batas waktu otomatis dihitung hari kerja (Senin - Jumat): TA/Skripsi 14 hari kerja, Non-TA & PKL 7 hari kerja. Perpanjangan 1 kali sesuai durasi awal (+14 / +7 hari kerja).')
                    ->schema([
                        Forms\Components\TextInput::make('booking_code')
                            ->label('Kode Booking / Peminjaman')
                            ->placeholder('Otomatis (AKT-0001)')
                            ->disabled()
                            ->dehydrated(false)
                            ->visible(fn (?Loan $record): bool => (bool) $record?->booking_code),

                        Forms\Components\Select::make('book_id')
                            ->label('Buku yang Dipinjam')
                            ->relationship('book', 'judul', fn ($query) => $query->with('category')->orderBy('judul'))
                            ->getOptionLabelFromRecordUsing(function (Book $record): string {
                                $kode = $record->book_code ? "[{$record->book_code}] " : '';
                                $kategori = static::getBookCategoryLabel($record);

                                return "{$kode}{$record->judul} ({$kategori} • Sisa Stok: {$record->stok})";
                            })
                            ->searchable(['judul', 'isbn', 'book_code'])
                            ->preload()
                            ->live()
                            ->required()
                            ->rules([
                                fn (?Loan $record): \Closure => function (string $attribute, $value, \Closure $fail) use ($record) {
                                    if (! $value) {
                                        return;
                                    }
                                    $book = Book::find($value);
                                    if (! $book) {
                                        $fail('Buku tidak ditemukan.');

                                        return;
                                    }
                                    $isNew = ! $record;
                                    $bookChanged = $record && (int) $record->book_id !== (int) $value;
                                    if (($isNew || $bookChanged) && $book->stok <= 0) {
                                        $fail("Stok koleksi '{$book->judul}' sedang kosong (0) dan tidak dapat dipinjam.");
                                    }
                                },
                            ]),

                        Forms\Components\DatePicker::make('tanggal_pinjam')
                            ->label('Tanggal Pinjam')
                            ->default(today())
                            ->native(false)
                            ->live()
                            ->afterStateUpdated(function (Forms\Get $get, Forms\Set $set, ?string $state): void {
                                if (! $state) {
                                    return;
                                }

                                $bookId = $get('book_id');
                                $book = $bookId ? Book::with('category')->find($bookId) : null;
                                $duration = static::resolveDurationBreakdown($book, (bool) $get('is_extended'));
                                $jatuhTempo = Carbon::parse($state)->addWeekdays($duration['total'])->startOfDay();

                                if ($get('status') === 'terlambat' && today()->lte($jatuhTempo)) {
                                    $set('status', 'dipinjam');
                                }
                            })
                            ->required(),

                        Forms\Components\Placeholder::make('info_jatuh_tempo')
                            ->label('Perhitungan Jatuh Tempo (Hari Kerja)')
                            ->content(function (Forms\Get $get): HtmlString {
                                $bookId = $get('book_id');
                                $tglPinjam = $get('tanggal_pinjam') ? Carbon::parse($get('tanggal_pinjam')) : today();
                                $isExtended = (bool) $get('is_extended');

                                if (! $bookId) {
                                    return new HtmlString('<span class="text-xs text-gray-500 dark:text-gray-400 italic">Pilih buku terlebih dahulu untuk melihat tenggat waktu.</span>');
                                }

                                $book = Book::with('category')->find($bookId);
                                $duration = static::resolveDurationBreakdown($book, $isExtended);
                                $jatuhTempo = $tglPinjam->copy()->addWeekdays($duration['total']);
                                $kategori = static::getBookCategoryLabel($book);

                                return new HtmlString("
                                    <div class='text-sm text-primary-600 dark:text-primary-400 font-medium'>
                                        Tenggat: <strong>{$jatuhTempo->locale('id')->translatedFormat('l, d F Y')}</strong>
                                        <div class='text-xs text-gray-500 dark:text-gray-400 font-normal'>Durasi: {$duration['total']} hari kerja ".($isExtended ? "(Termasuk perpanjangan +{$duration['extra']} hari)" : '')." &bull; Kategori: {$kategori}</div>
                                    </div>
                                ");
                            }),

                        Forms\Components\ToggleButtons::make('status')
                            ->label('Status Transaksi Peminjaman')
                            ->columnSpanFull()
                            ->inline()
                            ->live()
                            ->afterStateUpdated(function (Forms\Set $set, ?string $state, ?Loan $record): void {
                                if ($state === 'dipinjam' && $record?->status === 'booked') {
                                    $set('tanggal_pinjam', today()->toDateString());
                                }
                            })
                            ->options(function (?Loan $record): array {
                                if ($record === null) {
                                    return [
                                        'dipinjam' => 'Sudah Diambil (Dipinjam)',
                                    ];
                                }

                                $options = [];
                                if ($record->status === 'booked') {
                                    $options['booked'] = 'Booking Masuk (Menunggu Diambil)';
                                }

                                return array_merge($options, [
                                    'dipinjam' => 'Sudah Diambil (Dipinjam)',
                                    'dikembalikan' => 'Dikembalikan',
                                    'terlambat' => 'Terlambat',
                                    'dibatalkan' => 'Dibatalkan',
                                ]);
                            })
                            ->colors([
                                'booked' => 'info',
                                'dipinjam' => 'warning',
                                'dikembalikan' => 'success',
                                'terlambat' => 'danger',
                                'dibatalkan' => 'gray',
                            ])
                            ->icons([
                                'booked' => 'heroicon-m-ticket',
                                'dipinjam' => 'heroicon-m-check-badge',
                                'dikembalikan' => 'heroicon-m-check-circle',
                                'terlambat' => 'heroicon-m-exclamation-triangle',
                                'dibatalkan' => 'heroicon-m-x-circle',
                            ])
                            ->default('dipinjam')
                            ->required(),

                        Forms\Components\DatePicker::make('tanggal_kembali')
                            ->label('Tanggal Pengembalian (Aktual)')
                            ->helperText('Terisi otomatis tanggal hari ini ketika tombol "Kembalikan" ditekan.')
                            ->nullable()
                            ->native(false)
                            ->visible(fn (?Loan $record): bool => $record !== null),

                        Forms\Components\TextInput::make('late_fine_amount')
                            ->label('Denda Keterlambatan (Rp)')
                            ->numeric()
                            ->prefix('Rp')
                            ->default(0)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Forms\Get $get, Forms\Set $set) => $set('fine_amount', (int) ($get('late_fine_amount') ?? 0) + (int) ($get('lost_fine_amount') ?? 0)))
                            ->visible(fn (?Loan $record): bool => $record !== null),

                        Forms\Components\TextInput::make('lost_fine_amount')
                            ->label('Denda Ganti Buku (Rp)')
                            ->numeric()
                            ->prefix('Rp')
                            ->default(0)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Forms\Get $get, Forms\Set $set) => $set('fine_amount', (int) ($get('late_fine_amount') ?? 0) + (int) ($get('lost_fine_amount') ?? 0)))
                            ->visible(fn (?Loan $record): bool => $record !== null && (bool) $record->is_lost),

                        Forms\Components\TextInput::make('fine_amount')
                            ->label('Total Nominal Denda (Rp)')
                            ->numeric()
                            ->prefix('Rp')
                            ->default(0)
                            ->disabled()
                            ->dehydrated()
                            ->helperText('Otomatis dihitung dari Denda Keterlambatan + Denda Ganti Buku.')
                            ->visible(fn (?Loan $record): bool => $record !== null),

                        Forms\Components\Toggle::make('is_extended')
                            ->label(function (Forms\Get $get): string {
                                $bookId = $get('book_id');
                                $book = $bookId ? Book::with('category')->find($bookId) : null;
                                if (! $book) {
                                    return 'Status Diperpanjang (+7 / +14 Hari Kerja)';
                                }

                                $days = $book->getLoanDurationWeekdays();

                                return "Status Diperpanjang (+{$days} Hari Kerja)";
                            })
                            ->live()
                            ->afterStateUpdated(function (Forms\Get $get, Forms\Set $set, bool $state): void {
                                if (! $state || ! $get('tanggal_pinjam')) {
                                    return;
                                }

                                $bookId = $get('book_id');
                                $book = $bookId ? Book::with('category')->find($bookId) : null;
                                $duration = static::resolveDurationBreakdown($book, true);
                                $jatuhTempo = Carbon::parse($get('tanggal_pinjam'))->addWeekdays($duration['total'])->startOfDay();

                                if ($get('status') === 'terlambat' && today()->lte($jatuhTempo)) {
                                    $set('status', 'dipinjam');
                                }
                            })
                            ->helperText(function (Forms\Get $get): string {
                                $bookId = $get('book_id');
                                $book = $bookId ? Book::with('category')->find($bookId) : null;
                                if (! $book) {
                                    return 'Menambah masa pinjam sesuai durasi awal buku (7 hari kerja untuk Buku Umum/PKL, 14 hari kerja untuk TA/Skripsi).';
                                }

                                $days = $book->getLoanDurationWeekdays();

                                return "Menambah masa pinjam {$days} hari kerja (sesuai durasi awal) dari tenggat awal.";
                            }),

                        Forms\Components\Toggle::make('is_lost')
                            ->label('Status Buku Hilang')
                            ->helperText('Aktifkan jika buku hilang.')
                            ->live()
                            ->afterStateUpdated(function (Forms\Set $set, bool $state): void {
                                if (! $state) {
                                    $set('lost_compensation_type', null);
                                    $set('lost_fine_amount', 0);
                                }
                            })
                            ->visible(fn (?Loan $record): bool => $record !== null),

                        Forms\Components\Select::make('lost_compensation_type')
                            ->label('Keterangan Penggantian (Ganti Buku / Denda)')
                            ->options([
                                Loan::LOST_COMPENSATION_REPLACE_BOOK => 'Ganti Buku (Stok Bertambah)',
                                Loan::LOST_COMPENSATION_PAY_FINE => 'Denda (Uang Ganti Rugi)',
                            ])
                            ->live()
                            ->afterStateUpdated(function (Forms\Get $get, Forms\Set $set, ?string $state): void {
                                if ($state === Loan::LOST_COMPENSATION_REPLACE_BOOK) {
                                    $set('lost_fine_amount', 0);
                                    $set('fine_amount', (int) ($get('late_fine_amount') ?? 0));
                                }
                            })
                            ->visible(fn (Forms\Get $get, ?Loan $record): bool => $record !== null && (bool) $get('is_lost')),
                    ])
                    ->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['anggota', 'book.category']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('booking_code')
                    ->label('Kode Transaksi')
                    ->badge()
                    ->color('info')
                    ->copyable()
                    ->copyMessage('Kode transaksi disalin')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('anggota.nama')
                    ->label('Peminjam (NIM, Kelas & No. HP)')
                    ->description(function (Loan $record): string {
                        $nim = $record->member_nim ?? $record->anggota?->nim_no_anggota ?? '-';
                        $kelas = $record->anggota?->kelas ?? '-';
                        $noHp = $record->anggota?->no_hp ?? '-';
                        $kartu = $record->card_type ?? 'KTM';

                        return "NIM: {$nim} • Kelas: {$kelas} • HP: {$noHp} ({$kartu})";
                    })
                    ->searchable(['anggotas.nama', 'member_nim', 'anggotas.kelas', 'anggotas.no_hp'])
                    ->sortable()
                    ->wrap(),

                Tables\Columns\TextColumn::make('book.judul')
                    ->label('Koleksi Buku')
                    ->description(function (Loan $record): string {
                        $book = $record->book;
                        $kode = $book?->book_code ? "[{$book->book_code}] " : '';
                        $kategori = static::getBookCategoryLabel($book);

                        return $kode.$kategori;
                    })
                    ->weight('bold')
                    ->searchable(['books.judul', 'books.book_code'])
                    ->sortable()
                    ->wrap(),

                Tables\Columns\TextColumn::make('tanggal_pinjam')
                    ->label('Tgl Pinjam')
                    ->date('d M Y')
                    ->sortable(),

                Tables\Columns\TextColumn::make('jatuh_tempo')
                    ->label('Jatuh Tempo / Batas Ambil')
                    ->state(function (Loan $record): ?string {
                        if ($record->status === 'booked') {
                            return $record->booking_expires_at
                                ? 'Ambil s/d '.$record->booking_expires_at->locale('id')->translatedFormat('d M, H:i')
                                : 'Menunggu Diambil (1x24 Jam)';
                        }
                        if ($record->status === 'dibatalkan') {
                            return 'Dibatalkan';
                        }

                        return $record->jatuh_tempo?->locale('id')->translatedFormat('d M Y');
                    })
                    ->description(function (Loan $record): ?string {
                        if ($record->status === 'booked' && $record->booking_expires_at) {
                            if ($record->isBookingExpired()) {
                                return 'Hangus (Lewat 24 jam)';
                            }

                            return 'Batas ambil maksimal 1x24 jam';
                        }

                        if (in_array($record->status, ['dikembalikan', 'booked', 'dibatalkan']) || ! $record->jatuh_tempo) {
                            return null;
                        }

                        $extLabel = $record->is_extended ? " (Diperpanjang +{$record->getExtensionDurationWeekdays()} hari)" : '';
                        $overdueDays = $record->calculateOverdueWeekdays(today());
                        if ($record->isOverdue()) {
                            return $overdueDays > 0
                                ? "Lewat {$overdueDays} hari kerja{$extLabel}"
                                : "Melewati batas waktu{$extLabel}";
                        }
                        if ($record->isDueToday()) {
                            return "Hari ini jatuh tempo{$extLabel}";
                        }

                        return 'Sisa '.today()->diffInDays($record->jatuh_tempo->copy()->startOfDay())." hari{$extLabel}";
                    })
                    ->color(fn (Loan $record): ?string => ($record->isOverdue() || $record->isBookingExpired()) ? 'danger' : 'gray'),

                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->state(function (Loan $record): array|string {
                        if ($record->is_lost) {
                            return $record->wasReturnedLate()
                                ? ['Terlambat', 'Buku Hilang']
                                : 'Buku Hilang';
                        }

                        return match (true) {
                            $record->status === 'booked' => 'Booking Masuk',
                            $record->status === 'dibatalkan' => 'Dibatalkan',
                            $record->status === 'dikembalikan' => 'Dikembalikan',
                            $record->isOverdue() || $record->status === 'terlambat' => 'Terlambat',
                            default => 'Dipinjam',
                        };
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'Buku Hilang', 'Terlambat' => 'danger',
                        'Booking Masuk' => 'info',
                        'Dibatalkan' => 'gray',
                        'Dikembalikan' => 'success',
                        default => 'warning',
                    })
                    ->icon(fn (string $state): string => match ($state) {
                        'Buku Hilang' => 'heroicon-m-x-circle',
                        'Booking Masuk' => 'heroicon-m-ticket',
                        'Dibatalkan' => 'heroicon-m-no-symbol',
                        'Dikembalikan' => 'heroicon-m-check-circle',
                        'Terlambat' => 'heroicon-m-exclamation-triangle',
                        default => 'heroicon-m-clock',
                    })
                    ->description(fn (Loan $record): ?string => $record->is_lost ? 'Keterangan: '.$record->getLostCompensationLabel() : null)
                    ->sortable(),

                Tables\Columns\TextColumn::make('fine_amount')
                    ->label('Denda')
                    ->state(function (Loan $record): string {
                        if ($record->is_lost && $record->lost_compensation_type === Loan::LOST_COMPENSATION_REPLACE_BOOK && (int) $record->fine_amount === 0) {
                            return 'Diganti Buku';
                        }

                        return 'Rp '.number_format((int) ($record->fine_amount ?? 0), 0, ',', '.');
                    })
                    ->description(function (Loan $record): ?string {
                        $late = $record->getEffectiveLateFineAmount();
                        $lost = $record->getEffectiveLostFineAmount();

                        if ($record->is_lost && $record->lost_compensation_type === Loan::LOST_COMPENSATION_REPLACE_BOOK) {
                            return $late > 0
                                ? 'Telat: Rp '.number_format($late, 0, ',', '.').' • Ganti Buku (+1 stok)'
                                : 'Ganti Buku (+1 stok)';
                        }

                        if ($late > 0 && $lost > 0) {
                            return 'Telat: Rp '.number_format($late, 0, ',', '.').' • Ganti buku: Rp '.number_format($lost, 0, ',', '.');
                        }

                        if ($lost > 0) {
                            return 'Denda Ganti Buku';
                        }

                        if ($late > 0) {
                            return 'Denda Keterlambatan';
                        }

                        return null;
                    })
                    ->color(fn (Loan $record): string => match (true) {
                        (int) ($record->fine_amount ?? 0) > 0 => 'danger',
                        $record->is_lost && $record->lost_compensation_type === Loan::LOST_COMPENSATION_REPLACE_BOOK => 'info',
                        default => 'gray',
                    })
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Filter Status')
                    ->options([
                        'booked' => 'Booking Masuk',
                        'dipinjam' => 'Dipinjam',
                        'dikembalikan' => 'Dikembalikan',
                        'terlambat' => 'Terlambat',
                        'dibatalkan' => 'Dibatalkan',
                    ]),

                Tables\Filters\SelectFilter::make('peringatan_wa')
                    ->label('Filter Pengingat WA')
                    ->options([
                        'jatuh_tempo_hari_ini' => 'Jatuh Tempo Hari Ini (Hari-H)',
                        'sudah_terlambat' => 'Sudah Lewat Jatuh Tempo (Terlambat)',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;
                        if (! $value) {
                            return $query;
                        }

                        $activeIds = Loan::with('book')
                            ->whereIn('status', ['dipinjam', 'terlambat'])
                            ->where('is_lost', false)
                            ->get()
                            ->filter(function (Loan $loan) use ($value): bool {
                                return match ($value) {
                                    'jatuh_tempo_hari_ini' => $loan->isDueToday(),
                                    'sudah_terlambat' => $loan->isOverdue(),
                                    default => false,
                                };
                            })
                            ->pluck('id');

                        return $query->whereIn('id', $activeIds);
                    }),

                Tables\Filters\SelectFilter::make('periode_denda')
                    ->label('Laporan Keuangan Denda')
                    ->options([
                        'hari_ini' => 'Denda Hari Ini ('.now()->format('d M Y').')',
                        'minggu_ini' => 'Denda Minggu Ini',
                        'bulan_ini' => 'Denda Bulan Ini ('.now()->locale('id')->translatedFormat('F Y').')',
                        'tahun_ini' => 'Denda Tahun Ini ('.now()->year.')',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['value'] ?? null) {
                            'hari_ini' => $query->where('fine_amount', '>', 0)
                                ->whereDate('tanggal_kembali', today()),
                            'minggu_ini' => $query->where('fine_amount', '>', 0)
                                ->whereBetween('tanggal_kembali', [now()->startOfWeek(), now()->endOfWeek()]),
                            'bulan_ini' => $query->where('fine_amount', '>', 0)
                                ->whereMonth('tanggal_kembali', now()->month)
                                ->whereYear('tanggal_kembali', now()->year),
                            'tahun_ini' => $query->where('fine_amount', '>', 0)
                                ->whereYear('tanggal_kembali', now()->year),
                            default => $query,
                        };
                    }),

                Tables\Filters\TernaryFilter::make('is_lost')
                    ->label('Status Kehilangan')
                    ->placeholder('Semua')
                    ->trueLabel('Hanya Buku Hilang')
                    ->falseLabel('Buku Tidak Hilang'),
            ])
            ->actions([
                // 1. Tombol Konfirmasi Buku Diambil (Untuk Kode Booking dari Web)
                Tables\Actions\Action::make('konfirmasiAmbil')
                    ->label('Konfirmasi Buku Diambil')
                    ->icon('heroicon-o-check-badge')
                    ->color('info')
                    ->visible(fn (Loan $record): bool => $record->status === 'booked' && ! $record->isBookingExpired())
                    ->form([
                        Forms\Components\Select::make('card_type')
                            ->label('Jenis Kartu Identitas yang Dijaminkan')
                            ->options([
                                'KTM' => 'KTM (Kartu Tanda Mahasiswa)',
                                'Kartu Perpustakaan' => 'Kartu Perpustakaan',
                                'Kartu Asuransi' => 'Kartu Asuransi',
                            ])
                            ->default(fn (Loan $record): string => $record->card_type ?: 'KTM')
                            ->required(),
                    ])
                    ->modalHeading(fn (Loan $record): string => "Konfirmasi Buku Diambil ({$record->booking_code})")
                    ->modalDescription(fn (Loan $record): string => "Pilih kartu identitas yang dijaminkan oleh {$record->anggota?->nama} (NIM: {$record->member_nim} • Kelas: ".($record->anggota?->kelas ?? '-').'). Status akan langsung berubah menjadi Dipinjam (stok sudah dipesan saat booking).')
                    ->modalSubmitActionLabel('Ya, Buku Diambil')
                    ->action(function (Loan $record, array $data): void {
                        if (! $record->book) {
                            Notification::make()
                                ->title('Data Buku Tidak Ditemukan')
                                ->body('Tidak dapat memproses pengambilan karena data buku tidak ditemukan.')
                                ->danger()
                                ->send();

                            return;
                        }

                        $record->update([
                            'card_type' => $data['card_type'] ?? $record->card_type ?? 'KTM',
                            'status' => 'dipinjam',
                            'tanggal_pinjam' => today()->toDateString(),
                        ]);

                        Notification::make()
                            ->title('Buku Berhasil Diserahkan')
                            ->body("Kode {$record->booking_code} statusnya berubah menjadi Dipinjam (Jaminan: {$record->card_type}). Jatuh tempo: {$record->jatuh_tempo?->locale('id')->translatedFormat('d M Y')}.")
                            ->success()
                            ->send();
                    }),

                // 2. Tombol Batalkan Booking
                Tables\Actions\Action::make('batalkanBooking')
                    ->label('Batalkan')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (Loan $record): bool => $record->status === 'booked')
                    ->requiresConfirmation()
                    ->modalHeading(fn (Loan $record): string => "Batalkan Booking ({$record->booking_code})?")
                    ->modalDescription(fn (Loan $record): string => "Booking buku '{$record->book?->judul}' atas nama {$record->anggota?->nama} (NIM: {$record->member_nim}) akan dibatalkan dan stok buku tetap utuh.")
                    ->modalSubmitActionLabel('Ya, Batalkan Booking')
                    ->action(function (Loan $record): void {
                        $record->update([
                            'status' => 'dibatalkan',
                        ]);

                        Notification::make()
                            ->title('Booking Dibatalkan')
                            ->body("Kode booking {$record->booking_code} telah dibatalkan.")
                            ->warning()
                            ->send();
                    }),

                // 3. Tombol Kirim Pengingat WhatsApp (Hari-H & Terlambat)
                Tables\Actions\Action::make('ingatkanWa')
                    ->label(function (Loan $record): string {
                        if ($record->isOverdue()) {
                            return 'Kirim Pengingat (Terlambat)';
                        }
                        if ($record->isDueToday()) {
                            return 'Kirim Pengingat (Hari-H)';
                        }

                        return 'Kirim Pengingat';
                    })
                    ->icon('heroicon-o-chat-bubble-left-ellipsis')
                    ->color(function (Loan $record): string {
                        if ($record->isOverdue()) {
                            return 'danger';
                        }
                        if ($record->isDueToday()) {
                            return 'warning';
                        }

                        return 'success';
                    })
                    ->visible(fn (Loan $record): bool => in_array($record->status, ['dipinjam', 'terlambat']) && ! $record->is_lost && filled($record->getWhatsAppReminderUrl()))
                    ->url(fn (Loan $record): string => (string) $record->getWhatsAppReminderUrl())
                    ->openUrlInNewTab(),

                // 4. Tombol Perpanjang (+7 atau +14 Hari Kerja sesuai durasi awal)
                Tables\Actions\Action::make('perpanjangPinjam')
                    ->label('Perpanjang')
                    ->icon('heroicon-o-calendar-days')
                    ->color('warning')
                    ->visible(fn (Loan $record): bool => $record->status === 'dipinjam' && ! $record->isOverdue() && ! $record->is_extended && ! $record->is_lost)
                    ->requiresConfirmation()
                    ->modalHeading(fn (Loan $record): string => "Perpanjang Masa Peminjaman (+{$record->getExtensionDurationWeekdays()} Hari Kerja)")
                    ->modalDescription(fn (Loan $record): string => "Perpanjang peminjaman buku '{$record->book?->judul}' untuk {$record->anggota?->nama} selama {$record->getExtensionDurationWeekdays()} hari kerja tambahan (sesuai durasi pinjam awal)?")
                    ->modalSubmitActionLabel('Perpanjang Sekarang')
                    ->action(function (Loan $record): void {
                        $extensionDays = $record->getExtensionDurationWeekdays();

                        $record->update([
                            'is_extended' => true,
                        ]);

                        Notification::make()
                            ->title("Masa Pinjam Diperpanjang (+{$extensionDays} Hari Kerja)")
                            ->body("Tenggat waktu baru: {$record->fresh(['book.category'])?->jatuh_tempo?->locale('id')->translatedFormat('l, d F Y')}.")
                            ->success()
                            ->send();
                    }),

                // 5. Tombol Konfirmasi Pengembalian
                Tables\Actions\Action::make('kembalikanBuku')
                    ->label('Konfirmasi Pengembalian')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('success')
                    ->visible(fn (Loan $record): bool => in_array($record->status, ['dipinjam', 'terlambat']) && ! $record->is_lost)
                    ->form([
                        Forms\Components\Placeholder::make('detail_transaksi')
                            ->label('Detail Peminjaman')
                            ->content(function (Loan $record): HtmlString {
                                $book = $record->book;
                                $due = $record->jatuh_tempo;
                                $overdueDays = $record->calculateOverdueWeekdays(today());
                                $lateFine = $record->calculateLateFine(today());
                                $kelas = e($record->anggota?->kelas ?? '-');
                                $noHp = e($record->anggota?->no_hp ?? '-');
                                $kategori = e(static::getBookCategoryLabel($book));

                                $overdueHtml = $overdueDays > 0
                                    ? "<span class='text-danger-600 dark:text-danger-400 font-bold'>Terlambat {$overdueDays} hari kerja (Denda: Rp ".number_format($lateFine, 0, ',', '.').')</span>'
                                    : "<span class='text-success-600 dark:text-success-400 font-semibold'>Tepat Waktu (Tidak ada denda terlambat)</span>";

                                return new HtmlString("
                                    <div class='p-3.5 bg-gray-50 dark:bg-white/5 rounded-xl text-sm space-y-1.5 ring-1 ring-gray-950/10 dark:ring-white/10 text-gray-900 dark:text-gray-100'>
                                        <div><strong class='text-gray-600 dark:text-gray-400'>Kode Transaksi:</strong> {$record->booking_code}</div>
                                        <div><strong class='text-gray-600 dark:text-gray-400'>Peminjam:</strong> {$record->anggota?->nama} (NIM: {$record->member_nim})</div>
                                        <div><strong class='text-gray-600 dark:text-gray-400'>Kelas & No. HP:</strong> {$kelas} &bull; {$noHp}</div>
                                        <div><strong class='text-gray-600 dark:text-gray-400'>Jaminan Kartu:</strong> {$record->card_type}</div>
                                        <div><strong class='text-gray-600 dark:text-gray-400'>Koleksi:</strong> {$book?->judul} <span class='text-xs px-2 py-0.5 rounded-md bg-primary-50 text-primary-700 dark:bg-primary-950 dark:text-primary-300 ring-1 ring-primary-600/20'>{$kategori}</span></div>
                                        <div><strong class='text-gray-600 dark:text-gray-400'>Tgl Pinjam:</strong> ".($record->tanggal_pinjam?->format('d M Y') ?? '-')." &bull; <strong class='text-gray-600 dark:text-gray-400'>Jatuh Tempo:</strong> ".($due?->format('d M Y') ?? '-')."</div>
                                        <div><strong class='text-gray-600 dark:text-gray-400'>Status Keterlambatan:</strong> {$overdueHtml}</div>
                                    </div>
                                ");
                            }),

                        Forms\Components\Checkbox::make('is_lost')
                            ->label('Buku Hilang / Dihilangkan oleh Peminjam')
                            ->helperText(fn (Loan $record): string => $record->book?->collection_type === 'umum'
                                ? 'Jika dicentang, pilih apakah peminjam mengganti buku yang sama (stok bertambah) atau membayar denda seharga buku.'
                                : 'Jika dicentang, denda kehilangan koleksi ditetapkan flat Rp 200.000 dan stok buku TIDAK bertambah.')
                            ->live()
                            ->afterStateUpdated(function (Forms\Set $set, bool $state, Loan $record): void {
                                $lateFine = $record->calculateLateFine(today());
                                $set('late_fine_amount', $lateFine);

                                if ($state) {
                                    if ($record->book?->collection_type === 'umum') {
                                        $set('lost_compensation_type', null);
                                        $set('lost_fine_amount', 0);
                                    } else {
                                        $set('lost_compensation_type', Loan::LOST_COMPENSATION_PAY_FINE);
                                        $set('lost_fine_amount', $record->calculateLostFine());
                                    }
                                } else {
                                    $set('lost_compensation_type', null);
                                    $set('lost_fine_amount', 0);
                                }
                            }),

                        Forms\Components\Radio::make('lost_compensation_type')
                            ->label('Pilihan Penggantian Buku Hilang (Khusus Buku Umum)')
                            ->options([
                                Loan::LOST_COMPENSATION_REPLACE_BOOK => 'Ganti Buku (Ganti fisik buku yang sama — stok bertambah +1)',
                                Loan::LOST_COMPENSATION_PAY_FINE => 'Bayar Denda Seharga Buku (Uang tunai — stok tidak bertambah)',
                            ])
                            ->live()
                            ->afterStateUpdated(function (Forms\Set $set, ?string $state): void {
                                if ($state !== Loan::LOST_COMPENSATION_PAY_FINE) {
                                    $set('lost_fine_amount', 0);
                                }
                            })
                            ->visible(fn (Forms\Get $get, Loan $record): bool => (bool) $get('is_lost') && $record->book?->collection_type === 'umum')
                            ->required(fn (Forms\Get $get, Loan $record): bool => (bool) $get('is_lost') && $record->book?->collection_type === 'umum'),

                        Forms\Components\TextInput::make('late_fine_amount')
                            ->label('Denda Keterlambatan (Rp)')
                            ->numeric()
                            ->prefix('Rp')
                            ->default(fn (Loan $record): int => $record->calculateLateFine(today()))
                            ->visible(fn (Forms\Get $get, Loan $record): bool => ! $get('is_lost') || $record->calculateLateFine(today()) > 0)
                            ->helperText(function (Loan $record): string {
                                $days = $record->calculateOverdueWeekdays(today());
                                $rate = $record->getEffectiveLateFineRate();
                                $rateFormatted = number_format($rate, 0, ',', '.');

                                return "Denda keterlambatan terpisah dari denda ganti buku: {$days} hari kerja x Rp {$rateFormatted}/hari.";
                            })
                            ->required(fn (Forms\Get $get, Loan $record): bool => ! $get('is_lost') || $record->calculateLateFine(today()) > 0),

                        Forms\Components\TextInput::make('lost_fine_amount')
                            ->label(fn (Loan $record): string => $record->book?->collection_type === 'umum'
                                ? 'Denda Ganti Buku / Harga Buku (Rp)'
                                : 'Denda Kehilangan Koleksi (Rp)')
                            ->numeric()
                            ->prefix('Rp')
                            ->default(fn (Loan $record): int => $record->calculateLostFine())
                            ->minValue(fn (Loan $record): int => $record->book?->collection_type === 'umum' ? 1 : 0)
                            ->visible(fn (Forms\Get $get, Loan $record): bool => (bool) $get('is_lost') && ($record->book?->collection_type !== 'umum' || $get('lost_compensation_type') === Loan::LOST_COMPENSATION_PAY_FINE))
                            ->required(fn (Forms\Get $get, Loan $record): bool => (bool) $get('is_lost') && ($record->book?->collection_type !== 'umum' || $get('lost_compensation_type') === Loan::LOST_COMPENSATION_PAY_FINE))
                            ->helperText(fn (Loan $record): string => $record->book?->collection_type === 'umum'
                                ? 'Masukkan nominal uang pengganti seharga buku yang dihilangkan.'
                                : 'Denda kehilangan TA/Skripsi/PKL ditetapkan flat Rp '.number_format($record->calculateLostFine(), 0, ',', '.').'.')
                            ->validationMessages([
                                'min' => 'Masukkan nominal harga buku lebih dari Rp 0.',
                            ]),

                        Forms\Components\Placeholder::make('info_ganti_buku_umum')
                            ->hiddenLabel()
                            ->visible(fn (Forms\Get $get, Loan $record): bool => (bool) $get('is_lost') && $record->book?->collection_type === 'umum' && $get('lost_compensation_type') === Loan::LOST_COMPENSATION_REPLACE_BOOK)
                            ->content(new HtmlString("
                                <div class='p-3 rounded-xl bg-success-50 dark:bg-success-950/50 ring-1 ring-success-600/20 dark:ring-success-500/30 text-xs text-success-900 dark:text-success-200'>
                                    <strong>Penggantian Buku Fisik (Ganti Buku):</strong> Peminjam mengganti dengan buku yang sama persis, sehingga tidak ada nominal denda ganti buku dan stok koleksi otomatis bertambah +1.
                                </div>
                            ")),

                        Forms\Components\Placeholder::make('info_kehilangan_umum')
                            ->hiddenLabel()
                            ->visible(fn (Forms\Get $get, Loan $record): bool => (bool) $get('is_lost') && $record->book?->collection_type === 'umum' && $get('lost_compensation_type') === Loan::LOST_COMPENSATION_PAY_FINE)
                            ->content(new HtmlString("
                                <div class='p-3 rounded-xl bg-warning-50 dark:bg-warning-950/50 ring-1 ring-warning-600/20 dark:ring-warning-500/30 text-xs text-warning-900 dark:text-warning-200'>
                                    <strong>Pembayaran Denda Seharga Buku:</strong> Masukkan harga penggantian buku pada kolom <em>Denda Ganti Buku / Harga Buku</em> di atas. Stok buku tidak akan bertambah.
                                </div>
                            ")),
                    ])
                    ->modalHeading('Konfirmasi Pengembalian Buku')
                    ->modalSubmitActionLabel('Selesaikan Pengembalian')
                    ->modalWidth('lg')
                    ->action(function (Loan $record, array $data): void {
                        $isLost = (bool) ($data['is_lost'] ?? false);
                        $isUmum = $record->book?->collection_type === 'umum';
                        $compensationType = $isLost
                            ? ($isUmum ? ($data['lost_compensation_type'] ?? Loan::LOST_COMPENSATION_PAY_FINE) : Loan::LOST_COMPENSATION_PAY_FINE)
                            : null;

                        $lateFine = (int) ($data['late_fine_amount'] ?? ($isLost ? $record->calculateLateFine(today()) : 0));
                        $lostFine = ($isLost && $compensationType === Loan::LOST_COMPENSATION_PAY_FINE)
                            ? (int) ($data['lost_fine_amount'] ?? $record->calculateLostFine())
                            : 0;
                        $totalFine = $lateFine + $lostFine;

                        $record->update([
                            'status' => 'dikembalikan',
                            'tanggal_kembali' => now()->toDateString(),
                            'is_lost' => $isLost,
                            'lost_compensation_type' => $compensationType,
                            'late_fine_amount' => $lateFine,
                            'lost_fine_amount' => $lostFine,
                            'fine_amount' => $totalFine,
                        ]);

                        if ($isLost && $compensationType === Loan::LOST_COMPENSATION_REPLACE_BOOK) {
                            $statusMsg = 'Buku ditandai hilang dengan keterangan Ganti Buku (stok bertambah 1).';
                            if ($lateFine > 0) {
                                $statusMsg .= ' Denda keterlambatan: Rp '.number_format($lateFine, 0, ',', '.').'.';
                            }
                        } elseif ($isLost) {
                            $statusMsg = 'Buku ditandai hilang dengan Denda Ganti Buku sebesar Rp '.number_format($lostFine, 0, ',', '.').' (stok tidak ditambah).';
                            if ($lateFine > 0) {
                                $statusMsg .= ' Denda keterlambatan: Rp '.number_format($lateFine, 0, ',', '.').'.';
                            }
                        } else {
                            $statusMsg = 'Buku berhasil dikembalikan ke koleksi (stok bertambah 1). Denda keterlambatan: Rp '.number_format($lateFine, 0, ',', '.').'.';
                        }

                        Notification::make()
                            ->title('Pengembalian Berhasil Diproses')
                            ->body($statusMsg)
                            ->success()
                            ->send();
                    }),

                Tables\Actions\EditAction::make()
                    ->label('Ubah'),

                // 6. Tombol Hapus (Hanya muncul jika status adalah 'dibatalkan')
                Tables\Actions\DeleteAction::make()
                    ->label('Hapus')
                    ->modalHeading(fn (Loan $record): string => "Hapus Riwayat Dibatalkan ({$record->booking_code})")
                    ->modalDescription('Apakah Anda yakin ingin menghapus riwayat transaksi yang dibatalkan ini secara permanen?')
                    ->visible(fn (Loan $record): bool => $record->status === 'dibatalkan'),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make()
                        ->label('Hapus yang Dibatalkan')
                        ->modalHeading('Hapus Transaksi Dibatalkan')
                        ->modalDescription('Hanya transaksi berstatus Dibatalkan yang akan dihapus. Transaksi dengan status lain akan dilewati otomatis.')
                        ->action(function (Collection $records): void {
                            $deletedCount = 0;

                            $records
                                ->filter(fn (Loan $record): bool => $record->status === 'dibatalkan')
                                ->each(function (Loan $record) use (&$deletedCount): void {
                                    if ($record->delete()) {
                                        $deletedCount++;
                                    }
                                });

                            Notification::make()
                                ->title("{$deletedCount} transaksi dibatalkan berhasil dihapus")
                                ->success()
                                ->send();
                        }),
                ]),
            ]);
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof Loan && $record->status === 'dibatalkan';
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
            'index' => Pages\ListLoans::route('/'),
            'create' => Pages\CreateLoan::route('/create'),
            'edit' => Pages\EditLoan::route('/{record}/edit'),
        ];
    }
}
