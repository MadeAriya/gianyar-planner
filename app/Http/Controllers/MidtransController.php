<?php

namespace App\Http\Controllers;

use App\Models\MidtransNotification;
use App\Models\Pesanan;
use App\Services\Payment\MidtransService;
use App\Services\Payment\PaymentSettlementService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;
use RuntimeException;

class MidtransController extends Controller
{
    public function createSnap(
        Request $request,
        Pesanan $pesanan,
        MidtransService $midtrans,
    ): JsonResponse {
        abort_unless((int) $pesanan->user_id === (int) $request->user()->id, 403);
        abort_unless($pesanan->status_pembayaran === 'belum_bayar', 422, 'Pesanan ini tidak dapat dibayar.');
        abort_unless($midtrans->isConfigured(), 503, 'Pembayaran Midtrans belum dikonfigurasi.');

        try {
            $order = $midtrans->createSnapTransaction($pesanan->loadMissing('user'));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }

        return response()->json([
            'token' => $order->snap_token,
            'redirect_url' => $order->redirect_url,
        ]);
    }

    public function notification(
        Request $request,
        MidtransService $midtrans,
        PaymentSettlementService $settlement,
    ): JsonResponse {
        $payload = $request->all();

        if (! $midtrans->verifySignature($payload)) {
            $this->log()->warning('midtrans.notification.invalid_signature', [
                'order_id' => $payload['order_id'] ?? null,
                'ip' => $request->ip(),
            ]);

            return response()->json(['message' => 'Invalid signature'], 403);
        }

        if (! isset($payload['transaction_status'], $payload['status_code'])) {
            $this->log()->warning('midtrans.notification.incomplete_payload', [
                'order_id' => $payload['order_id'] ?? null,
            ]);

            return response()->json(['message' => 'Ignored']);
        }

        $order = $midtrans->resolveOrder((string) $payload['order_id']);

        if (! $order || ! $order->pesanan) {
            $this->log()->warning('midtrans.notification.order_not_found', [
                'order_id' => $payload['order_id'],
            ]);

            // Balas 200 agar Midtrans tidak melakukan retry tanpa henti.
            return response()->json(['message' => 'Ignored']);
        }

        $pesanan = $order->pesanan;

        if (! $midtrans->amountMatches($payload, $pesanan)) {
            $this->log()->error('midtrans.notification.amount_mismatch', [
                'order_id' => $payload['order_id'],
                'expected' => $pesanan->total_bayar,
                'received' => $payload['gross_amount'] ?? null,
            ]);

            return response()->json(['message' => 'Ignored']);
        }

        try {
            DB::transaction(function () use ($order, $pesanan, $payload, $midtrans, $settlement) {
                $locked = Pesanan::whereKey($pesanan->id)->lockForUpdate()->firstOrFail();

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

                $order->update(['status' => $payload['transaction_status']]);

                $locked->forceFill([
                    'midtrans_status' => $payload['transaction_status'],
                    'midtrans_transaction_id' => $payload['transaction_id'] ?? null,
                    'midtrans_payment_type' => $payload['payment_type'] ?? null,
                    'midtrans_fraud_status' => $payload['fraud_status'] ?? null,
                ])->save();

                $outcome = $midtrans->mapOutcome($payload);

                if ($outcome === 'paid') {
                    $settlement->settle($locked, 'midtrans', $payload);
                } elseif ($outcome === 'failed') {
                    $settlement->fail($locked, 'midtrans', $this->failureReason($payload), $payload);
                } elseif ($outcome === 'refund') {
                    $settlement->refund($locked, 'midtrans', $payload);
                }
            });
        } catch (QueryException $e) {
            // Backstop jika dua notifikasi identik masuk bersamaan.
            if ((string) $e->getCode() !== '23000') {
                throw $e;
            }

            $this->log()->warning('midtrans.notification.duplicate_race', [
                'order_id' => $payload['order_id'],
            ]);
        }

        return response()->json(['message' => 'OK']);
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

    private function log(): LoggerInterface
    {
        return Log::channel((string) (config('midtrans.log_channel') ?: 'stack'));
    }
}
