<?php

namespace App\Console\Commands;

use App\Models\GearReservation;
use App\Models\GuideAvailability;
use App\Models\MidtransOrder;
use App\Models\Notification;
use App\Models\Pesanan;
use App\Models\PesananGuide;
use App\Models\PesananItem;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ProcessBookingExpirations extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'bookings:process-expirations';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Memeriksa dan melepaskan reservasi guide dan gear yang kedaluwarsa secara otomatis.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $now = Carbon::now();
        $this->info("Menjalankan pemeriksaan kedaluwarsa reservasi pada [{$now->toDateTimeString()}]...");

        $counts = [
            'guides' => 0,
            'gears' => 0,
            'pesanans' => 0,
        ];

        DB::transaction(function () use ($now, &$counts) {
            // 1. Booking guide yang belum dikonfirmasi ATAU sudah diterima tetapi belum dibayar.
            $expiredGuideBookings = PesananGuide::with(['pesanan.user', 'guide'])
                ->whereIn('status', ['menunggu_konfirmasi_guide', 'dikonfirmasi_guide'])
                ->whereNotNull('expires_at')
                ->where('expires_at', '<', $now)
                ->lockForUpdate()
                ->get();

            foreach ($expiredGuideBookings as $pg) {
                $pg->update(['status' => 'kedaluwarsa']);

                GuideAvailability::where('guide_id', $pg->guide_id)
                    ->where(function ($q) use ($pg) {
                        $q->where('booking_ref', 'BOOK-PG-'.$pg->id)
                            ->orWhere('booking_ref', 'PESANAN-'.$pg->pesanan_id)
                            ->orWhere('booking_ref', (string) $pg->pesanan_id);
                    })
                    ->update([
                        'status' => 'tersedia',
                        'booking_ref' => null,
                    ]);

                if ($pg->pesanan && $pg->pesanan->user_id) {
                    Notification::create([
                        'user_id' => $pg->pesanan->user_id,
                        'tipe' => 'pesanan_guide',
                        'judul' => 'Batas Waktu Konfirmasi Pemandu Berakhir',
                        'isi' => 'Waktu konfirmasi untuk pesanan pemandu wisata telah kedaluwarsa. Jadwal pemandu telah dilepas kembali.',
                    ]);
                }

                $counts['guides']++;
            }

            // 2. Pesanan Midtrans yang belum dibayar melewati batas waktu.
            $expiredPesanans = Pesanan::with(['pesananGuide', 'items.reservation'])
                ->where('status_pembayaran', 'belum_bayar')
                ->whereIn('status_pesanan', ['menunggu_pembayaran', 'menunggu_konfirmasi'])
                ->whereNotNull('expires_at')
                ->where('expires_at', '<', $now)
                ->lockForUpdate()
                ->get();

            foreach ($expiredPesanans as $pesanan) {
                $pesanan->update([
                    'status_pembayaran' => 'ditolak',
                    'status_pesanan' => 'dibatalkan',
                    'catatan_admin' => 'Melewati batas waktu pembayaran.',
                ]);

                if ($pesanan->midtrans_order_id) {
                    $pesanan->forceFill(['midtrans_status' => 'expire'])->save();

                    MidtransOrder::where('order_id', $pesanan->midtrans_order_id)
                        ->where('status', 'pending')
                        ->update(['status' => 'expire']);
                }

                if ($pesanan->pesananGuide) {
                    $pesanan->pesananGuide->update(['status' => 'kedaluwarsa']);

                    GuideAvailability::where('guide_id', $pesanan->pesananGuide->guide_id)
                        ->whereIn('booking_ref', [
                            'PESANAN-'.$pesanan->id,
                            (string) $pesanan->id,
                        ])
                        ->update([
                            'status' => 'tersedia',
                            'booking_ref' => null,
                        ]);
                }

                foreach ($pesanan->items as $item) {
                    $item->update(['status' => 'kedaluwarsa']);
                    $item->reservation?->update(['status' => 'dibatalkan']);
                }

                Notification::create([
                    'user_id' => $pesanan->user_id,
                    'tipe' => 'pembayaran',
                    'judul' => 'Pesanan Dibatalkan Otomatis',
                    'isi' => "Pesanan #{$pesanan->id} dibatalkan karena melewati batas waktu pembayaran.",
                ]);

                $counts['pesanans']++;
            }

            // 3. Reservasi gear yang masih ditahan tetapi pesanan induknya sudah kedaluwarsa.
            $expiredGearReservations = GearReservation::with(['gear', 'pesananItem.pesanan'])
                ->where('status', 'ditahan')
                ->whereHas('pesananItem.pesanan', function ($q) use ($now) {
                    $q->where('expires_at', '<', $now)
                        ->whereIn('status_pembayaran', ['belum_bayar', 'ditolak']);
                })
                ->lockForUpdate()
                ->get();

            foreach ($expiredGearReservations as $reservation) {
                $reservation->update(['status' => 'dibatalkan']);

                if ($reservation->pesanan_item_id) {
                    PesananItem::where('id', $reservation->pesanan_item_id)
                        ->whereIn('status', ['menunggu_konfirmasi_mitra', 'dikonfirmasi_mitra'])
                        ->update(['status' => 'dibatalkan']);
                }

                $counts['gears']++;
            }
        });

        $this->info("Pemeriksaan selesai: {$counts['guides']} pesanan guide, {$counts['gears']} reservasi gear, dan {$counts['pesanans']} pesanan kedaluwarsa telah diproses.");

        return Command::SUCCESS;
    }
}
