<?php

namespace App\Services\Payment;

use App\Models\AuditLog;
use App\Models\MidtransNotification;
use App\Models\MidtransOrder;
use App\Models\Pesanan;
use Illuminate\Support\Facades\DB;

class MidtransNotificationHandler
{
    public function __construct(
        private readonly MidtransService $midtrans,
        private readonly PaymentSettlementService $settlement,
    ) {}

    /**
     * Proses notifikasi yang signature dan nominalnya sudah tervalidasi.
     * Seluruh perubahan status dilakukan dalam satu transaksi dengan row lock.
     *
     * @param  array<string, mixed>  $payload
     */
    public function handle(MidtransOrder $order, Pesanan $pesanan, array $payload): void
    {
        DB::transaction(function () use ($order, $pesanan, $payload): void {
            /** @var Pesanan $locked */
            $locked = Pesanan::whereKey($pesanan->id)->lockForUpdate()->firstOrFail();

            /** @var MidtransOrder $lockedOrder */
            $lockedOrder = MidtransOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();

            $notification = MidtransNotification::firstOrCreate(
                [
                    'order_id' => $payload['order_id'],
                    'transaction_status' => $payload['transaction_status'],
                    'fraud_status' => (string) ($payload['fraud_status'] ?? ''),
                ],
                [
                    'pesanan_id' => $locked->id,
                    'transaction_id' => $payload['transaction_id'] ?? null,
                    'status_code' => $payload['status_code'],
                    'signature_key' => $payload['signature_key'],
                    'payload' => $payload,
                    'processed_at' => now(),
                ]
            );

            if (! $notification->wasRecentlyCreated) {
                return;
            }

            $outcome = $this->midtrans->mapOutcome($payload);

            // Notifikasi yang terlambat (mis. pending/settlement setelah refund)
            // tetap dicatat, tetapi tidak boleh menurunkan status final pesanan.
            if (! $this->shouldApply($outcome, (string) $locked->status_pembayaran, (string) $lockedOrder->status)) {
                AuditLog::record(null, 'midtrans_notification_stale', 'Pesanan', $locked->id, [
                    'order_id' => $payload['order_id'],
                    'transaction_status' => $payload['transaction_status'],
                    'outcome' => $outcome,
                    'current_payment_status' => $locked->status_pembayaran,
                ]);

                return;
            }

            $lockedOrder->update(['status' => $payload['transaction_status']]);

            $locked->forceFill([
                'midtrans_status' => $payload['transaction_status'],
                'midtrans_transaction_id' => $payload['transaction_id'] ?? null,
                'midtrans_payment_type' => $payload['payment_type'] ?? null,
                'midtrans_fraud_status' => $payload['fraud_status'] ?? null,
            ])->save();

            if ($outcome === 'paid') {
                $this->settlement->settle($locked, 'midtrans', $payload);
            } elseif ($outcome === 'failed') {
                $this->settlement->fail($locked, 'midtrans', $this->failureReason($payload), $payload);
            } elseif ($outcome === 'refund') {
                $this->settlement->refund($locked, 'midtrans', $payload);
            }
        });
    }

    private function shouldApply(string $outcome, string $paymentStatus, string $orderStatus): bool
    {
        // Refund selalu diproses agar dana yang dikembalikan tetap tercatat.
        if ($outcome === 'refund') {
            return true;
        }

        if (in_array($paymentStatus, ['lunas', 'refund'], true)) {
            return false;
        }

        // "capture" sengaja tidak dimasukkan: notifikasi capture dengan
        // fraud_status=challenge harus tetap bisa diikuti notifikasi accept.
        return ! in_array($orderStatus, ['settlement', 'refund', 'partial_refund'], true);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function failureReason(array $payload): string
    {
        return match ($payload['transaction_status'] ?? '') {
            'expire' => 'Pembayaran Midtrans kedaluwarsa.',
            'cancel' => 'Pembayaran dibatalkan.',
            'deny' => 'Pembayaran ditolak oleh penyedia pembayaran.',
            'failure' => 'Pembayaran gagal.',
            default => 'Pembayaran tidak berhasil.',
        };
    }
}
