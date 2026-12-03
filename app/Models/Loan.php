<?php

namespace App\Models;

use Database\Factories\LoanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class Loan extends Model
{
    /** @use HasFactory<LoanFactory> */
    use HasFactory;

    public const LOST_COMPENSATION_REPLACE_BOOK = 'replace_book';

    public const LOST_COMPENSATION_PAY_FINE = 'pay_fine';

    protected $fillable = [
        'booking_code',
        'book_id',
        'anggota_id',
        'member_id',
        'member_nim',
        'card_type',
        'tanggal_pinjam',
        'tanggal_kembali',
        'status',
        'is_extended',
        'fine_amount',
        'late_fine_amount',
        'lost_fine_amount',
        'late_fine_rate',
        'lost_fine_rate',
        'is_lost',
        'lost_compensation_type',
    ];

    protected $casts = [
        'tanggal_pinjam' => 'date',
        'tanggal_kembali' => 'date',
        'is_extended' => 'boolean',
        'fine_amount' => 'integer',
        'late_fine_amount' => 'integer',
        'lost_fine_amount' => 'integer',
        'late_fine_rate' => 'integer',
        'lost_fine_rate' => 'integer',
        'is_lost' => 'boolean',
    ];

    protected static function booted(): void
    {
        // Generate satu format & satu urutan kode otomatis (AKT-0001, AKT-0002, dst.)
        // Berlaku sama baik saat booking dari portal User maupun input langsung di Admin
        static::creating(function (Loan $loan): void {
            if (empty($loan->booking_code)) {
                $loan->booking_code = static::generateNextSequentialCode();
            }

            if (empty($loan->tanggal_pinjam)) {
                $loan->tanggal_pinjam = now()->toDateString();
            }

            if ($loan->book_id) {
                $book = $loan->book ?? Book::with('category')->find($loan->book_id);
                if ($book) {
                    if ($loan->late_fine_rate === null) {
                        $loan->late_fine_rate = $book->getDendaPerHari();
                    }

                    if ($loan->lost_fine_rate === null) {
                        $loan->lost_fine_rate = in_array($book->collection_type, ['ta_skripsi', 'proposal_laporan_pkl'])
                            ? LibrarySetting::getLostFineTaPkl()
                            : 0;
                    }
                }
            }
        });

        static::saving(function (Loan $loan): void {
            if ($loan->anggota_id) {
                $anggota = $loan->anggota ?? Anggota::find($loan->anggota_id);
                if ($anggota && empty($loan->member_nim)) {
                    $loan->member_nim = $anggota->nim_no_anggota;
                }
            }

            // Pastikan status aktif ('dipinjam' / 'terlambat') selalu konsisten dengan tanggal jatuh tempo
            if (in_array($loan->status, ['dipinjam', 'terlambat']) && ! $loan->is_lost && $loan->tanggal_pinjam) {
                $dueStart = Carbon::parse($loan->tanggal_pinjam)
                    ->addWeekdays($loan->getTotalDurationWeekdays())
                    ->startOfDay();

                if (today()->gt($dueStart)) {
                    $loan->status = 'terlambat';
                } else {
                    $loan->status = 'dipinjam';
                }
            }

            // Sinkronisasi jenis penggantian buku hilang dan rincian denda
            $breakdownExplicitlyChanged = $loan->isDirty('late_fine_amount') || $loan->isDirty('lost_fine_amount');

            if (! $breakdownExplicitlyChanged && $loan->isDirty('fine_amount') && (int) $loan->late_fine_amount === 0 && (int) $loan->lost_fine_amount === 0) {
                if ($loan->is_lost && $loan->lost_compensation_type !== self::LOST_COMPENSATION_REPLACE_BOOK) {
                    $loan->lost_fine_amount = max(0, (int) $loan->fine_amount);
                } elseif (! $loan->is_lost) {
                    $loan->late_fine_amount = max(0, (int) $loan->fine_amount);
                }
            }

            if ($loan->status === 'dibatalkan') {
                $loan->is_lost = false;
                $loan->lost_compensation_type = null;
                $loan->late_fine_amount = 0;
                $loan->lost_fine_amount = 0;
                $loan->fine_amount = 0;
            } elseif (! $loan->is_lost) {
                $loan->lost_compensation_type = null;
                $loan->lost_fine_amount = 0;
            } elseif ($loan->lost_compensation_type === self::LOST_COMPENSATION_REPLACE_BOOK) {
                $loan->lost_fine_amount = 0;
            }

            $loan->late_fine_amount = max(0, (int) $loan->late_fine_amount);
            $loan->lost_fine_amount = max(0, (int) $loan->lost_fine_amount);
            $loan->fine_amount = $loan->late_fine_amount + $loan->lost_fine_amount;
        });

        // 1. Saat transaksi baru dibuat: stok berkurang saat status 'booked', 'dipinjam', atau 'terlambat'
        static::created(function (Loan $loan): void {
            if (in_array($loan->status, ['booked', 'dipinjam', 'terlambat'])) {
                if ($loan->book && $loan->book->stok > 0) {
                    $loan->book->decrement('stok');
                }
            }
        });

        // 2. Saat status peminjaman diubah atau buku diganti
        static::updating(function (Loan $loan): void {
            $originalStatus = $loan->getOriginal('status');
            $newStatus = $loan->status;

            $wasBorrowed = in_array($originalStatus, ['dipinjam', 'terlambat']);
            $nowReturned = $newStatus === 'dikembalikan';

            $wasReservedOrBorrowed = in_array($originalStatus, ['booked', 'dipinjam', 'terlambat']);
            $nowReservedOrBorrowed = in_array($newStatus, ['booked', 'dipinjam', 'terlambat']);

            $wasLostWithoutReplace = $originalStatus === 'dikembalikan'
                && (bool) $loan->getOriginal('is_lost')
                && $loan->getOriginal('lost_compensation_type') !== self::LOST_COMPENSATION_REPLACE_BOOK;
            $nowLostWithoutReplace = $nowReturned
                && (bool) $loan->is_lost
                && $loan->lost_compensation_type !== self::LOST_COMPENSATION_REPLACE_BOOK;

            $wasStockOut = $wasReservedOrBorrowed || $wasLostWithoutReplace;
            $nowStockOut = $nowReservedOrBorrowed || $nowLostWithoutReplace;

            if ($wasBorrowed && $nowReturned) {
                if (empty($loan->tanggal_kembali)) {
                    $loan->tanggal_kembali = now()->toDateString();
                }

                if (empty($loan->fine_amount) && empty($loan->late_fine_amount) && empty($loan->lost_fine_amount)) {
                    if ($loan->is_lost) {
                        if ($loan->lost_compensation_type !== self::LOST_COMPENSATION_REPLACE_BOOK) {
                            $loan->lost_fine_amount = $loan->calculateLostFine();
                            $loan->fine_amount = $loan->lost_fine_amount;
                        }
                    } else {
                        $loan->late_fine_amount = $loan->calculateLateFine(Carbon::parse($loan->tanggal_kembali));
                        $loan->fine_amount = $loan->late_fine_amount;
                    }
                }
            }

            if ($loan->isDirty('book_id')) {
                $oldBookId = $loan->getOriginal('book_id');
                if ($wasStockOut && $oldBookId) {
                    Book::find($oldBookId)?->increment('stok');
                }
                if ($nowStockOut && $loan->book && $loan->book->stok > 0) {
                    $loan->book->decrement('stok');
                }
            } elseif ($wasStockOut && ! $nowStockOut) {
                // Dikembalikan normal, diganti buku fisik, dibatalkan, atau kembali ke booked
                $loan->book?->increment('stok');
            } elseif (! $wasStockOut && $nowStockOut) {
                if ($loan->book && $loan->book->stok > 0) {
                    $loan->book->decrement('stok');
                }
            }
        });

        // 3. Pengaman: hanya izinkan penghapusan jika status transaksi adalah 'dibatalkan'
        static::deleting(function (Loan $loan): bool {
            return $loan->status === 'dibatalkan';
        });

        // 4. Jika data peminjaman/booking aktif dihapus: kembalikan stok buku jika tidak hilang
        static::deleted(function (Loan $loan): void {
            if (in_array($loan->status, ['booked', 'dipinjam', 'terlambat']) && ! $loan->is_lost) {
                $loan->book?->increment('stok');
            }
        });
    }

    /**
     * Batalkan booking yang melewati batas 1x24 jam melalui model update agar stok otomatis kembali.
     */
    public static function expireStaleBookings(?int $bookId = null, ?int $anggotaId = null, ?string $memberNim = null): int
    {
        $query = static::with('book')
            ->where('status', 'booked')
            ->where('created_at', '<', now()->subHours(24));

        if ($bookId !== null) {
            $query->where('book_id', $bookId);
        }

        if ($anggotaId !== null || $memberNim !== null) {
            $query->where(function ($q) use ($anggotaId, $memberNim): void {
                if ($anggotaId !== null) {
                    $q->where('anggota_id', $anggotaId);
                }
                if ($memberNim !== null) {
                    $anggotaId !== null
                        ? $q->orWhere('member_nim', $memberNim)
                        : $q->where('member_nim', $memberNim);
                }
            });
        }

        $expiredLoans = $query->get();
        foreach ($expiredLoans as $loan) {
            $loan->update(['status' => 'dibatalkan']);
        }

        return $expiredLoans->count();
    }

    /**
     * Menghasilkan nomor urut transaksi & booking yang selalu berurutan (AKT-0001, AKT-0002, dst.)
     * dari kode tertinggi yang ada, saling terhubung antara transaksi Admin dan booking User.
     */
    public static function generateNextSequentialCode(): string
    {
        $maxCodeNumber = 0;

        $existingCodes = static::whereNotNull('booking_code')
            ->pluck('booking_code');

        foreach ($existingCodes as $code) {
            if (preg_match('/^AKT-(\d+)$/i', (string) $code, $matches)) {
                $num = (int) $matches[1];
                if ($num > $maxCodeNumber) {
                    $maxCodeNumber = $num;
                }
            }
        }

        $nextNumber = $maxCodeNumber + 1;

        do {
            $candidate = 'AKT-'.str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
            $nextNumber++;
        } while (static::where('booking_code', $candidate)->exists());

        return $candidate;
    }

    public function getJaminanAttribute(): ?string
    {
        return $this->card_type;
    }

    public function setJaminanAttribute(?string $value): void
    {
        $this->attributes['card_type'] = $value;
    }

    /**
     * Durasi pinjam standar (hari kerja) sesuai jenis koleksi buku:
     * - TA / Skripsi: 14 hari kerja
     * - Non-TA / Skripsi, Proposal & Laporan PKL: 7 hari kerja
     */
    public function getBaseDurationWeekdays(?Book $book = null): int
    {
        if (! $book) {
            if ($this->relationLoaded('book') && $this->book && (int) $this->book->id === (int) $this->book_id) {
                $book = $this->book;
            } elseif ($this->book_id) {
                $book = Book::with('category')->find($this->book_id);
            }
        }

        return $book?->getLoanDurationWeekdays()
            ?? (($book?->collection_type === 'ta_skripsi') ? 14 : 7);
    }

    /**
     * Durasi tambahan perpanjangan (hari kerja): sama dengan durasi pinjam awalnya (7 atau 14 hari kerja).
     */
    public function getExtensionDurationWeekdays(?Book $book = null): int
    {
        return $this->getBaseDurationWeekdays($book);
    }

    /**
     * Total durasi pinjam (hari kerja) termasuk perpanjangan bila aktif.
     */
    public function getTotalDurationWeekdays(?Book $book = null): int
    {
        $baseDuration = $this->getBaseDurationWeekdays($book);

        return $baseDuration + ($this->is_extended ? $this->getExtensionDurationWeekdays($book) : 0);
    }

    /**
     * Hitung tanggal jatuh tempo otomatis:
     * - TA / Skripsi: 14 hari kerja (+14 hari kerja jika diperpanjang)
     * - Non-TA / Skripsi, Proposal TA/PKL & Laporan PKL: 7 hari kerja (+7 hari kerja jika diperpanjang)
     */
    public function getJatuhTempoAttribute(): ?Carbon
    {
        if (! $this->tanggal_pinjam) {
            return null;
        }

        return $this->tanggal_pinjam->copy()->addWeekdays($this->getTotalDurationWeekdays());
    }

    public function calculateOverdueDays(?Carbon $returnDate = null): int
    {
        if (in_array($this->status, ['booked', 'dibatalkan'])) {
            return 0;
        }

        $due = $this->jatuh_tempo;
        if (! $due) {
            return 0;
        }

        $end = ($returnDate ?? $this->tanggal_kembali ?? today())->copy()->startOfDay();
        $dueStart = $due->copy()->startOfDay();

        if ($end->lte($dueStart)) {
            return 0;
        }

        return abs((int) $dueStart->diffInDays($end));
    }

    public function calculateOverdueWeekdays(?Carbon $returnDate = null): int
    {
        if (in_array($this->status, ['booked', 'dibatalkan'])) {
            return 0;
        }

        $due = $this->jatuh_tempo;
        if (! $due) {
            return 0;
        }

        $end = ($returnDate ?? $this->tanggal_kembali ?? today())->copy()->startOfDay();
        $dueStart = $due->copy()->startOfDay();

        if ($end->lte($dueStart)) {
            return 0;
        }

        $overdueWeekdays = 0;
        $current = $dueStart->copy()->addDay();
        while ($current->lte($end)) {
            if ($current->isWeekday()) {
                $overdueWeekdays++;
            }
            $current->addDay();
        }

        return $overdueWeekdays;
    }

    public function wasReturnedLate(): bool
    {
        return $this->calculateOverdueWeekdays() > 0;
    }

    /**
     * Tarif denda keterlambatan per hari kerja yang berlaku untuk transaksi ini.
     * Memakai snapshot tarif saat peminjaman dibuat (jika ada), atau tarif terkini dari LibrarySetting.
     */
    public function getEffectiveLateFineRate(): int
    {
        if ($this->late_fine_rate !== null) {
            return (int) $this->late_fine_rate;
        }

        return $this->book?->getDendaPerHari() ?? LibrarySetting::getLateFineUmum();
    }

    /**
     * Denda keterlambatan per hari kerja sesuai tarif transaksi / LibrarySetting.
     */
    public function calculateLateFine(?Carbon $returnDate = null): int
    {
        $rate = $this->getEffectiveLateFineRate();

        $weekdays = $this->calculateOverdueWeekdays($returnDate);
        if ($weekdays > 0) {
            return $weekdays * $rate;
        }

        if ($this->isOverdue()) {
            $days = $this->calculateOverdueDays($returnDate);
            if ($days > 0) {
                return $days * $rate;
            }
        }

        return 0;
    }

    /**
     * Denda kehilangan:
     * - TA / Skripsi & Proposal/Laporan PKL: flat sesuai snapshot / LibrarySetting
     * - Non-TA / Skripsi: Mengganti buku yang sama atau seharga buku yang dihilangkan (diinput manual oleh admin)
     */
    public function calculateLostFine(): int
    {
        if (in_array($this->book?->collection_type, ['ta_skripsi', 'proposal_laporan_pkl'])) {
            return $this->lost_fine_rate !== null
                ? (int) $this->lost_fine_rate
                : LibrarySetting::getLostFineTaPkl();
        }

        return 0;
    }

    /**
     * Apakah pengembalian ini menambah kembali stok buku (kembali normal atau ganti buku fisik).
     */
    public function restoresBookStock(): bool
    {
        return ! $this->is_lost || $this->lost_compensation_type === self::LOST_COMPENSATION_REPLACE_BOOK;
    }

    /**
     * Nominal efektif denda keterlambatan (terpisah dari denda ganti buku).
     */
    public function getEffectiveLateFineAmount(): int
    {
        if ((int) $this->late_fine_amount > 0) {
            return (int) $this->late_fine_amount;
        }

        if (! $this->is_lost && (int) $this->fine_amount > 0) {
            return (int) $this->fine_amount;
        }

        return 0;
    }

    /**
     * Nominal efektif denda ganti buku / kehilangan (terpisah dari denda keterlambatan).
     */
    public function getEffectiveLostFineAmount(): int
    {
        if ($this->is_lost && $this->lost_compensation_type === self::LOST_COMPENSATION_REPLACE_BOOK) {
            return 0;
        }

        if ((int) $this->lost_fine_amount > 0) {
            return (int) $this->lost_fine_amount;
        }

        if ($this->is_lost && (int) $this->late_fine_amount === 0 && (int) $this->fine_amount > 0) {
            return (int) $this->fine_amount;
        }

        return 0;
    }

    /**
     * Label singkat metode penyelesaian kehilangan buku: Ganti Buku vs Denda.
     */
    public function getLostCompensationLabel(): string
    {
        if (! $this->is_lost) {
            return $this->getEffectiveLateFineAmount() > 0 ? 'Denda Keterlambatan' : '-';
        }

        return $this->lost_compensation_type === self::LOST_COMPENSATION_REPLACE_BOOK
            ? 'Ganti Buku'
            : 'Denda';
    }

    /**
     * Keterangan lengkap denda & penggantian untuk tabel maupun laporan Excel.
     */
    public function getFineDescriptionLabel(): string
    {
        $late = $this->getEffectiveLateFineAmount();
        $lost = $this->getEffectiveLostFineAmount();

        if (! $this->is_lost) {
            return $late > 0 ? 'Denda Keterlambatan Pengembalian' : 'Tidak Ada Denda';
        }

        if ($this->lost_compensation_type === self::LOST_COMPENSATION_REPLACE_BOOK) {
            return ($late > 0 || $this->wasReturnedLate())
                ? 'Terlambat (Denda) & Buku Hilang (Ganti Buku)'
                : 'Buku Hilang (Ganti Buku Fisik)';
        }

        if ($late > 0 && $lost > 0) {
            return 'Denda Keterlambatan & Denda Ganti Buku (Hilang)';
        }

        return 'Denda Ganti Buku (Hilang)';
    }

    /**
     * Cek apakah jatuh tempo peminjaman tepat pada hari ini (Hari-H).
     */
    public function isDueToday(): bool
    {
        if (! in_array($this->status, ['dipinjam', 'terlambat'])) {
            return false;
        }

        $due = $this->jatuh_tempo;

        return $due ? today()->equalTo($due->copy()->startOfDay()) : false;
    }

    /**
     * Cek apakah peminjaman sudah melewati tanggal jatuh tempo (mulai H+1).
     */
    public function isOverdue(): bool
    {
        if (in_array($this->status, ['dikembalikan', 'booked', 'dibatalkan'])) {
            return false;
        }

        $due = $this->jatuh_tempo;

        return $due ? today()->gt($due->copy()->startOfDay()) : false;
    }

    /**
     * Susun URL WhatsApp (wa.me) pengingat jatuh tempo Hari-H atau keterlambatan.
     */
    public function getWhatsAppReminderUrl(): ?string
    {
        $rawPhone = $this->anggota?->no_hp
            ?? $this->anggota?->no_telepon
            ?? $this->anggota?->telepon
            ?? $this->member?->no_telepon
            ?? $this->member?->telepon
            ?? null;

        if (empty($rawPhone)) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', (string) $rawPhone);
        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        if (strlen($digits) < 10) {
            return null;
        }

        $nama = $this->anggota?->nama ?? $this->member?->nama ?? 'Mahasiswa';
        $kode = $this->booking_code ?? '-';
        $judulBuku = $this->book?->judul ?? 'Buku Perpustakaan';
        $jatuhTempo = $this->jatuh_tempo ? $this->jatuh_tempo->locale('id')->translatedFormat('d F Y') : '-';
        $jamTutup = now()->timezone('Asia/Jakarta')->isFriday() ? '14.00 WIB' : '15.30 WIB';

        if ($this->isOverdue()) {
            $hariTelat = max(1, $this->calculateOverdueWeekdays());
            $denda = number_format($this->calculateLateFine(), 0, ',', '.');
            $statusPesan = "*TERLAMBAT {$hariTelat} hari kerja* (Estimasi denda: *Rp {$denda}*). Mohon segera mengembalikan buku ke Perpustakaan Jurusan Akuntansi agar denda tidak terus bertambah.";
        } elseif ($this->isDueToday()) {
            $statusPesan = "*JATUH TEMPO HARI INI ({$jatuhTempo})*. Mohon segera mengembalikan atau memperpanjang peminjaman buku sebelum jam layanan tutup ({$jamTutup}).";
        } else {
            $statusPesan = "Akan jatuh tempo pada *{$jatuhTempo}*. Mohon mengembalikan buku tepat waktu ke Perpustakaan Jurusan Akuntansi.";
        }

        $pesan = "Halo *{$nama}*,\n\n"
            ."Pengingat Sirkulasi *Perpustakaan Jurusan Akuntansi*:\n"
            ."• Kode Transaksi: *{$kode}*\n"
            ."• Judul Buku: *{$judulBuku}*\n"
            ."• Jatuh Tempo: *{$jatuhTempo}*\n\n"
            ."Status: {$statusPesan}\n"
            ."Jam Layanan: Senin–Kamis (08.30–15.30 WIB) | Jumat (08.30–14.00 WIB)\n"
            ."WA Perpustakaan: 0895-3363-84919\n\n"
            .'Terima kasih.';

        return 'https://wa.me/'.$digits.'?text='.rawurlencode($pesan);
    }

    /**
     * Batas waktu pengambilan booking maksimal 1x24 jam sejak booking dibuat.
     */
    public function getBookingExpiresAtAttribute(): ?Carbon
    {
        if ($this->status !== 'booked' || ! $this->created_at) {
            return null;
        }

        return $this->created_at->copy()->addHours(24);
    }

    /**
     * Cek apakah booking sudah hangus melewati batas 1x24 jam.
     */
    public function isBookingExpired(): bool
    {
        if ($this->status !== 'booked' || ! $this->created_at) {
            return false;
        }

        return now()->gt($this->created_at->copy()->addHours(24));
    }

    public function getTransactionCodeLabelAttribute(): string
    {
        return $this->status === 'booked' ? 'Kode Booking' : 'Kode Pinjam';
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function anggota(): BelongsTo
    {
        return $this->belongsTo(Anggota::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
