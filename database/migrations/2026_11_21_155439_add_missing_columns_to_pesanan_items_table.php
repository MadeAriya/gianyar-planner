<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kolom yang dipakai controller/model tetapi belum ada di migration awal.
     * Ditambahkan secara kondisional agar aman pada database yang sudah dimodifikasi manual.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('pesanan_items', 'deposit_snapshot')) {
            Schema::table('pesanan_items', function (Blueprint $table) {
                $table->unsignedInteger('deposit_snapshot')->default(0);
            });
        }

        if (! Schema::hasColumn('pesanan_items', 'subtotal')) {
            Schema::table('pesanan_items', function (Blueprint $table) {
                $table->unsignedInteger('subtotal')->default(0);
            });
        }

        if (! Schema::hasColumn('pesanan_items', 'deposit_total')) {
            Schema::table('pesanan_items', function (Blueprint $table) {
                $table->unsignedInteger('deposit_total')->default(0);
            });
        }

        if (! Schema::hasColumn('pesanan_items', 'durasi_hari')) {
            Schema::table('pesanan_items', function (Blueprint $table) {
                $table->unsignedTinyInteger('durasi_hari')->default(1);
            });
        }

        if (! Schema::hasColumn('pesanan_items', 'tanggal_mulai')) {
            Schema::table('pesanan_items', function (Blueprint $table) {
                $table->date('tanggal_mulai')->nullable();
            });
        }

        if (! Schema::hasColumn('pesanan_items', 'tanggal_selesai')) {
            Schema::table('pesanan_items', function (Blueprint $table) {
                $table->date('tanggal_selesai')->nullable();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach ([
            'deposit_snapshot',
            'subtotal',
            'deposit_total',
            'durasi_hari',
            'tanggal_mulai',
            'tanggal_selesai',
        ] as $column) {
            if (Schema::hasColumn('pesanan_items', $column)) {
                Schema::table('pesanan_items', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
