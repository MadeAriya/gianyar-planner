<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $columns = [
            'snap_token' => fn (Blueprint $table) => $table->text('snap_token')->nullable(),
            'midtrans_order_id' => fn (Blueprint $table) => $table->string('midtrans_order_id', 50)->nullable(),
            'midtrans_transaction_id' => fn (Blueprint $table) => $table->string('midtrans_transaction_id', 100)->nullable(),
            'midtrans_payment_type' => fn (Blueprint $table) => $table->string('midtrans_payment_type', 50)->nullable(),
            'midtrans_status' => fn (Blueprint $table) => $table->string('midtrans_status', 30)->nullable(),
            'midtrans_fraud_status' => fn (Blueprint $table) => $table->string('midtrans_fraud_status', 30)->nullable(),
            'paid_at' => fn (Blueprint $table) => $table->timestamp('paid_at')->nullable(),
        ];

        // Aman untuk database yang kolomnya sudah ditambahkan manual.
        foreach ($columns as $column => $definition) {
            if (! Schema::hasColumn('pesanans', $column)) {
                Schema::table('pesanans', function (Blueprint $table) use ($definition) {
                    $definition($table);
                });
            }
        }

        Schema::create('midtrans_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pesanan_id')->constrained('pesanans')->cascadeOnDelete();
            $table->string('order_id', 50)->unique();
            $table->text('snap_token')->nullable();
            $table->text('redirect_url')->nullable();
            $table->string('status', 30)->default('pending');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('midtrans_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pesanan_id')->nullable()->constrained('pesanans')->nullOnDelete();
            $table->string('order_id', 50)->index();
            $table->string('transaction_id', 100)->nullable();
            $table->string('transaction_status', 30);
            $table->string('status_code', 10);
            $table->string('fraud_status', 30)->default('');
            $table->string('signature_key', 128);
            $table->json('payload');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            // signature_key hanya bergantung pada order_id+status_code+gross_amount,
            // sehingga status berbeda (mis. settlement lalu refund) bisa memiliki
            // signature yang sama. Idempotensi karena itu memakai kombinasi status.
            // fraud_status ikut disertakan agar capture "challenge" yang kemudian
            // di-approve tetap diproses; nilainya disimpan sebagai string kosong.
            $table->unique(
                ['order_id', 'transaction_status', 'fraud_status'],
                'midtrans_notifications_unique'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('midtrans_notifications');
        Schema::dropIfExists('midtrans_orders');

        foreach ([
            'snap_token',
            'midtrans_order_id',
            'midtrans_transaction_id',
            'midtrans_payment_type',
            'midtrans_status',
            'midtrans_fraud_status',
            'paid_at',
        ] as $column) {
            if (Schema::hasColumn('pesanans', $column)) {
                Schema::table('pesanans', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
