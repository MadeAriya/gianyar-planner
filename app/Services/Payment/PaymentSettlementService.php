<?php

namespace App\Services\Payment;

use App\Models\AuditLog;
use App\Models\GearReservation;
use App\Models\GuideAvailability;
use App\Models\Notification;
use App\Models\Pesanan;
use App\Models\PesananGuide;
use App\Models\PesananItem;
use Illuminate\Support\Str;

class PaymentSettlementService
{
    /**
     * Tandai pesanan lunas dan jalankan seluruh efek sampingnya.
     * Harus dipanggil di dalam DB::transaction dengan baris Pesanan ter-lock.
     *
     * @param  array<string, mixed>  $context
     */
    public function settle(Pesanan $pesanan, string $source, array $context = []): void
    {
        // Status final tidak boleh ditimpa oleh notifikasi yang terlambat.
        if (in_array($pesanan->status_pembayaran, ['lunas', 'refund'], true)) {
            return;
        }

        $pesanan->forceFill([
            'status_pembayaran' => 'lunas',
            'status_pesanan' => 'terkonfirmasi',
            'paid_at' => now(),
            'kode_tiket' => $pesanan->kode_tiket ?: $this->generateTicketCode(),
        ])->save();

        $pesanan->itinerary?->update(['status' => 'terkunci']);

        foreach (PesananGuide::where('pesanan_id', $pesanan->id)->lockForUpdate()->get() as $pesananGuide) {
            $pesananGuide->update(['status' => 'terkonfirmasi']);

            $availabilities = GuideAvailability::query()
                ->where('guide_id', $pesananGuide->guide_id)
                ->whereIn('booking_ref', [
                    'PESANAN-'.$pesanan->id,
                    (string) $pesanan->id,
                ])
                ->lockForUpdate()
                ->get();

            foreach ($availabilities as $availability) {
                $availability->update(['status' => 'terpesan']);
            }
        }

        foreach (PesananItem::where('pesanan_id', $pesanan->id)->lockForUpdate()->get() as $item) {
            $item->update(['status' => 'dikonfirmasi_mitra']);

            $reservations = GearReservation::query()
                ->where('pesanan_item_id', $item->id)
                ->lockForUpdate()
                ->get();

            foreach ($reservations as $reservation) {
                $reservation->update(['status' => 'dikonfirmasi']);
            }
        }

        Notification::create([
            'user_id' => $pesanan->user_id,
            'tipe' => 'pembayaran',
            'judul' => 'Pembayaran Berhasil!',
            'isi' => "Pembayaran pesanan #{$pesanan->id} telah berhasil. Kode tiket: {$pesanan->kode_tiket}.",
        ]);

        AuditLog::record($context['actor_id'] ?? null, 'payment_settled', 'Pesanan', $pesanan->id, [
            'source' => $source,
            'order_id' => $context['order_id'] ?? null,
            'transaction_id' => $context['transaction_id'] ?? null,
        ]);
    }

    /**
     * Tandai pesanan gagal/kedaluwarsa dan lepaskan seluruh slot.
     *
     * @param  array<string, mixed>  $context
     */
    public function fail(Pesanan $pesanan, string $source, string $reason, array $context = []): void
    {
        if (in_array($pesanan->status_pembayaran, ['lunas', 'refund'], true)) {
            return;
        }

        $alreadyFailed = $pesanan->status_pembayaran === 'ditolak';

        $pesanan->forceFill([
            'status_pembayaran' => 'ditolak',
            'status_pesanan' => 'dibatalkan',
            'catatan_admin' => $reason,
        ])->save();

        $this->releaseSlots($pesanan);

        if ($alreadyFailed) {
            return;
        }

        Notification::create([
            'user_id' => $pesanan->user_id,
            'tipe' => 'pembayaran',
            'judul' => 'Pembayaran Tidak Berhasil',
            'isi' => "Pembayaran pesanan #{$pesanan->id} tidak berhasil: {$reason}",
        ]);

        AuditLog::record($context['actor_id'] ?? null, 'payment_failed', 'Pesanan', $pesanan->id, [
            'source' => $source,
            'reason' => $reason,
            'order_id' => $context['order_id'] ?? null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function refund(Pesanan $pesanan, string $source, array $context = []): void
    {
        if ($pesanan->status_pembayaran === 'refund') {
            return;
        }

        $pesanan->forceFill(['status_pembayaran' => 'refund'])->save();
        $this->releaseSlots($pesanan);

        Notification::create([
            'user_id' => $pesanan->user_id,
            'tipe' => 'pembayaran',
            'judul' => 'Pembayaran Dikembalikan',
            'isi' => "Pembayaran pesanan #{$pesanan->id} telah diproses untuk pengembalian dana.",
        ]);

        AuditLog::record($context['actor_id'] ?? null, 'payment_refunded', 'Pesanan', $pesanan->id, [
            'source' => $source,
            'order_id' => $context['order_id'] ?? null,
        ]);
    }

    private function releaseSlots(Pesanan $pesanan): void
    {
        foreach (PesananGuide::where('pesanan_id', $pesanan->id)->lockForUpdate()->get() as $pesananGuide) {
            $pesananGuide->update(['status' => 'dibatalkan']);

            $availabilities = GuideAvailability::query()
                ->where('guide_id', $pesananGuide->guide_id)
                ->whereIn('booking_ref', [
                    'PESANAN-'.$pesanan->id,
                    (string) $pesanan->id,
                ])
                ->lockForUpdate()
                ->get();

            foreach ($availabilities as $availability) {
                $availability->update(['status' => 'tersedia', 'booking_ref' => null]);
            }
        }

        foreach (PesananItem::where('pesanan_id', $pesanan->id)->lockForUpdate()->get() as $item) {
            $item->update(['status' => 'dibatalkan']);

            $reservations = GearReservation::query()
                ->where('pesanan_item_id', $item->id)
                ->lockForUpdate()
                ->get();

            foreach ($reservations as $reservation) {
                $reservation->update(['status' => 'dibatalkan']);
            }
        }
    }

    private function generateTicketCode(): string
    {
        do {
            $code = 'GNY-'.strtoupper(Str::random(8));
        } while (Pesanan::where('kode_tiket', $code)->exists());

        return $code;
    }
}
