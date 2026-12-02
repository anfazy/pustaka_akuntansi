<?php

use App\Models\Book;
use App\Models\Loan;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Booking kadaluarsa (> 24 jam) dibatalkan tanpa mengubah stok karena sebelumnya booking belum mengurangi stok
        Loan::where('status', 'booked')
            ->where('created_at', '<', now()->subHours(24))
            ->update(['status' => 'dibatalkan']);

        // Booking aktif (< 24 jam) mengurangi stok buku sebanyak 1 agar konsisten dengan aturan baru
        Loan::where('status', 'booked')
            ->where('created_at', '>=', now()->subHours(24))
            ->get()
            ->each(function (Loan $loan): void {
                $book = Book::find($loan->book_id);
                if ($book && $book->stok > 0) {
                    $book->decrement('stok');
                }
            });
    }

    public function down(): void
    {
        Loan::where('status', 'booked')
            ->get()
            ->each(function (Loan $loan): void {
                Book::find($loan->book_id)?->increment('stok');
            });
    }
};
