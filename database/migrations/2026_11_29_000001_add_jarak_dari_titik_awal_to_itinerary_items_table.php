<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Jarak dari titik awal (hotel/titik kumpul) ke destinasi pertama pada
     * masing-masing hari. Kolom nullable agar item lama tetap valid.
     */
    public function up(): void
    {
        if (Schema::hasColumn('itinerary_items', 'jarak_dari_titik_awal_km')) {
            return;
        }

        Schema::table('itinerary_items', function (Blueprint $table) {
            $table->decimal('jarak_dari_titik_awal_km', 6, 2)
                ->nullable()
                ->after('jarak_dari_sebelumnya_km');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('itinerary_items', 'jarak_dari_titik_awal_km')) {
            Schema::table('itinerary_items', function (Blueprint $table) {
                $table->dropColumn('jarak_dari_titik_awal_km');
            });
        }
    }
};
