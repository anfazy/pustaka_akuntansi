<?php

namespace Tests\Feature;

use App\Filament\Pages\FineSettingsPage;
use App\Models\Book;
use App\Models\Category;
use App\Models\LibrarySetting;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FineSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_fine_settings_are_seeded_from_migration(): void
    {
        $this->assertEquals(200, LibrarySetting::getLateFineUmum());
        $this->assertEquals(300, LibrarySetting::getLateFineTa());
        $this->assertEquals(200000, LibrarySetting::getLostFineTaPkl());
    }

    public function test_admin_can_update_fine_rates_from_filament_settings_page(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin);

        Livewire::test(FineSettingsPage::class)
            ->fillForm([
                LibrarySetting::KEY_LATE_FINE_UMUM => 500,
                LibrarySetting::KEY_LATE_FINE_TA => 1000,
                LibrarySetting::KEY_LOST_FINE_TA_PKL => 250000,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals(500, LibrarySetting::getLateFineUmum());
        $this->assertEquals(1000, LibrarySetting::getLateFineTa());
        $this->assertEquals(250000, LibrarySetting::getLostFineTaPkl());
    }

    public function test_existing_loan_keeps_historical_fine_rate_snapshot_when_settings_change(): void
    {
        $catUmum = Category::factory()->create(['nama' => 'Akuntansi Keuangan', 'slug' => 'akuntansi-keuangan']);
        $catTa = Category::factory()->create(['nama' => 'TA/Skripsi', 'slug' => 'ta-skripsi']);

        $bookUmum = Book::factory()->create(['category_id' => $catUmum->id, 'stok' => 5]);
        $bookTa = Book::factory()->create(['category_id' => $catTa->id, 'stok' => 5]);

        // Pinjaman dibuat saat tarif masih default (200 & 300 & 200.000)
        $oldLoanUmum = Loan::create([
            'book_id' => $bookUmum->id,
            'tanggal_pinjam' => today()->subWeekdays(10),
            'status' => 'dipinjam',
        ]);
        $oldLoanTa = Loan::create([
            'book_id' => $bookTa->id,
            'tanggal_pinjam' => today()->subWeekdays(18),
            'status' => 'dipinjam',
        ]);

        $this->assertEquals(200, $oldLoanUmum->late_fine_rate);
        $this->assertEquals(300, $oldLoanTa->late_fine_rate);
        $this->assertEquals(200000, $oldLoanTa->lost_fine_rate);

        // Tahun depan tarif diubah oleh admin
        LibrarySetting::setValue(LibrarySetting::KEY_LATE_FINE_UMUM, 500);
        LibrarySetting::setValue(LibrarySetting::KEY_LATE_FINE_TA, 1000);
        LibrarySetting::setValue(LibrarySetting::KEY_LOST_FINE_TA_PKL, 300000);

        // Pinjaman lama tetap menggunakan tarif saat peminjaman dibuat
        $this->assertEquals(3 * 200, $oldLoanUmum->fresh()->calculateLateFine(today()));
        $this->assertEquals(4 * 300, $oldLoanTa->fresh()->calculateLateFine(today()));
        $this->assertEquals(200000, $oldLoanTa->fresh()->calculateLostFine());

        // Pinjaman baru otomatis menggunakan tarif baru
        $newLoanUmum = Loan::create([
            'book_id' => $bookUmum->id,
            'tanggal_pinjam' => today()->subWeekdays(10),
            'status' => 'dipinjam',
        ]);
        $newLoanTa = Loan::create([
            'book_id' => $bookTa->id,
            'tanggal_pinjam' => today()->subWeekdays(18),
            'status' => 'dipinjam',
        ]);

        $this->assertEquals(500, $newLoanUmum->late_fine_rate);
        $this->assertEquals(1000, $newLoanTa->late_fine_rate);
        $this->assertEquals(300000, $newLoanTa->lost_fine_rate);
        $this->assertEquals(3 * 500, $newLoanUmum->calculateLateFine(today()));
        $this->assertEquals(4 * 1000, $newLoanTa->calculateLateFine(today()));
        $this->assertEquals(300000, $newLoanTa->calculateLostFine());
    }

    public function test_tata_tertib_displays_updated_fine_settings(): void
    {
        LibrarySetting::setValue(LibrarySetting::KEY_LATE_FINE_UMUM, 500);
        LibrarySetting::setValue(LibrarySetting::KEY_LATE_FINE_TA, 1000);
        LibrarySetting::setValue(LibrarySetting::KEY_LOST_FINE_TA_PKL, 250000);

        $response = $this->get(route('tata-tertib'));

        $response->assertStatus(200);
        $response->assertSee('Rp 500 / hari');
        $response->assertSee('Rp 1.000 / hari');
        $response->assertSee('Rp 250.000');
    }
}
