<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\MidtransOrder;
use App\Models\Pesanan;
use App\Services\Payment\MidtransNotificationHandler;
use App\Services\Payment\MidtransService;
use App\Services\Payment\MidtransStatusSynchronizer;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            'order_id' => $order->order_id,
        ]);
    }

    /**
     * Halaman finish Snap/redirect Midtrans.
     * Mengecek status langsung ke API Midtrans agar pembayaran yang berhasil
     * tetap tercatat meskipun webhook tidak dapat menjangkau server lokal.
     */
    public function finish(
        Request $request,
        MidtransStatusSynchronizer $synchronizer,
    ): RedirectResponse {
        $orderId = (string) $request->query('order_id', '');

        if ($orderId === '') {
            return redirect()
                ->route('pesanan.index')
                ->with('info', 'Pembayaran selesai. Silakan buka detail pesanan untuk melihat status terbaru.');
        }

        $order = MidtransOrder::with('pesanan')->where('order_id', $orderId)->first();

        if (! $order || ! $order->pesanan) {
            return redirect()
                ->route('pesanan.index')
                ->with('info', 'Pembayaran sedang diproses. Status akan diperbarui otomatis.');
        }

        abort_unless((int) $order->pesanan->user_id === (int) $request->user()->id, 403);

        try {
            $settled = $synchronizer->sync($order);
        } catch (\Throwable $e) {
            $this->log()->error('midtrans.finish.sync_failed', [
                'order_id' => $orderId,
                'message' => $e->getMessage(),
            ]);
            $settled = false;
        }

        $redirectUrl = $settled
            ? route('pesanan.show', $order->pesanan).'#e-tiket'
            : route('pesanan.show', $order->pesanan);

        return redirect($redirectUrl)->with(
            $settled ? 'success' : 'info',
            $settled
                ? 'Pembayaran berhasil. E-tiket Anda sudah aktif.'
                : 'Pembayaran sedang diproses. Jika sudah dibayar, klik Cek Status Pembayaran.'
        );
    }

    public function notification(
        Request $request,
        MidtransService $midtrans,
        MidtransNotificationHandler $handler,
    ): JsonResponse {
        $payload = $request->all();

        if (! $midtrans->verifySignature($payload)) {
            $this->log()->warning('midtrans.notification.invalid_signature', [
                'order_id' => $payload['order_id'] ?? null,
                'ip' => $request->ip(),
            ]);
            AuditLog::record(null, 'midtrans_notification_rejected', 'Pesanan', null, [
                'reason' => 'invalid_signature',
                'order_id' => $payload['order_id'] ?? null,
                'ip' => $request->ip(),
            ]);

            return response()->json(['message' => 'Invalid signature'], 403);
        }

        if (! isset($payload['transaction_status'], $payload['status_code'])) {
            $this->log()->warning('midtrans.notification.incomplete_payload', [
                'order_id' => $payload['order_id'] ?? null,
            ]);
            AuditLog::record(null, 'midtrans_notification_rejected', 'Pesanan', null, [
                'reason' => 'incomplete_payload',
                'order_id' => $payload['order_id'] ?? null,
            ]);

            return response()->json(['message' => 'Ignored']);
        }

        $order = $midtrans->resolveOrder((string) $payload['order_id']);

        if (! $order || ! $order->pesanan) {
            $this->log()->warning('midtrans.notification.order_not_found', [
                'order_id' => $payload['order_id'],
            ]);
            AuditLog::record(null, 'midtrans_notification_rejected', 'Pesanan', null, [
                'reason' => 'order_not_found',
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
            AuditLog::record(null, 'midtrans_notification_rejected', 'Pesanan', $pesanan->id, [
                'reason' => 'amount_mismatch',
                'order_id' => $payload['order_id'],
                'expected' => $pesanan->total_bayar,
                'received' => $payload['gross_amount'] ?? null,
            ]);

            return response()->json(['message' => 'Ignored']);
        }

        try {
            $handler->handle($order, $pesanan, $payload);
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

    private function log(): LoggerInterface
    {
        return Log::channel((string) (config('midtrans.log_channel') ?: 'stack'));
    }
}
