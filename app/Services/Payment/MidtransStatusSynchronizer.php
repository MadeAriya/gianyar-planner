<?php

namespace App\Services\Payment;

use App\Models\AuditLog;
use App\Models\MidtransOrder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;

class MidtransStatusSynchronizer
{
    public function __construct(
        private readonly MidtransService $midtrans,
        private readonly MidtransNotificationHandler $handler,
    ) {}

    /**
     * Sinkronkan pesanan dengan status transaksi terbaru dari Midtrans.
     * Mengembalikan true jika pesanan berakhir lunas.
     */
    public function sync(MidtransOrder $order): bool
    {
        $pesanan = $order->pesanan;

        if (! $pesanan) {
            return false;
        }

        if (in_array($pesanan->status_pembayaran, ['lunas', 'refund'], true)) {
            return $pesanan->isLunas();
        }

        $payload = $this->midtrans->fetchTransactionStatus($order);

        if ($payload === null) {
            return false;
        }

        if (! $this->midtrans->amountMatches($payload, $pesanan)) {
            $this->log()->warning('midtrans.status.amount_mismatch', [
                'order_id' => $order->order_id,
                'expected' => $pesanan->total_bayar,
                'received' => $payload['gross_amount'] ?? null,
            ]);

            AuditLog::record(null, 'midtrans_status_check_rejected', 'Pesanan', $pesanan->id, [
                'reason' => 'amount_mismatch',
                'order_id' => $order->order_id,
                'expected' => $pesanan->total_bayar,
                'received' => $payload['gross_amount'] ?? null,
            ]);

            return false;
        }

        try {
            $this->handler->handle($order, $pesanan, $payload);
        } catch (QueryException $e) {
            if ((string) $e->getCode() !== '23000') {
                throw $e;
            }

            $this->log()->warning('midtrans.status.duplicate_race', [
                'order_id' => $order->order_id,
            ]);
        }

        $pesanan->refresh();

        return $pesanan->isLunas();
    }

    private function log(): LoggerInterface
    {
        return Log::channel((string) (config('midtrans.log_channel') ?: 'stack'));
    }
}
