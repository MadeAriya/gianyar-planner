<?php

namespace App\Services\Payment;

use App\Models\MidtransOrder;
use App\Models\Pesanan;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;
use RuntimeException;

class MidtransService
{
    public function isConfigured(): bool
    {
        $clientKey = (string) config('midtrans.client_key');
        $serverKey = (string) config('midtrans.server_key');

        // Placeholder dari .env.example tidak dianggap sebagai konfigurasi valid.
        return (bool) config('midtrans.enabled')
            && $clientKey !== '' && $serverKey !== ''
            && ! str_contains($clientKey, 'xxxxxxxx')
            && ! str_contains($serverKey, 'xxxxxxxx');
    }

    public function createSnapTransaction(Pesanan $pesanan): MidtransOrder
    {
        // Gunakan ulang transaksi yang masih aktif agar klik "Bayar" berulang
        // tidak membuat beberapa order Midtrans yang bisa terbayar ganda.
        $reusable = MidtransOrder::query()
            ->where('pesanan_id', $pesanan->id)
            ->where('status', 'pending')
            ->whereNotNull('snap_token')
            ->where(function ($query) {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->latest('id')
            ->first();

        if ($reusable) {
            return $reusable;
        }

        $orderId = $this->generateOrderId($pesanan);
        $payload = $this->buildSnapPayload($pesanan, $orderId);

        try {
            $response = Http::withBasicAuth((string) config('midtrans.server_key'), '')
                ->acceptJson()
                ->asJson()
                ->connectTimeout(5)
                ->timeout((int) config('midtrans.timeout_seconds', 15))
                ->post((string) config('midtrans.snap_api_url'), $payload);
        } catch (ConnectionException $e) {
            $this->log()->error('midtrans.snap.connection_failed', [
                'pesanan_id' => $pesanan->id,
                'order_id' => $orderId,
                'message' => $e->getMessage(),
            ]);

            throw new RuntimeException('Gagal menghubungi Midtrans. Silakan coba lagi.', 0, $e);
        }

        if ($response->failed()) {
            $this->log()->error('midtrans.snap.failed', [
                'pesanan_id' => $pesanan->id,
                'order_id' => $orderId,
                'http_status' => $response->status(),
                'error_messages' => $response->json('error_messages'),
            ]);

            throw new RuntimeException('Pembuatan transaksi Midtrans gagal. Silakan coba lagi.');
        }

        $data = $response->json();

        if (! is_array($data) || empty($data['token'])) {
            $this->log()->error('midtrans.snap.invalid_response', [
                'pesanan_id' => $pesanan->id,
                'order_id' => $orderId,
            ]);

            throw new RuntimeException('Respons Midtrans tidak valid.');
        }

        return DB::transaction(function () use ($pesanan, $orderId, $data) {
            $order = MidtransOrder::create([
                'pesanan_id' => $pesanan->id,
                'order_id' => $orderId,
                'snap_token' => $data['token'],
                'redirect_url' => $data['redirect_url'] ?? null,
                'status' => 'pending',
                'expires_at' => now()->addHours((int) config('midtrans.expiry_hours', 24)),
            ]);

            $pesanan->forceFill([
                'snap_token' => $data['token'],
                'midtrans_order_id' => $orderId,
                'midtrans_status' => 'pending',
            ])->save();

            return $order;
        });
    }

    public function verifySignature(array $payload): bool
    {
        $serverKey = (string) config('midtrans.server_key');

        if ($serverKey === '') {
            return false;
        }

        foreach (['order_id', 'status_code', 'gross_amount', 'signature_key'] as $key) {
            if (! isset($payload[$key]) || ! is_string($payload[$key])) {
                return false;
            }
        }

        $expected = hash(
            'sha512',
            $payload['order_id'].$payload['status_code'].$payload['gross_amount'].$serverKey
        );

        return hash_equals($expected, $payload['signature_key']);
    }

    public function amountMatches(array $payload, Pesanan $pesanan): bool
    {
        if (! isset($payload['gross_amount']) || ! is_numeric($payload['gross_amount'])) {
            return false;
        }

        return (int) round((float) $payload['gross_amount']) === (int) $pesanan->total_bayar;
    }

    public function resolveOrder(string $orderId): ?MidtransOrder
    {
        return MidtransOrder::with('pesanan')->where('order_id', $orderId)->first();
    }

    public function mapOutcome(array $payload): string
    {
        $status = $payload['transaction_status'] ?? '';
        $fraud = $payload['fraud_status'] ?? null;

        return match (true) {
            in_array($status, ['capture', 'settlement'], true) && $fraud !== 'challenge' => 'paid',
            in_array($status, ['pending', 'authorize'], true) => 'pending',
            in_array($status, ['deny', 'cancel', 'expire', 'failure'], true) => 'failed',
            in_array($status, ['refund', 'partial_refund'], true) => 'refund',
            default => 'unknown',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSnapPayload(Pesanan $pesanan, string $orderId): array
    {
        $payload = [
            'transaction_details' => [
                'order_id' => $orderId,
                'gross_amount' => (int) $pesanan->total_bayar,
            ],
            'customer_details' => array_filter([
                'first_name' => $pesanan->user?->nama,
                'email' => $pesanan->user?->email,
                'phone' => $pesanan->user?->no_hp,
            ]),
            'expiry' => [
                'start_time' => now()->format('Y-m-d H:i:s O'),
                'unit' => 'hours',
                'duration' => (int) config('midtrans.expiry_hours', 24),
            ],
        ];

        $finishUrl = (string) config('midtrans.finish_redirect_url');

        if ($finishUrl !== '') {
            $payload['callbacks'] = ['finish' => $finishUrl];
        }

        return $payload;
    }

    private function generateOrderId(Pesanan $pesanan): string
    {
        do {
            $orderId = 'GNY-'.$pesanan->id.'-'.now()->format('ymdHis').'-'.Str::lower(Str::random(4));
        } while (MidtransOrder::where('order_id', $orderId)->exists());

        return $orderId;
    }

    private function log(): LoggerInterface
    {
        return Log::channel((string) (config('midtrans.log_channel') ?: 'stack'));
    }
}
