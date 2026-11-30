<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kolom harga_tiket sudah ada pada instalasi awal. Migrasi ini hanya
     * menjadi pengaman untuk environment lain yang dibuat sebelum kolom
     * tersebut ditambahkan.
     */
    public function up(): void
    {
        if (Schema::hasColumn('destinasis', 'harga_tiket')) {
            return;
        }

        Schema::table('destinasis', function (Blueprint $table) {
            $table->unsignedInteger('harga_tiket')->default(0)->after('tags');
        });
    }

    public function down(): void
    {
        // Tidak menghapus kolom lama agar data harga tiket tidak hilang.
    }
};
