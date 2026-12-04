<?php

namespace Tests\Feature;

use App\Filament\Resources\AnggotaResource\Pages\CreateAnggota;
use App\Filament\Resources\AnggotaResource\Pages\EditAnggota;
use App\Filament\Resources\AnggotaResource\Pages\ListAnggota;
use App\Filament\Resources\BookResource\Pages\EditBook;
use App\Filament\Resources\BookResource\Pages\ListBooks;
use App\Filament\Resources\CategoryResource\Pages\EditCategory;
use App\Filament\Resources\CategoryResource\Pages\ListCategories;
use App\Filament\Resources\LoanResource;
use App\Filament\Resources\LoanResource\Pages\EditLoan;
use App\Filament\Resources\LoanResource\Pages\ListLoans;
use App\Mail\VerifyAnggotaEmail;
use App\Models\Anggota;
use App\Models\Book;
use App\Models\BookCover;
use App\Models\Category;
use App\Models\Loan;
use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class LoanAndBookEnhancementTest extends TestCase
{
    use RefreshDatabase;

    public function test_multiple_books_can_have_null_isbn_for_skripsi_or_thesis(): void
    {
        $category = Category::factory()->create();

        $book1 = Book::create([
            'category_id' => $category->id,
            'judul' => 'Analisis Pengaruh Penerapan PSAK 73 terhadap Kinerja Keuangan',
            'penulis' => 'Ahmad Fadhil',
            'penerbit' => 'Jurusan Akuntansi Politeknik',
            'tahun_terbit' => 2024,
            'isbn' => null,
            'stok' => 3,
        ]);

        $book2 = Book::create([
            'category_id' => $category->id,
            'judul' => 'Perancangan Sistem Informasi Akuntansi Kas Berbasis Web',
            'penulis' => 'Nareswari Putri',
            'penerbit' => 'Jurusan Akuntansi Politeknik',
            'tahun_terbit' => 2024,
            'isbn' => null,
            'stok' => 2,
        ]);

        $this->assertDatabaseHas('books', ['id' => $book1->id, 'isbn' => null]);
        $this->assertDatabaseHas('books', ['id' => $book2->id, 'isbn' => null]);
        $this->assertEquals(2, Book::whereNull('isbn')->count());
    }

    public function test_loan_creation_automatically_decrements_book_stock(): void
    {
        $book = Book::factory()->create(['stok' => 5]);
        $member = Member::factory()->create();

        $this->assertEquals(5, $book->stok);

        $loan = Loan::create([
            'book_id' => $book->id,
            'member_id' => $member->id,
            'tanggal_pinjam' => today(),
            'status' => 'dipinjam',
        ]);

        $this->assertEquals(4, $book->fresh()->stok);
    }

    public function test_returning_book_increments_stock_and_fills_tanggal_kembali(): void
    {
        $book = Book::factory()->create(['stok' => 5]);
        $member = Member::factory()->create();

        $loan = Loan::create([
            'book_id' => $book->id,
            'member_id' => $member->id,
            'tanggal_pinjam' => today()->subDays(3),
            'status' => 'dipinjam',
        ]);

        $this->assertEquals(4, $book->fresh()->stok);
        $this->assertNull($loan->fresh()->tanggal_kembali);

        // Simulasi aksi pengembalian buku
        $loan->update([
            'status' => 'dikembalikan',
            'tanggal_kembali' => today()->toDateString(),
        ]);

        $this->assertEquals(5, $book->fresh()->stok);
        $this->assertEquals('dikembalikan', $loan->fresh()->status);
        $this->assertNotNull($loan->fresh()->tanggal_kembali);
    }

    public function test_loan_overdue_detection_works_correctly(): void
    {
        $book = Book::factory()->create(['stok' => 5]);
        $member = Member::factory()->create();

        // Pinjam 10 hari yang lalu (SOP 7 hari, jadi harusnya terlambat)
        $overdueLoan = Loan::create([
            'book_id' => $book->id,
            'member_id' => $member->id,
            'tanggal_pinjam' => today()->subDays(10),
            'status' => 'dipinjam',
        ]);

        $this->assertTrue($overdueLoan->isOverdue());

        // Pinjam 2 hari yang lalu (belum lewat 7 hari)
        $activeLoan = Loan::create([
            'book_id' => $book->id,
            'member_id' => $member->id,
            'tanggal_pinjam' => today()->subDays(2),
            'status' => 'dipinjam',
        ]);

        $this->assertFalse($activeLoan->isOverdue());

        // Pinjam yang sudah dikembalikan tidak pernah dianggap overdue
        $overdueLoan->update(['status' => 'dikembalikan', 'tanggal_kembali' => today()]);
        $this->assertFalse($overdueLoan->fresh()->isOverdue());
    }

    public function test_active_loan_cannot_be_deleted_until_cancelled_which_restores_book_stock(): void
    {
        $book = Book::factory()->create(['stok' => 5]);
        $member = Member::factory()->create();

        $loan = Loan::create([
            'book_id' => $book->id,
            'member_id' => $member->id,
            'tanggal_pinjam' => today(),
            'status' => 'dipinjam',
        ]);

        $this->assertEquals(4, $book->fresh()->stok);

        // Active loan cannot be deleted directly
        $this->assertFalse((bool) $loan->delete());
        $this->assertDatabaseHas('loans', ['id' => $loan->id]);
        $this->assertEquals(4, $book->fresh()->stok);

        // Cancelling restores stock, and cancelled record can then be deleted
        $loan->update(['status' => 'dibatalkan']);
        $this->assertEquals(5, $book->fresh()->stok);
        $this->assertTrue((bool) $loan->delete());
        $this->assertDatabaseMissing('loans', ['id' => $loan->id]);
    }

    private function createActiveStudent(string $nim, string $email): Anggota
    {
        return Anggota::create([
            'nama' => 'Mahasiswa '.$nim,
            'nim_no_anggota' => $nim,
            'kelas' => 'AKT-3A',
            'program_studi' => 'Akuntansi (D3)',
            'tahun_angkatan' => 2024,
            'no_hp' => '081234567890',
            'email' => $email,
            'email_verified_at' => now(),
            'password' => 'SandiKuat8',
            'status' => 'active',
            'alamat' => 'Jl. Prof. Sudarto',
            'kota' => 'Kota Semarang',
        ]);
    }

    public function test_booking_pages_use_standard_seven_day_duration_without_three_day_option(): void
    {
        $student = $this->createActiveStudent('4.41.24.0.01', 'mhs1@mhs.polines.ac.id');
        $book = Book::factory()->create([
            'collection_type' => 'umum',
            'stok' => 2,
        ]);

        $this->withSession(['student_id' => $student->id])
            ->get(route('buku.detail', $book->id))
            ->assertOk()
            ->assertSee('7 hari kerja (+7 hari perpanjangan)')
            ->assertDontSee('name="duration" value="3"', false)
            ->assertDontSee('+3 hari')
            ->assertDontSee('3 Hari');

        $this->get(route('tata-tertib'))
            ->assertOk()
            ->assertSee('7 hari kerja')
            ->assertSee('1 kali, +14 hari')
            ->assertSee('1 kali, +7 hari')
            ->assertDontSee('+3 hari')
            ->assertDontSee('3 atau 7 hari kerja');
    }

    public function test_booking_prevents_double_booking_last_copy_and_frees_expired_booking(): void
    {
        $studentA = $this->createActiveStudent('4.41.24.0.10', 'mhsa@mhs.polines.ac.id');
        $studentB = $this->createActiveStudent('4.41.24.0.11', 'mhsb@mhs.polines.ac.id');
        $book = Book::factory()->create([
            'collection_type' => 'umum',
            'stok' => 1,
        ]);

        $this->withSession(['student_id' => $studentA->id])
            ->post(route('buku.booking', $book->id))
            ->assertRedirect();

        $loanA = Loan::where('anggota_id', $studentA->id)->firstOrFail();
        $this->assertEquals('booked', $loanA->status);

        $this->withSession(['student_id' => $studentA->id])
            ->get(route('pinjaman', ['tab' => 'siap', 'success_booking' => $loanA->booking_code]))
            ->assertOk()
            ->assertSee($loanA->booking_code)
            ->assertDontSee('renderQrCode', false)
            ->assertDontSee('successQrCanvas', false)
            ->assertDontSee('qrious', false);

        // Mahasiswa lain tidak bisa mem-booking eksemplar terakhir yang sedang di-booking
        $this->withSession(['student_id' => $studentB->id])
            ->post(route('buku.booking', $book->id))
            ->assertSessionHas('error');

        $this->assertEquals(0, Loan::where('anggota_id', $studentB->id)->count());

        // Simulasikan booking mahasiswa A melewati 24 jam -> otomatis hangus saat mahasiswa B booking
        Loan::whereKey($loanA->id)->update(['created_at' => now()->subHours(25)]);

        $this->withSession(['student_id' => $studentB->id])
            ->post(route('buku.booking', $book->id))
            ->assertRedirect();

        $this->assertEquals('dibatalkan', $loanA->fresh()->status);
        $this->assertDatabaseHas('loans', [
            'anggota_id' => $studentB->id,
            'book_id' => $book->id,
            'status' => 'booked',
        ]);
    }

    public function test_pinjaman_defaults_to_dipinjam_tab_when_siap_is_empty(): void
    {
        $student = $this->createActiveStudent('4.41.24.0.22', 'mhsc@mhs.polines.ac.id');
        $book = Book::factory()->create(['stok' => 3]);

        Loan::create([
            'book_id' => $book->id,
            'anggota_id' => $student->id,
            'member_nim' => $student->nim_no_anggota,
            'card_type' => 'KTM',
            'status' => 'dipinjam',
            'tanggal_pinjam' => today()->toDateString(),
        ]);

        $this->withSession(['student_id' => $student->id])
            ->get(route('pinjaman'))
            ->assertOk()
            ->assertViewHas('activeTab', 'dipinjam');
    }

    public function test_uploaded_public_disk_book_cover_renders_in_user_portal_and_serves_file(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('covers/test-upload.jpg', 'fake-image-bytes');

        $book = Book::factory()->create([
            'cover' => 'covers/test-upload.jpg',
        ]);

        $expectedUrl = route('storage.file', ['path' => 'covers/test-upload.jpg']);
        $this->assertEquals($expectedUrl, $book->cover_url);

        $this->get(route('katalog'))
            ->assertOk()
            ->assertSee($expectedUrl, false);

        $this->get(route('buku.detail', $book->id))
            ->assertOk()
            ->assertSee($expectedUrl, false);

        $this->get($expectedUrl)
            ->assertOk();

        // Simulasikan container redeploy yang menghapus disk storage sementara: file harus otomatis pulih dari tabel book_covers
        $this->assertTrue(BookCover::where('path', 'covers/test-upload.jpg')->exists());
        Storage::disk('public')->delete('covers/test-upload.jpg');
        $this->assertFalse(Storage::disk('public')->exists('covers/test-upload.jpg'));

        $this->assertEquals($expectedUrl, $book->fresh()->cover_url);
        $this->get($expectedUrl)
            ->assertOk()
            ->assertContent('fake-image-bytes');
        $this->assertTrue(Storage::disk('public')->exists('covers/test-upload.jpg'));
    }

    public function test_admin_edit_book_can_upload_cover_even_when_old_cover_file_is_missing(): void
    {
        Storage::fake('uploads');
        Storage::fake('public');

        $admin = User::factory()->create();
        $category = Category::factory()->create([
            'nama' => 'Akuntansi Keuangan',
            'slug' => 'akuntansi-keuangan',
        ]);
        $book = Book::factory()->create([
            'category_id' => $category->id,
            'book_code' => 'AKK-999',
            'cover' => 'covers/missing-legacy-file.png',
        ]);

        $newFile = UploadedFile::fake()->image('new-cover.png', 200, 300);

        $this->actingAs($admin);

        Livewire::test(EditBook::class, ['record' => $book->getRouteKey()])
            ->fillForm([
                'cover' => $newFile,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $freshBook = $book->fresh();
        $this->assertNotNull($freshBook->cover);
        $this->assertNotEquals('covers/missing-legacy-file.png', $freshBook->cover);
        $this->assertTrue(BookCover::where('path', $freshBook->cover)->exists());
    }

    public function test_user_can_extend_loan_matching_book_duration_once_and_not_when_overdue(): void
    {
        $this->travelTo(Carbon::parse('2026-11-02 10:00:00'));

        $student = $this->createActiveStudent('4.41.24.0.30', 'mhs-extend@mhs.polines.ac.id');
        $umumBook = Book::factory()->create([
            'collection_type' => 'umum',
            'stok' => 3,
        ]);
        $taCategory = Category::factory()->create([
            'nama' => 'TA / Skripsi',
            'slug' => 'ta-skripsi',
        ]);
        $taBook = Book::factory()->create([
            'category_id' => $taCategory->id,
            'collection_type' => 'ta_skripsi',
            'isbn' => null,
            'stok' => 2,
        ]);

        $umumLoan = Loan::create([
            'book_id' => $umumBook->id,
            'anggota_id' => $student->id,
            'member_nim' => $student->nim_no_anggota,
            'card_type' => 'KTM',
            'status' => 'dipinjam',
            'tanggal_pinjam' => today()->toDateString(),
        ]);

        $taLoan = Loan::create([
            'book_id' => $taBook->id,
            'anggota_id' => $student->id,
            'member_nim' => $student->nim_no_anggota,
            'card_type' => 'KTM',
            'status' => 'dipinjam',
            'tanggal_pinjam' => today()->toDateString(),
        ]);

        $this->withSession(['student_id' => $student->id])
            ->get(route('pinjaman', ['tab' => 'dipinjam']))
            ->assertOk()
            ->assertSee('Perpanjang 7 Hari')
            ->assertSee('Perpanjang 14 Hari')
            ->assertDontSee('Perpanjang 3 Hari');

        // Buku umum diperpanjang +7 hari kerja (total 14 hari kerja)
        $this->withSession(['student_id' => $student->id])
            ->post(route('pinjaman.perpanjang', $umumLoan->id))
            ->assertRedirect()
            ->assertSessionHas('success', fn (string $msg): bool => str_contains($msg, '+7 hari kerja'));

        $umumLoan->refresh();
        $this->assertTrue($umumLoan->is_extended);
        $this->assertEquals(
            today()->addWeekdays(14)->toDateString(),
            $umumLoan->jatuh_tempo?->toDateString()
        );

        // Tidak boleh memperpanjang untuk kedua kalinya
        $this->withSession(['student_id' => $student->id])
            ->post(route('pinjaman.perpanjang', $umumLoan->id))
            ->assertRedirect()
            ->assertSessionHas('error');

        // Buku TA/Skripsi diperpanjang +14 hari kerja (total 28 hari kerja)
        $this->withSession(['student_id' => $student->id])
            ->post(route('pinjaman.perpanjang', $taLoan->id))
            ->assertRedirect()
            ->assertSessionHas('success', fn (string $msg): bool => str_contains($msg, '+14 hari kerja'));

        $taLoan->refresh();
        $this->assertTrue($taLoan->is_extended);
        $this->assertEquals(
            today()->addWeekdays(28)->toDateString(),
            $taLoan->jatuh_tempo?->toDateString()
        );

        // Pinjaman terlambat tidak bisa diperpanjang
        $otherStudent = $this->createActiveStudent('4.41.24.0.31', 'mhs-overdue@mhs.polines.ac.id');
        $overdueLoan = Loan::create([
            'book_id' => $umumBook->id,
            'anggota_id' => $otherStudent->id,
            'member_nim' => $otherStudent->nim_no_anggota,
            'card_type' => 'KTM',
            'status' => 'dipinjam',
            'tanggal_pinjam' => today()->subWeekdays(8)->toDateString(),
        ]);

        $this->withSession(['student_id' => $otherStudent->id])
            ->post(route('pinjaman.perpanjang', $overdueLoan->id))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertFalse($overdueLoan->fresh()->is_extended);
    }

    public function test_admin_filament_can_extend_loan_matching_book_duration(): void
    {
        $this->travelTo(Carbon::parse('2026-11-02 10:00:00'));

        $admin = User::factory()->create();
        $student = $this->createActiveStudent('4.41.24.0.32', 'mhs-admin-ext@mhs.polines.ac.id');
        $taCategory = Category::factory()->create([
            'nama' => 'TA / Skripsi',
            'slug' => 'ta-skripsi',
        ]);
        $taBook = Book::factory()->create([
            'category_id' => $taCategory->id,
            'collection_type' => 'ta_skripsi',
            'isbn' => null,
            'stok' => 2,
        ]);

        $loan = Loan::create([
            'book_id' => $taBook->id,
            'anggota_id' => $student->id,
            'member_nim' => $student->nim_no_anggota,
            'card_type' => 'KTM',
            'status' => 'dipinjam',
            'tanggal_pinjam' => today()->toDateString(),
        ]);

        $this->actingAs($admin);

        Livewire::test(ListLoans::class)
            ->callTableAction('perpanjangPinjam', $loan)
            ->assertHasNoTableActionErrors();

        $loan->refresh();
        $this->assertTrue($loan->is_extended);
        $this->assertEquals(
            today()->addWeekdays(28)->toDateString(),
            $loan->jatuh_tempo?->toDateString()
        );
    }

    public function test_katalog_and_book_detail_support_program_studi_filter_and_badge(): void
    {
        $this->assertEquals('Komputerisasi Akuntansi (S. Tr)', Book::normalizeProgramStudi('D4 KA'));
        $this->assertEquals('Perbankan Syariah (S. Tr)', Book::normalizeProgramStudi('D4 PS'));
        $this->assertEquals('Analis Keuangan (S. Tr)', Book::normalizeProgramStudi('D4 KU'));
        $this->assertEquals('Akuntansi Manajerial (S. Tr)', Book::normalizeProgramStudi('D4 AM'));
        $this->assertEquals('Akuntansi (D3)', Book::normalizeProgramStudi('D3 AK'));
        $this->assertEquals('Keuangan dan Perbankan (D3)', Book::normalizeProgramStudi('D3 KP'));

        $taCategory = Category::factory()->create([
            'nama' => 'TA / Skripsi',
            'slug' => 'ta-skripsi',
        ]);
        $pklCategory = Category::factory()->create([
            'nama' => 'Laporan PKL',
            'slug' => 'laporan-pkl',
        ]);
        $umumCategory = Category::factory()->create([
            'nama' => 'Akuntansi Keuangan',
            'slug' => 'akuntansi-keuangan',
        ]);

        $taBook = Book::factory()->create([
            'category_id' => $taCategory->id,
            'judul' => 'Rancang Bangun Sistem Informasi Akuntansi Web',
            'program_studi' => 'Komputerisasi Akuntansi (S. Tr)',
            'tahun_terbit' => 2026,
            'isbn' => null,
            'book_code' => 'KA260001',
        ]);
        $pklBook = Book::factory()->create([
            'category_id' => $pklCategory->id,
            'judul' => 'Laporan Magang Prosedur Audit Persediaan',
            'program_studi' => 'Akuntansi (D3)',
            'tahun_terbit' => 2025,
            'isbn' => null,
            'book_code' => 'AK250002',
        ]);
        $umumBook = Book::factory()->create([
            'category_id' => $umumCategory->id,
            'judul' => 'Pengantar Akuntansi Berbasis PSAK',
            'program_studi' => null,
            'tahun_terbit' => 2024,
        ]);

        // Saat "Semua", sub-filter prodi tertutup (kontekstual) & kategori menampilkan jumlah koleksi
        $this->get(route('katalog'))
            ->assertOk()
            ->assertSee('Menampilkan')
            ->assertSee('role="listbox"', false)
            ->assertSee('data-visible="0"', false);

        // Saat memilih TA/Skripsi, sub-filter prodi muncul kontekstual dengan singkatan & tanpa label jenjang teks
        $this->get(route('katalog', ['kategori' => 'ta-skripsi']))
            ->assertOk()
            ->assertSee('data-visible="1"', false)
            ->assertSee('KA')
            ->assertSee('D3 AK')
            ->assertSee('D3 KP')
            ->assertDontSee('Sarjana Terapan')
            ->assertDontSee('Diploma 3')
            ->assertSee('Komputerisasi Akuntansi (S. Tr)')
            ->assertSee('aria-pressed=', false)
            ->assertSee('disabled', false);

        // Pindah ke kategori non-TA/non-PKL otomatis me-reset prodi & menyembunyikan baris prodi
        $this->get(route('katalog', ['kategori' => 'akuntansi-keuangan', 'prodi' => 'Komputerisasi Akuntansi (S. Tr)']))
            ->assertOk()
            ->assertSee('data-visible="0"', false)
            ->assertSee($umumBook->judul)
            ->assertDontSee($taBook->judul);

        // Filter Prodi spesifik (termasuk via singkatan & mode AJAX fragment tanpa reload)
        $this->get(route('katalog', ['kategori' => 'ta-skripsi', 'prodi' => 'Komputerisasi Akuntansi (S. Tr)']))
            ->assertOk()
            ->assertSee($taBook->judul)
            ->assertDontSee($pklBook->judul)
            ->assertDontSee($umumBook->judul);

        $this->get(route('katalog', ['prodi' => 'D3 AK']))
            ->assertOk()
            ->assertSee($pklBook->judul)
            ->assertDontSee($taBook->judul)
            ->assertDontSee($umumBook->judul);

        // Empty state kontekstual untuk prodi yang belum memiliki TA
        $this->get(route('katalog', ['kategori' => 'ta-skripsi', 'prodi' => 'Perbankan Syariah (S. Tr)']))
            ->assertOk()
            ->assertSee('Belum ada TA untuk prodi ini.')
            ->assertSee('Lihat semua TA/Skripsi')
            ->assertSee('Reset filter');

        // Endpoint AJAX fragment (fetch + pushState) mengembalikan payload lengkap
        $this->withHeaders(['X-Catalog-Fragment' => '1'])
            ->get(route('katalog', ['kategori' => 'ta-skripsi', 'prodi' => 'KA', 'tahun' => '2026', 'sort' => 'judul_az']))
            ->assertOk()
            ->assertJsonStructure([
                'headerMetaHtml',
                'controlsHtml',
                'resultsHtml',
                'sheetHtml',
                'showProdiSubfilter',
                'activeFilterCount',
            ])
            ->assertJsonPath('showProdiSubfilter', true);

        $this->get(route('buku.detail', $taBook->id))
            ->assertOk()
            ->assertSee('Program Studi')
            ->assertSee('Komputerisasi Akuntansi (S. Tr)')
            ->assertSee('line-clamp-4', false)
            ->assertSee($taBook->penulis)
            ->assertSee('Perpustakaan Jurusan Akuntansi');
    }

    public function test_admin_book_resource_can_save_and_filter_program_studi(): void
    {
        $admin = User::factory()->create();
        $taCategory = Category::factory()->create([
            'nama' => 'TA / Skripsi',
            'slug' => 'ta-skripsi',
        ]);

        $bookA = Book::factory()->create([
            'category_id' => $taCategory->id,
            'judul' => 'Analisis Pembiayaan Syariah',
            'book_code' => 'PS260001',
            'program_studi' => 'Komputerisasi Akuntansi (S. Tr)',
            'isbn' => null,
        ]);
        $bookB = Book::factory()->create([
            'category_id' => $taCategory->id,
            'judul' => 'Evaluasi Kinerja Bank Umum',
            'book_code' => 'KP260001',
            'program_studi' => 'Keuangan dan Perbankan (D3)',
            'isbn' => null,
        ]);

        $this->actingAs($admin);

        Livewire::test(EditBook::class, ['record' => $bookA->getRouteKey()])
            ->fillForm([
                'program_studi' => 'Perbankan Syariah (S. Tr)',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals('Perbankan Syariah (S. Tr)', $bookA->fresh()->program_studi);

        Livewire::test(ListBooks::class)
            ->filterTable('program_studi', 'Perbankan Syariah (S. Tr)')
            ->assertCanSeeTableRecords([$bookA->fresh()])
            ->assertCanNotSeeTableRecords([$bookB]);
    }

    public function test_riwayat_distinguishes_lost_vs_late_and_borrowed_book_cannot_be_deleted(): void
    {
        $student = $this->createActiveStudent('4.41.24.0.99', 'mhs99@mhs.polines.ac.id');
        $bookLostOnTime = Book::factory()->create(['judul' => 'Buku Hilang Tepat Uji']);
        $bookLostAndLate = Book::factory()->create(['judul' => 'Buku Hilang Telat Uji']);
        $bookLate = Book::factory()->create(['judul' => 'Buku Telat Uji']);
        $bookBorrowed = Book::factory()->create(['judul' => 'Buku Sedang Dipinjam Uji', 'stok' => 2]);

        Loan::create([
            'anggota_id' => $student->id,
            'member_nim' => $student->nim_no_anggota,
            'book_id' => $bookLostOnTime->id,
            'tanggal_pinjam' => now(),
            'jatuh_tempo' => now()->addWeekdays(7),
            'tanggal_kembali' => now(),
            'status' => 'dikembalikan',
            'is_lost' => true,
            'fine_amount' => 150000,
        ]);

        Loan::create([
            'anggota_id' => $student->id,
            'member_nim' => $student->nim_no_anggota,
            'book_id' => $bookLostAndLate->id,
            'tanggal_pinjam' => now()->subWeekdays(10),
            'jatuh_tempo' => now()->subWeekdays(3),
            'tanggal_kembali' => now(),
            'status' => 'dikembalikan',
            'is_lost' => true,
            'fine_amount' => 400,
        ]);

        Loan::create([
            'anggota_id' => $student->id,
            'member_nim' => $student->nim_no_anggota,
            'book_id' => $bookLate->id,
            'tanggal_pinjam' => now()->subWeekdays(10),
            'jatuh_tempo' => now()->subWeekdays(3),
            'tanggal_kembali' => now(),
            'status' => 'dikembalikan',
            'is_lost' => false,
            'fine_amount' => 600,
        ]);

        $activeLoan = Loan::create([
            'anggota_id' => $student->id,
            'member_nim' => $student->nim_no_anggota,
            'book_id' => $bookBorrowed->id,
            'tanggal_pinjam' => now(),
            'jatuh_tempo' => now()->addDays(7),
            'status' => 'dipinjam',
            'is_lost' => false,
        ]);

        $this->withSession(['student_id' => $student->id])
            ->get(route('pinjaman', ['tab' => 'riwayat']))
            ->assertOk()
            ->assertSee('Buku Hilang • Ganti Rugi Rp 150.000')
            ->assertSee('Buku Hilang • Ganti Rugi Rp 400')
            ->assertSee('Terlambat • Denda Lunas Rp 600');

        // Route /riwayat lama tetap hidup sebagai redirect ke tab Riwayat.
        $this->withSession(['student_id' => $student->id])
            ->get(route('riwayat'))
            ->assertRedirect(route('pinjaman', ['tab' => 'riwayat']));

        $this->withSession(['student_id' => $student->id])
            ->get(route('pinjaman', ['tab' => 'riwayat', 'status' => 'hilang']))
            ->assertOk()
            ->assertSee('Buku Hilang Tepat Uji')
            ->assertSee('Buku Hilang Telat Uji')
            ->assertDontSee('Buku Telat Uji');

        $this->withSession(['student_id' => $student->id])
            ->get(route('pinjaman', ['tab' => 'riwayat', 'status' => 'terlambat']))
            ->assertOk()
            ->assertSee('Buku Hilang Telat Uji')
            ->assertSee('Buku Telat Uji')
            ->assertDontSee('Buku Hilang Tepat Uji');

        $this->assertFalse((bool) $bookBorrowed->delete());
        $this->assertDatabaseHas('books', ['id' => $bookBorrowed->id]);

        $activeLoan->update(['status' => 'dikembalikan', 'tanggal_kembali' => now()]);
        $this->assertTrue((bool) $bookBorrowed->delete());
        $this->assertDatabaseMissing('books', ['id' => $bookBorrowed->id]);
    }

    public function test_admin_can_set_password_when_creating_anggota_and_reset_password_via_edit_or_table_action(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin);

        Livewire::test(CreateAnggota::class)
            ->fillForm([
                'nim_no_anggota' => '4.41.24.0.88',
                'nama' => 'Mahasiswa Manual',
                'program_studi' => 'Komputerisasi Akuntansi (S. Tr)',
                'kelas' => 'KA-3A',
                'tahun_angkatan' => 2024,
                'no_hp' => '081234567888',
                'email' => 'mhs88@mhs.polines.ac.id',
                'alamat' => 'Jl. Prof. Sudarto',
                'kota' => 'Kota Semarang',
                'password' => 'SandiAwal88',
                'password_confirmation' => 'SandiAwal88',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $anggota = Anggota::where('nim_no_anggota', '4.41.24.0.88')->firstOrFail();
        $this->assertEquals('active', $anggota->status);
        $this->assertTrue($anggota->hasVerifiedEmail());
        $this->assertTrue(Hash::check('SandiAwal88', $anggota->password));

        // Login works with admin-created password
        $this->post(route('masuk.proses'), [
            'nim' => '4.41.24.0.88',
            'password' => 'SandiAwal88',
        ])->assertRedirect(route('beranda'));

        $this->post(route('keluar'));

        // Updating profile without filling password preserves existing password
        Livewire::test(EditAnggota::class, ['record' => $anggota->getRouteKey()])
            ->fillForm([
                'nama' => 'Mahasiswa Manual Updated',
                'password' => '',
                'password_confirmation' => '',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(Hash::check('SandiAwal88', $anggota->fresh()->password));

        // Reset password via EditAnggota
        Livewire::test(EditAnggota::class, ['record' => $anggota->getRouteKey()])
            ->fillForm([
                'password' => 'SandiEdit88',
                'password_confirmation' => 'SandiEdit88',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(Hash::check('SandiEdit88', $anggota->fresh()->password));

        // Reset password via quick 'ubahSandi' row action in ListAnggota
        Livewire::test(ListAnggota::class)
            ->callTableAction('ubahSandi', $anggota->fresh(), data: [
                'password' => 'SandiReset99',
                'password_confirmation' => 'SandiReset99',
            ])
            ->assertHasNoTableActionErrors();

        $this->assertTrue(Hash::check('SandiReset99', $anggota->fresh()->password));

        $this->post(route('masuk.proses'), [
            'nim' => '4.41.24.0.88',
            'password' => 'SandiReset99',
        ])->assertRedirect(route('beranda'));
    }

    public function test_anggota_with_active_loan_obligation_cannot_be_deleted(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin);

        $category = Category::firstOrCreate(['slug' => 'pelajaran'], ['nama' => 'Pelajaran']);
        $book = Book::create([
            'category_id' => $category->id,
            'collection_type' => 'umum',
            'judul' => 'Akuntansi Sektor Publik',
            'penulis' => 'Penulis Uji',
            'penerbit' => 'Penerbit Uji',
            'tahun_terbit' => 2025,
            'stok' => 3,
        ]);

        $memberWithLoan = $this->createActiveStudent('4.41.24.0.71', 'peminjam71@mhs.polines.ac.id');

        $memberFree = $this->createActiveStudent('4.41.24.0.72', 'bebas72@mhs.polines.ac.id');

        $loan = Loan::create([
            'book_id' => $book->id,
            'anggota_id' => $memberWithLoan->id,
            'member_nim' => $memberWithLoan->nim_no_anggota,
            'card_type' => 'KTM',
            'status' => 'dipinjam',
            'tanggal_pinjam' => now()->toDateString(),
        ]);

        // Model-level delete is blocked
        $this->assertFalse((bool) $memberWithLoan->delete());
        $this->assertDatabaseHas('anggotas', ['id' => $memberWithLoan->id]);

        // Row DeleteAction and EditAnggota DeleteAction remain clickable and open a warning instead of being disabled
        Livewire::test(ListAnggota::class)
            ->assertTableActionEnabled('delete', $memberWithLoan)
            ->assertTableActionEnabled('delete', $memberFree)
            ->mountTableAction('delete', $memberWithLoan)
            ->assertSee('Anggota Tidak Dapat Dihapus')
            ->assertSee('Selesaikan transaksi peminjaman terlebih dahulu.')
            ->callTableAction('delete', $memberWithLoan)
            ->assertNotified();

        $this->assertDatabaseHas('anggotas', ['id' => $memberWithLoan->id]);

        Livewire::test(EditAnggota::class, ['record' => $memberWithLoan->getRouteKey()])
            ->assertActionEnabled('delete')
            ->mountAction('delete')
            ->assertSee('Anggota Tidak Dapat Dihapus');

        // Bulk delete skips members with active loan obligations and deletes only eligible ones
        Livewire::test(ListAnggota::class)
            ->callTableBulkAction('delete', [$memberWithLoan, $memberFree]);

        $this->assertDatabaseHas('anggotas', ['id' => $memberWithLoan->id]);
        $this->assertDatabaseMissing('anggotas', ['id' => $memberFree->id]);

        // Also blocks when status is booked or terlambat
        $loan->update(['status' => 'booked']);
        $this->assertFalse((bool) $memberWithLoan->delete());

        $loan->update([
            'status' => 'terlambat',
            'tanggal_pinjam' => now()->subWeekdays(10)->toDateString(),
        ]);
        $this->assertEquals('terlambat', $loan->fresh()->status);
        $this->assertFalse((bool) $memberWithLoan->delete());

        // Allowed once loan obligation is settled (dikembalikan)
        $loan->update([
            'status' => 'dikembalikan',
            'tanggal_kembali' => now()->toDateString(),
        ]);

        Livewire::test(ListAnggota::class)
            ->assertTableActionEnabled('delete', $memberWithLoan)
            ->callTableAction('delete', $memberWithLoan);

        $this->assertDatabaseMissing('anggotas', ['id' => $memberWithLoan->id]);
    }

    public function test_borrowed_book_and_populated_category_delete_buttons_remain_clickable_with_warning(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin);

        $categoryWithBooks = Category::firstOrCreate(['slug' => 'pelajaran'], ['nama' => 'Pelajaran']);
        $emptyCategory = Category::firstOrCreate(['slug' => 'kategori-kosong'], ['nama' => 'Kategori Kosong']);

        $book = Book::create([
            'category_id' => $categoryWithBooks->id,
            'collection_type' => 'umum',
            'judul' => 'Audit Keuangan Uji',
            'penulis' => 'Penulis Audit',
            'penerbit' => 'Penerbit Audit',
            'tahun_terbit' => 2025,
            'stok' => 2,
        ]);

        $student = $this->createActiveStudent('4.41.24.0.73', 'mhs73@mhs.polines.ac.id');

        $loan = Loan::create([
            'book_id' => $book->id,
            'anggota_id' => $student->id,
            'member_nim' => $student->nim_no_anggota,
            'card_type' => 'KTM',
            'status' => 'dipinjam',
            'tanggal_pinjam' => now()->toDateString(),
        ]);

        // Book delete button is clickable, warns when mounted, and blocks deletion
        Livewire::test(ListBooks::class)
            ->assertTableActionEnabled('delete', $book)
            ->mountTableAction('delete', $book)
            ->assertSee('Buku Tidak Dapat Dihapus')
            ->assertSee('masih dalam status peminjaman atau booking aktif')
            ->callTableAction('delete', $book)
            ->assertNotified();

        $this->assertDatabaseHas('books', ['id' => $book->id]);

        Livewire::test(EditBook::class, ['record' => $book->getRouteKey()])
            ->assertActionEnabled('delete')
            ->mountAction('delete')
            ->assertSee('Buku Tidak Dapat Dihapus');

        // Category with books delete button is clickable, warns when mounted, and blocks deletion
        Livewire::test(ListCategories::class)
            ->assertTableActionEnabled('delete', $categoryWithBooks)
            ->mountTableAction('delete', $categoryWithBooks)
            ->assertSee('Kategori Tidak Dapat Dihapus')
            ->assertSee('masih digunakan oleh buku yang terdaftar')
            ->callTableAction('delete', $categoryWithBooks)
            ->assertNotified();

        $this->assertDatabaseHas('categories', ['id' => $categoryWithBooks->id]);

        Livewire::test(EditCategory::class, ['record' => $categoryWithBooks->getRouteKey()])
            ->assertActionEnabled('delete')
            ->mountAction('delete')
            ->assertSee('Kategori Tidak Dapat Dihapus');

        // Empty category can be deleted
        Livewire::test(ListCategories::class)
            ->callTableAction('delete', $emptyCategory);

        $this->assertDatabaseMissing('categories', ['id' => $emptyCategory->id]);

        // Clean up active loan so book becomes deletable
        $loan->update(['status' => 'dikembalikan', 'tanggal_kembali' => now()->toDateString()]);
        Livewire::test(ListBooks::class)
            ->callTableAction('delete', $book);

        $this->assertDatabaseMissing('books', ['id' => $book->id]);
    }

    public function test_lost_general_book_supports_replace_book_vs_pay_fine_and_separates_fine_reports(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin);

        $category = Category::firstOrCreate(['slug' => 'agama'], ['nama' => 'Agama']);
        $bookReplace = Book::create([
            'category_id' => $category->id,
            'collection_type' => 'umum',
            'judul' => 'Cantik Dalam Perspektif Islam',
            'penulis' => 'Penulis Agama',
            'penerbit' => 'Penerbit Uji',
            'tahun_terbit' => 2025,
            'stok' => 3,
        ]);

        $bookPayFine = Book::create([
            'category_id' => $category->id,
            'collection_type' => 'umum',
            'judul' => 'Akuntansi Biaya Umum',
            'penulis' => 'Penulis Akuntansi',
            'penerbit' => 'Penerbit Uji',
            'tahun_terbit' => 2025,
            'stok' => 2,
        ]);

        $student = $this->createActiveStudent('4.41.24.0.75', 'mhs75@mhs.polines.ac.id');

        // Loan 1: on-time general book -> lost -> settled by Ganti Buku (replace_book)
        $loanReplace = Loan::create([
            'book_id' => $bookReplace->id,
            'anggota_id' => $student->id,
            'member_nim' => $student->nim_no_anggota,
            'card_type' => 'KTM',
            'status' => 'dipinjam',
            'tanggal_pinjam' => now()->toDateString(),
        ]);
        $this->assertEquals(2, $bookReplace->fresh()->stok);

        Livewire::test(ListLoans::class)
            ->mountTableAction('kembalikanBuku', $loanReplace)
            ->setTableActionData([
                'is_lost' => true,
                'lost_compensation_type' => Loan::LOST_COMPENSATION_REPLACE_BOOK,
            ])
            ->assertFormFieldIsHidden('lost_fine_amount', 'mountedTableActionForm')
            ->assertFormFieldIsHidden('late_fine_amount', 'mountedTableActionForm')
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $loanReplace->refresh();
        $this->assertEquals('dikembalikan', $loanReplace->status);
        $this->assertTrue($loanReplace->is_lost);
        $this->assertEquals(Loan::LOST_COMPENSATION_REPLACE_BOOK, $loanReplace->lost_compensation_type);
        $this->assertEquals(0, $loanReplace->late_fine_amount);
        $this->assertEquals(0, $loanReplace->lost_fine_amount);
        $this->assertEquals(0, $loanReplace->fine_amount);
        // Replacing the physical book restores stock back to 3
        $this->assertEquals(3, $bookReplace->fresh()->stok);

        // Loan 2: overdue general book -> lost -> settled by paying book price + late fine
        $loanPayFine = Loan::create([
            'book_id' => $bookPayFine->id,
            'anggota_id' => $student->id,
            'member_nim' => $student->nim_no_anggota,
            'card_type' => 'KTM',
            'status' => 'dipinjam',
            'tanggal_pinjam' => now()->subWeekdays(9)->toDateString(),
        ]);
        $this->assertEquals(1, $bookPayFine->fresh()->stok);

        $expectedLateFine = $loanPayFine->calculateLateFine(today());
        $this->assertGreaterThan(0, $expectedLateFine);

        Livewire::test(ListLoans::class)
            ->mountTableAction('kembalikanBuku', $loanPayFine)
            ->setTableActionData([
                'is_lost' => true,
                'lost_compensation_type' => Loan::LOST_COMPENSATION_PAY_FINE,
                'late_fine_amount' => $expectedLateFine,
                'lost_fine_amount' => 85000,
            ])
            ->assertFormFieldIsVisible('late_fine_amount', 'mountedTableActionForm')
            ->assertFormFieldIsVisible('lost_fine_amount', 'mountedTableActionForm')
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $loanPayFine->refresh();
        $this->assertEquals('dikembalikan', $loanPayFine->status);
        $this->assertTrue($loanPayFine->is_lost);
        $this->assertEquals(Loan::LOST_COMPENSATION_PAY_FINE, $loanPayFine->lost_compensation_type);
        $this->assertEquals($expectedLateFine, $loanPayFine->late_fine_amount);
        $this->assertEquals(85000, $loanPayFine->lost_fine_amount);
        $this->assertEquals($expectedLateFine + 85000, $loanPayFine->fine_amount);
        // Cash fine replacement does NOT increment stock
        $this->assertEquals(1, $bookPayFine->fresh()->stok);

        // Admin table displays separate labels and breakdown
        Livewire::test(ListLoans::class)
            ->assertSee('Keterangan: Ganti Buku')
            ->assertSee('Diganti Buku')
            ->assertSee('Keterangan: Denda')
            ->assertSee('Ganti buku: Rp 85.000');

        // User history distinguishes Ganti Buku vs separated late + lost fine
        $this->withSession(['student_id' => $student->id])
            ->get(route('pinjaman', ['tab' => 'riwayat']))
            ->assertOk()
            ->assertSee('Buku Hilang • Diganti Buku')
            ->assertSee('Terlambat • Denda Lunas Rp '.number_format($expectedLateFine, 0, ',', '.'))
            ->assertSee('Buku Hilang • Ganti Rugi Rp 85.000');

        // Laporan Denda (Excel) includes separated columns & subtotals
        $response = Livewire::test(ListLoans::class)
            ->callAction('exportLaporanDenda', ['periode' => 'semua']);

        $response->assertFileDownloaded();
        $content = $response->effects['download']['content'] ?? '';
        $decoded = base64_decode($content, true);
        $html = $decoded !== false ? $decoded : $content;

        $this->assertStringContainsString('Metode (Ganti Buku / Denda)', $html);
        $this->assertStringContainsString('Denda Keterlambatan', $html);
        $this->assertStringContainsString('Denda Ganti Buku', $html);
        $this->assertStringContainsString('Diganti Buku', $html);
        $this->assertStringContainsString('Rp 85.000', $html);
    }

    public function test_loan_transactions_cannot_be_deleted_in_admin_and_cancelling_restores_stock(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin);

        $category = Category::firstOrCreate(['slug' => 'pelajaran'], ['nama' => 'Pelajaran']);
        $book = Book::create([
            'category_id' => $category->id,
            'collection_type' => 'umum',
            'judul' => 'Pengantar Akuntansi Uji',
            'penulis' => 'Penulis Akuntansi',
            'penerbit' => 'Penerbit Uji',
            'tahun_terbit' => 2025,
            'stok' => 4,
        ]);

        $student = $this->createActiveStudent('4.41.24.0.76', 'mhs76@mhs.polines.ac.id');

        // 1. Active borrowed loan deducts stock (4 -> 3)
        $borrowedLoan = Loan::create([
            'book_id' => $book->id,
            'anggota_id' => $student->id,
            'member_nim' => $student->nim_no_anggota,
            'card_type' => 'KTM',
            'status' => 'dipinjam',
            'tanggal_pinjam' => now()->toDateString(),
        ]);
        $this->assertEquals(3, $book->fresh()->stok);

        // Non-cancelled loans cannot be deleted on LoanResource & EditLoan
        $this->assertFalse(LoanResource::canDelete($borrowedLoan));

        Livewire::test(ListLoans::class)
            ->assertTableActionHidden('delete', $borrowedLoan);

        Livewire::test(EditLoan::class, ['record' => $borrowedLoan->getRouteKey()])
            ->assertActionHidden('delete')
            ->fillForm([
                'status' => 'dibatalkan',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        // Cancelling borrowed loan restores stock (3 -> 4) and allows deleting the cancelled record
        $this->assertEquals('dibatalkan', $borrowedLoan->fresh()->status);
        $this->assertEquals(4, $book->fresh()->stok);
        $this->assertTrue(LoanResource::canDelete($borrowedLoan->fresh()));

        Livewire::test(ListLoans::class)
            ->assertTableActionVisible('delete', $borrowedLoan->fresh());

        // 2. Creating a booking immediately reserves stock (4 -> 3), and cancelling restores stock (3 -> 4)
        $bookedLoan = Loan::create([
            'book_id' => $book->id,
            'anggota_id' => $student->id,
            'member_nim' => $student->nim_no_anggota,
            'card_type' => 'KTM',
            'status' => 'booked',
            'tanggal_pinjam' => now()->toDateString(),
        ]);
        $this->assertEquals(3, $book->fresh()->stok);

        Livewire::test(ListLoans::class)
            ->callTableAction('batalkanBooking', $bookedLoan)
            ->assertHasNoTableActionErrors();

        $this->assertEquals('dibatalkan', $bookedLoan->fresh()->status);
        $this->assertEquals(4, $book->fresh()->stok);

        // 3. Cancelling a lost loan (which held stock out) restores stock and clears fines
        $lostLoan = Loan::create([
            'book_id' => $book->id,
            'anggota_id' => $student->id,
            'member_nim' => $student->nim_no_anggota,
            'card_type' => 'KTM',
            'status' => 'dipinjam',
            'tanggal_pinjam' => now()->toDateString(),
        ]);
        $this->assertEquals(3, $book->fresh()->stok);

        $lostLoan->update([
            'status' => 'dikembalikan',
            'is_lost' => true,
            'lost_compensation_type' => Loan::LOST_COMPENSATION_PAY_FINE,
            'lost_fine_amount' => 75000,
        ]);
        $this->assertEquals(3, $book->fresh()->stok);

        Livewire::test(EditLoan::class, ['record' => $lostLoan->getRouteKey()])
            ->fillForm([
                'status' => 'dibatalkan',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $lostLoan->refresh();
        $this->assertEquals('dibatalkan', $lostLoan->status);
        $this->assertFalse($lostLoan->is_lost);
        $this->assertEquals(0, $lostLoan->fine_amount);
        $this->assertEquals(4, $book->fresh()->stok);
    }

    public function test_complete_student_to_admin_borrowing_and_return_flow(): void
    {
        Mail::fake();

        $admin = User::factory()->create();
        $category = Category::firstOrCreate(['slug' => 'pelajaran'], ['nama' => 'Pelajaran']);
        $book = Book::create([
            'category_id' => $category->id,
            'collection_type' => 'umum',
            'judul' => 'Auditing Modern Edisi Lengkap',
            'penulis' => 'Boynton & Johnson',
            'penerbit' => 'Erlangga',
            'tahun_terbit' => 2024,
            'stok' => 2,
        ]);

        // 1. Register new student
        $registerResponse = $this->post(route('daftar.proses'), [
            'nama' => 'Citra Ayu',
            'nim_no_anggota' => '4.41.24.0.65',
            'kelas' => 'AKT-3A',
            'program_studi' => 'Akuntansi (D3)',
            'tahun_angkatan' => '2024',
            'no_hp' => '081234567865',
            'email' => 'citra.ayu@mhs.polines.ac.id',
            'alamat' => 'Tembalang',
            'kota' => 'Kota Semarang',
            'password' => 'RahasiaPolines8',
            'password_confirmation' => 'RahasiaPolines8',
        ]);
        $registerResponse->assertRedirect(route('verifikasi.notice'));

        $verificationUrl = null;
        Mail::assertSent(VerifyAnggotaEmail::class, function (VerifyAnggotaEmail $mail) use (&$verificationUrl): bool {
            $verificationUrl = $mail->verificationUrl;

            return $mail->hasTo('citra.ayu@mhs.polines.ac.id');
        });
        $this->assertNotNull($verificationUrl);

        // 2. Verify email & confirm logout -> login flow
        $this->get($verificationUrl)->assertRedirect(route('beranda'));
        $student = Anggota::where('nim_no_anggota', '4.41.24.0.65')->firstOrFail();
        $this->assertNotNull($student->email_verified_at);

        $this->post(route('keluar'))->assertRedirect(route('beranda'));
        $this->assertNull(session('student_id'));

        // Guest visiting /pinjaman gets warning flash rendered cleanly on /masuk
        $this->get(route('pinjaman'))->assertRedirect(route('masuk'));
        $this->get(route('masuk'))->assertOk()->assertSee('Silakan masuk untuk melihat pinjaman Anda.');

        // Password fallback ('password123' / NIM) MUST NOT bypass an account with a real password
        $this->post(route('masuk.proses'), [
            'nim' => '4.41.24.0.65',
            'password' => '4.41.24.0.65',
        ])->assertSessionHas('error');
        $this->assertNull(session('student_id'));

        // Real password succeeds
        $this->post(route('masuk.proses'), [
            'nim' => '4.41.24.0.65',
            'password' => 'RahasiaPolines8',
        ])->assertRedirect(route('beranda'));
        $this->assertEquals($student->id, session('student_id'));

        // 3. Browse catalog & book detail, then submit booking
        $this->get(route('katalog', ['q' => 'Auditing']))->assertOk()->assertSee('Auditing Modern Edisi Lengkap');
        $this->get(route('buku.detail', $book->id))->assertOk()->assertSee('Auditing Modern Edisi Lengkap');

        $bookingResponse = $this->post(route('buku.booking', $book->id));
        $loan = Loan::where('anggota_id', $student->id)->where('book_id', $book->id)->firstOrFail();
        $bookingResponse->assertRedirect(route('pinjaman', ['tab' => 'siap', 'success_booking' => $loan->booking_code]));
        $this->assertEquals('booked', $loan->status);
        $this->assertEquals(1, $book->fresh()->stok);

        // 4. Admin confirms physical pickup via ListLoans action (stock already reserved on booking, stays 1)
        $this->actingAs($admin);
        Livewire::test(ListLoans::class)
            ->callTableAction('konfirmasiAmbil', $loan, ['card_type' => 'KTM'])
            ->assertHasNoTableActionErrors();

        $loan->refresh();
        $this->assertEquals('dipinjam', $loan->status);
        $this->assertEquals(1, $book->fresh()->stok);

        // 5. Student views active loan & extends duration once
        $this->get(route('pinjaman', ['tab' => 'dipinjam']))->assertOk()->assertSee('Auditing Modern Edisi Lengkap');
        $this->post(route('pinjaman.perpanjang', $loan->id))->assertSessionHas('success');
        $this->assertTrue($loan->fresh()->is_extended);

        // 6. Admin confirms return (stock 1 -> 2), student sees it in Riwayat
        Livewire::test(ListLoans::class)
            ->callTableAction('kembalikanBuku', $loan->fresh())
            ->assertHasNoTableActionErrors();

        $this->assertEquals('dikembalikan', $loan->fresh()->status);
        $this->assertEquals(2, $book->fresh()->stok);

        $this->get(route('pinjaman', ['tab' => 'riwayat']))->assertOk()->assertSee('Auditing Modern Edisi Lengkap');
        $this->post(route('keluar'))->assertRedirect(route('beranda'));
        $this->assertNull(session('student_id'));
    }

    public function test_booking_reserves_stock_to_zero_and_shared_transaction_codes_stay_sequential_from_001(): void
    {
        $admin = User::factory()->create();
        $studentA = $this->createActiveStudent('4.41.24.0.81', 'mhs81@mhs.polines.ac.id');
        $studentB = $this->createActiveStudent('4.41.24.0.82', 'mhs82@mhs.polines.ac.id');

        $bookOne = Book::factory()->create(['stok' => 1, 'judul' => 'Buku Stok Satu']);
        $bookTwo = Book::factory()->create(['stok' => 2, 'judul' => 'Buku Stok Dua']);

        // 1. First transaction from User booking gets AKT-0001 and immediately drops stok 1 -> 0
        $this->withSession(['student_id' => $studentA->id])
            ->post(route('buku.booking', $bookOne->id))
            ->assertRedirect();

        $loan1 = Loan::where('anggota_id', $studentA->id)->firstOrFail();
        $this->assertEquals('AKT-0001', $loan1->booking_code);
        $this->assertEquals(0, $bookOne->fresh()->stok);

        // User & Admin both see 0 / Habis
        $this->get(route('buku.detail', $bookOne->id))->assertOk()->assertSee('Sedang Habis');
        $this->actingAs($admin);
        Livewire::test(ListBooks::class)->assertSee('Habis (0)');

        // 2. Second transaction created directly by Admin continues sequence -> AKT-0002
        $loan2 = Loan::create([
            'book_id' => $bookTwo->id,
            'anggota_id' => $studentB->id,
            'member_nim' => $studentB->nim_no_anggota,
            'card_type' => 'KTM',
            'status' => 'dipinjam',
            'tanggal_pinjam' => today()->toDateString(),
        ]);
        $this->assertEquals('AKT-0002', $loan2->booking_code);

        // 3. Even if a higher auto-increment ID existed previously and was deleted, sequence follows highest AKT-XXXX (AKT-0003)
        $tempCancelled = Loan::create([
            'id' => 45,
            'booking_code' => 'AKT-0045',
            'book_id' => $bookTwo->id,
            'anggota_id' => $studentB->id,
            'member_nim' => $studentB->nim_no_anggota,
            'card_type' => 'KTM',
            'status' => 'dibatalkan',
            'tanggal_pinjam' => today()->toDateString(),
        ]);
        $tempCancelled->delete();

        $loan3 = Loan::create([
            'book_id' => $bookTwo->id,
            'anggota_id' => $studentA->id,
            'member_nim' => $studentA->nim_no_anggota,
            'card_type' => 'KTM',
            'status' => 'booked',
            'tanggal_pinjam' => today()->toDateString(),
        ]);
        $this->assertEquals('AKT-0003', $loan3->booking_code);

        // 4. Cancelling user booking restores stok 0 -> 1 and allows pickup on remaining booking
        $this->withSession(['student_id' => $studentA->id])
            ->post(route('pinjaman.batal', $loan1->id))
            ->assertSessionHas('success');

        $this->assertEquals('dibatalkan', $loan1->fresh()->status);
        $this->assertEquals(1, $bookOne->fresh()->stok);
        $this->get(route('buku.detail', $bookOne->id))->assertOk()->assertSee('Tersedia 1 Eksemplar');
    }
}
