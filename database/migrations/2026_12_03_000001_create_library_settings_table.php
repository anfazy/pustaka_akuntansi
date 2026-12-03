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
        Schema::create('library_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('value');
            $table->string('label')->nullable();
            $table->timestamps();
        });

        $now = now();

        DB::table('library_settings')->insert([
            [
                'key' => 'late_fine_umum',
                'value' => '200',
                'label' => 'Denda Keterlambatan Buku Umum & PKL (Rp / hari kerja)',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'late_fine_ta',
                'value' => '300',
                'label' => 'Denda Keterlambatan TA / Skripsi (Rp / hari kerja)',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'lost_fine_ta_pkl',
                'value' => '200000',
                'label' => 'Denda Kehilangan TA / Skripsi & Proposal/Laporan PKL (Rp flat)',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('library_settings');
    }
};
