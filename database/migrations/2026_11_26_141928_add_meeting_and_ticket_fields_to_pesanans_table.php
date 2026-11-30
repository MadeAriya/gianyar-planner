<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Metode pertemuan hybrid (titik kumpul / jemput hotel) dan snapshot
     * tiket per destinasi. Nilai default membuat pesanan lama tetap aman.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('pesanans', 'metode_pertemuan')) {
            Schema::table('pesanans', function (Blueprint $table) {
                $table->string('metode_pertemuan', 20)->default('titik_kumpul')->after('status_pesanan');
            });
        }
        if (! Schema::hasColumn('pesanans', 'lokasi_penjemputan')) {
            Schema::table('pesanans', function (Blueprint $table) {
                $table->text('lokasi_penjemputan')->nullable()->after('metode_pertemuan');
            });
        }
        if (! Schema::hasColumn('pesanans', 'total_tiket')) {
            Schema::table('pesanans', function (Blueprint $table) {
                $table->unsignedInteger('total_tiket')->default(0)->after('lokasi_penjemputan');
            });
        }
        if (! Schema::hasColumn('pesanans', 'rincian_tiket')) {
            Schema::table('pesanans', function (Blueprint $table) {
                $table->json('rincian_tiket')->nullable()->after('total_tiket');
            });
        }
    }

    public function down(): void
    {
        $columns = array_filter([
            'metode_pertemuan',
            'lokasi_penjemputan',
            'total_tiket',
            'rincian_tiket',
        ], fn (string $column): bool => Schema::hasColumn('pesanans', $column));

        if ($columns !== []) {
            Schema::table('pesanans', function (Blueprint $table) use ($columns) {
                $table->dropColumn(array_values($columns));
            });
        }
    }
};
