<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Titik awal perjalanan wisatawan (hotel/penginapan/titik kumpul).
     * Semua kolom nullable agar itinerary lama tetap valid.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('itineraries', 'lokasi_awal_nama')) {
            Schema::table('itineraries', function (Blueprint $table) {
                $table->string('lokasi_awal_nama', 150)->nullable()->after('tingkat_fisik');
            });
        }
        if (! Schema::hasColumn('itineraries', 'lokasi_awal_zona')) {
            Schema::table('itineraries', function (Blueprint $table) {
                $table->string('lokasi_awal_zona', 20)->nullable()->after('lokasi_awal_nama');
            });
        }
        if (! Schema::hasColumn('itineraries', 'lokasi_awal_lat')) {
            Schema::table('itineraries', function (Blueprint $table) {
                $table->decimal('lokasi_awal_lat', 10, 7)->nullable()->after('lokasi_awal_zona');
            });
        }
        if (! Schema::hasColumn('itineraries', 'lokasi_awal_lng')) {
            Schema::table('itineraries', function (Blueprint $table) {
                $table->decimal('lokasi_awal_lng', 10, 7)->nullable()->after('lokasi_awal_lat');
            });
        }
    }

    public function down(): void
    {
        $columns = array_filter([
            'lokasi_awal_nama',
            'lokasi_awal_zona',
            'lokasi_awal_lat',
            'lokasi_awal_lng',
        ], fn (string $column): bool => Schema::hasColumn('itineraries', $column));

        if ($columns !== []) {
            Schema::table('itineraries', function (Blueprint $table) use ($columns) {
                $table->dropColumn(array_values($columns));
            });
        }
    }
};
