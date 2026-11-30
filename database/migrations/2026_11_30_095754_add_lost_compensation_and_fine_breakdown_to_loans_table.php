<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->string('lost_compensation_type', 30)->nullable()->after('is_lost');
            $table->unsignedInteger('late_fine_amount')->default(0)->after('fine_amount');
            $table->unsignedInteger('lost_fine_amount')->default(0)->after('late_fine_amount');
        });

        // Backfill legacy records cleanly into late_fine_amount vs lost_fine_amount
        DB::table('loans')
            ->where('is_lost', false)
            ->where('fine_amount', '>', 0)
            ->update([
                'late_fine_amount' => DB::raw('fine_amount'),
            ]);

        DB::table('loans')
            ->where('is_lost', true)
            ->update([
                'lost_compensation_type' => 'pay_fine',
                'lost_fine_amount' => DB::raw('fine_amount'),
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->dropColumn([
                'lost_compensation_type',
                'late_fine_amount',
                'lost_fine_amount',
            ]);
        });
    }
};
