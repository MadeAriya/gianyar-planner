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
        // Kunci baris pesanan selama pembuatan Snap. Ini mencegah dua klik
        // bersamaan menghasilkan dua order yang bisa dibayar, sekaligus
        // mencegah webhook mengubah status menjadi lunas di tengah proses.
        return DB::transaction(function () use ($pesanan): MidtransOrder {
            /** @var Pesanan $locked */
            $locked = Pesanan::whereKey($pesanan->id)->lockForUpdate()->firstOrFail();

            if ($locked->status_pembayaran !== 'belum_bayar') {
                throw new RuntimeException('Pesanan ini tidak dapat dibayar.');
            }

            // Gunakan ulang transaksi yang masih aktif agar klik "Bayar" berulang
            // tidak membuat beberapa order Midtrans yang bisa terbayar ganda.
            /** @var MidtransOrder|null $reusable */
            $reusable = MidtransOrder::query()
                ->where('pesanan_id', $locked->id)
                ->where('status', 'pending')
                ->whereNotNull('snap_token')
                ->where(function ($query): void {
                    $query->whereNull('expires_at')
                        ->orWhere('expires_at', '>', now());
                })
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($reusable) {
                return $reusable;
            }

            $orderId = $this->generateOrderId($locked);
            $data = $this->requestSnapToken(
                $this->buildSnapPayload($locked->loadMissing('user'), $orderId),
                $locked,
                $orderId,
            );

            // Re-check setelah panggilan HTTP: lock masih aktif, jadi status
            // tidak mungkin berubah oleh webhook lain selama transaksi ini.
            $locked->refresh();

            if ($locked->status_pembayaran !== 'belum_bayar') {
                throw new RuntimeException('Pesanan ini tidak dapat dibayar.');
            }

            if (MidtransOrder::where('order_id', $orderId)->exists()) {
                throw new RuntimeException('Transaksi Midtrans sudah dibuat. Silakan muat ulang halaman.');
            }

            $order = MidtransOrder::create([
                'pesanan_id' => $locked->id,
                'order_id' => $orderId,
                'snap_token' => $data['token'],
                'redirect_url' => $data['redirect_url'] ?? null,
                'status' => 'pending',
                'expires_at' => now()->addHours((int) config('midtrans.expiry_hours', 24)),
            ]);

            $locked->forceFill([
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

    /**
     * Ambil status terbaru langsung dari Midtrans.
     * Dipakai sebagai fallback ketika webhook tidak dapat menjangkau server lokal.
     *
     * @return array<string, mixed>|null
     */
    public function fetchTransactionStatus(MidtransOrder $order): ?array
    {
        $serverKey = (string) config('midtrans.server_key');
        $baseUrl = (string) config('midtrans.status_api_url');

        if ($serverKey === '' || $baseUrl === '' || $order->order_id === '') {
            return null;
        }

        $url = rtrim($baseUrl, '/').'/'.rawurlencode($order->order_id).'/status';

        try {
            $response = Http::withBasicAuth($serverKey, '')
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout((int) config('midtrans.timeout_seconds', 15))
                ->get($url);
        } catch (ConnectionException $e) {
            $this->log()->warning('midtrans.status.connection_failed', [
                'order_id' => $order->order_id,
                'message' => $e->getMessage(),
            ]);

            return null;
        }

        if ($response->failed()) {
            $this->log()->warning('midtrans.status.failed', [
                'order_id' => $order->order_id,
                'http_status' => $response->status(),
            ]);

            return null;
        }

        $payload = $response->json();

        if (! is_array($payload) || empty($payload['transaction_status'])) {
            $this->log()->warning('midtrans.status.invalid_response', [
                'order_id' => $order->order_id,
            ]);

            return null;
        }

        $resolvedOrderId = (string) ($payload['order_id'] ?? '');
        $statusCode = (string) ($payload['status_code'] ?? '');
        $grossAmount = (string) ($payload['gross_amount'] ?? '');

        if ($resolvedOrderId !== $order->order_id || $statusCode === '' || $grossAmount === '') {
            $this->log()->warning('midtrans.status.incomplete_payload', [
                'order_id' => $order->order_id,
                'resolved_order_id' => $resolvedOrderId,
            ]);

            return null;
        }

        // Status API tidak mengirim signature. Karena request ini dibuat oleh
        // server kita dengan Basic Auth server key, signature dihitung ulang agar
        // payload dapat diproses oleh handler notifikasi yang sama.
        $payload['signature_key'] = hash(
            'sha512',
            $resolvedOrderId.$statusCode.$grossAmount.$serverKey
        );

        return $payload;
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
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function requestSnapToken(array $payload, Pesanan $pesanan, string $orderId): array
    {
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

        return $data;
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

        $itemDetails = $this->buildItemDetails($pesanan);

        if ($itemDetails !== []) {
            $payload['item_details'] = $itemDetails;
        }

        $finishUrl = (string) config('midtrans.finish_redirect_url');

        if ($finishUrl !== '') {
            $payload['callbacks'] = ['finish' => $finishUrl];
        }

        return $payload;
    }

    /**
     * Rincian item Midtrans: jasa guide, sewa gear, deposit, dan tiket
     * destinasi dalam SATU transaksi. Jumlah price*quantity selalu disamakan
     * dengan gross_amount agar transaksi diterima Snap.
     *
     * @return array<int, array{id: string, price: int, quantity: int, name: string}>
     */
    private function buildItemDetails(Pesanan $pesanan): array
    {
        $pesanan->loadMissing(['itinerary', 'pesananGuide', 'items.gear']);

        $items = [];
        $durasi = max(1, (int) ($pesanan->itinerary?->durasi ?? 1));

        if ($pesanan->pesananGuide) {
            $tarif = (int) $pesanan->pesananGuide->tarif_snapshot;

            if ($tarif > 0) {
                $items[] = [
                    'id' => $this->itemId('GUIDE-'.$pesanan->pesananGuide->id),
                    'price' => $tarif,
                    'quantity' => $durasi,
                    'name' => $this->itemName("Jasa Tour Guide {$durasi} Hari"),
                ];
            }
        }

        foreach ($pesanan->items as $item) {
            $qty = (int) $item->qty;
            $hari = max(1, (int) $item->jumlah_hari);
            $harga = (int) $item->harga_snapshot;

            if ($qty <= 0 || $harga <= 0) {
                continue;
            }

            $items[] = [
                'id' => $this->itemId('GEAR-'.$item->id),
                'price' => $harga * $hari,
                'quantity' => $qty,
                'name' => $this->itemName($item->gear?->nama_barang ?? 'Sewa Perlengkapan'),
            ];

            $deposit = (int) $item->deposit_total;

            if ($deposit > 0) {
                $items[] = [
                    'id' => $this->itemId('DEPOSIT-'.$item->id),
                    'price' => $deposit,
                    'quantity' => 1,
                    'name' => $this->itemName('Deposit '.($item->gear?->nama_barang ?? 'Perlengkapan')),
                ];
            }
        }

        foreach ($pesanan->rincianTiket() as $tiket) {
            $harga = (int) ($tiket['harga_satuan'] ?? 0);
            $qty = (int) ($tiket['jumlah_orang'] ?? 0);

            // Destinasi gratis tidak dikirim sebagai item berbayar.
            if ($harga <= 0 || $qty <= 0) {
                continue;
            }

            $items[] = [
                'id' => $this->itemId('TIKET-'.$pesanan->id.'-'.($tiket['destinasi_id'] ?? 'X')),
                'price' => $harga,
                'quantity' => $qty,
                'name' => $this->itemName('Tiket '.($tiket['nama_destinasi'] ?? 'Destinasi')),
            ];
        }

        if ($items === []) {
            return [];
        }

        $sum = array_sum(array_map(
            fn (array $item): int => $item['price'] * $item['quantity'],
            $items,
        ));

        $difference = (int) $pesanan->total_bayar - $sum;

        if ($difference < 0) {
            // Diskon bundle harus tampil sebagai baris tersendiri, bukan
            // "penyesuaian" generik, agar audit pembayaran mudah dibaca.
            $items[] = [
                'id' => 'DISKON-BUNDLE',
                'price' => $difference,
                'quantity' => 1,
                'name' => 'Diskon Bundle',
            ];
        } elseif ($difference > 0) {
            $items[] = [
                'id' => 'PENYESUAIAN-HARGA',
                'price' => $difference,
                'quantity' => 1,
                'name' => 'Penyesuaian Harga',
            ];
        }

        return $items;
    }

    private function itemName(string $name): string
    {
        return mb_substr($name, 0, 50);
    }

    private function itemId(string $id): string
    {
        return mb_substr($id, 0, 50);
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
