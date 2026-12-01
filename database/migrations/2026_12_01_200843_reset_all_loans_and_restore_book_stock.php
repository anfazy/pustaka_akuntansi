<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            $loans = DB::table('loans')
                ->select(['id', 'book_id', 'status', 'is_lost', 'lost_compensation_type'])
                ->get();

            $restoreCounts = [];
            foreach ($loans as $loan) {
                $wasBorrowed = in_array($loan->status, ['dipinjam', 'terlambat'], true);
                $wasLostWithoutReplace = $loan->status === 'dikembalikan'
                    && (bool) $loan->is_lost
                    && $loan->lost_compensation_type !== 'replace_book';

                if (($wasBorrowed || $wasLostWithoutReplace) && $loan->book_id) {
                    $restoreCounts[(int) $loan->book_id] = ($restoreCounts[(int) $loan->book_id] ?? 0) + 1;
                }
            }

            foreach ($restoreCounts as $bookId => $qty) {
                DB::table('books')->where('id', $bookId)->increment('stok', $qty);
            }

            DB::table('loans')->delete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Data reset cannot be reversed.
    }
};
