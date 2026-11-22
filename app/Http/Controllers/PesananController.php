<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Destinasi;
use App\Models\GearReservation;
use App\Models\GuideAvailability;
use App\Models\Itinerary;
use App\Models\ItineraryItem;
use App\Models\Notification;
use App\Models\Pesanan;
use App\Models\PesananGuide;
use App\Models\PesananItem;
use App\Models\TourGuide;
use App\Models\TravelGear;
use App\Services\Payment\MidtransService;
use App\Services\Payment\PesananPricingService;
use App\Support\JsonStore;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PesananController extends Controller
{
    public function __construct(
        private readonly PesananPricingService $pricing,
        private readonly MidtransService $midtrans,
    ) {}

    public function ringkasan(): View|RedirectResponse
    {
        $itinerary = session('itinerary');
        $preferensi = session('preferensi');

        if (! $itinerary || ! $preferensi) {
            return redirect()->route('preferensi.create');
        }

        if (! Auth::check()) {
            return redirect()->route('login')->with('info', 'Silakan masuk atau buat akun terlebih dahulu untuk melanjutkan pemesanan.');
        }

        $selectedGuideId = session('selected_guide');
        $selectedGears = session('selected_gears', []);
        $isBundle = (bool) session('is_bundle', false);

        $pricing = $this->pricing->calculate(
            $itinerary,
            $selectedGuideId ? (int) $selectedGuideId : null,
            $selectedGears,
            $isBundle,
        );

        return view('pesanan.ringkasan', [
            'itinerary' => $itinerary,
            'preferensi' => $preferensi,
            'guide' => $pricing['guide'],
            'guideCost' => $pricing['guide_cost'],
            'gearDetails' => $pricing['gear_details'],
            'gearCost' => $pricing['gear_cost'],
            'depositCost' => $pricing['deposit_cost'],
            'totalBayar' => $pricing['total'],
            'discount' => $pricing['discount'],
            'isBundle' => $isBundle,
            'bundleDiscount' => (float) config('gianyar.bundle_discount', 0.10),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (! Auth::check()) {
            return redirect()->route('login')->with('error', 'Sesi Anda telah berakhir. Silakan masuk kembali.');
        }

        $user = Auth::user();
        $itinerary = session('itinerary');
        $preferensi = session('preferensi');

        if (! $itinerary || ! $preferensi) {
            return redirect()->route('preferensi.create')->with('error', 'Data itinerary tidak ditemukan. Silakan buat itinerary baru.');
        }

        $selectedGuideId = session('selected_guide');
        $selectedGuideId = $selectedGuideId ? (int) $selectedGuideId : null;
        $selectedGears = session('selected_gears', []);
        $isBundle = (bool) session('is_bundle', false);

        // Harga selalu dihitung ulang dari database, bukan dari input client.
        $pricing = $this->pricing->calculate($itinerary, $selectedGuideId, $selectedGears, $isBundle);
        $totalBayar = $pricing['total'];

        $dates = $this->extractDatesFromItinerary($itinerary);
        $startDate = $dates[0] ?? Carbon::today()->toDateString();
        $endDate = end($dates) ?: $startDate;
        $durasi = max(1, count($dates));
        $expiryHours = (int) config('midtrans.expiry_hours', 24);

        try {
            $pesanan = DB::transaction(function () use (
                $user, $itinerary, $selectedGuideId, $selectedGears,
                $dates, $startDate, $endDate, $durasi, $totalBayar, $expiryHours
            ) {
                // 1. Simpan Header Itinerary ke Database
                $itineraryModel = Itinerary::create([
                    'user_id' => $user->id,
                    'tgl_berangkat' => $startDate,
                    'tgl_pulang' => $endDate,
                    'durasi' => $durasi,
                    'jumlah_orang' => (int) ($itinerary['jumlah_orang'] ?? 2),
                    'kategori' => $itinerary['kategori'] ?? ['alam'],
                    'tipe_traveler' => $itinerary['tipe_traveler'] ?? 'couple',
                    'tingkat_fisik' => $itinerary['tingkat_fisik'] ?? 'sedang',
                    'status' => 'terkunci',
                    'seed' => $itinerary['seed'] ?? crc32(uniqid()),
                    'seed_dasar' => $itinerary['seed_dasar'] ?? crc32(session()->getId()),
                    'versi' => 1,
                    'jumlah_edit' => 0,
                ]);

                // 2. Simpan Item Destinasi Itinerary
                if (! empty($itinerary['jadwal']) && is_array($itinerary['jadwal'])) {
                    foreach ($itinerary['jadwal'] as $day) {
                        $hariKe = (int) ($day['hari_ke'] ?? 1);
                        if (empty($day['items']) || ! is_array($day['items'])) {
                            continue;
                        }

                        foreach ($day['items'] as $idx => $item) {
                            $destinasiId = $item['id'] ?? null;
                            if (! Destinasi::where('id', $destinasiId)->exists()) {
                                $destinasi = Destinasi::where('slug', $item['slug'] ?? '')->first();
                                $destinasiId = $destinasi ? $destinasi->id : Destinasi::value('id');
                            }

                            ItineraryItem::create([
                                'itinerary_id' => $itineraryModel->id,
                                'destinasi_id' => $destinasiId,
                                'hari_ke' => $hariKe,
                                'urutan' => $idx + 1,
                                'slot' => $item['slot'] ?? 'pagi',
                                'slot_label' => $item['slot_label'] ?? ucfirst($item['slot'] ?? 'Pagi'),
                                'jam_mulai' => $item['jam_mulai'] ?? '08:30',
                                'jam_selesai' => $item['jam_selesai'] ?? '10:00',
                                'durasi_menit' => (int) ($item['durasi_menit'] ?? 90),
                                'alasan' => $item['alasan'] ?? null,
                                'is_locked' => false,
                                'sumber' => 'generator',
                            ]);
                        }
                    }
                }

                // 3. Simpan Header Pesanan
                $pesanan = Pesanan::create([
                    'user_id' => $user->id,
                    'itinerary_id' => $itineraryModel->id,
                    'kode_tiket' => null,
                    'tgl_pesan' => Carbon::today(),
                    'total_bayar' => $totalBayar,
                    'status_pembayaran' => 'belum_bayar',
                    'bukti_upload' => null,
                    'status_pesanan' => 'menunggu_pembayaran',
                    'expires_at' => Carbon::now()->addHours($expiryHours),
                ]);

                // 4. Pesanan Tour Guide (dengan row-lock pessimistic)
                if ($selectedGuideId) {
                    $guide = TourGuide::with('user')->find($selectedGuideId);

                    if ($guide) {
                        $availabilities = GuideAvailability::where('guide_id', $guide->id)
                            ->whereIn('tanggal', $dates)
                            ->lockForUpdate()
                            ->get();

                        $isFullyAvailable = ($availabilities->count() === count($dates))
                            && $availabilities->every(fn ($a) => $a->status === 'tersedia');

                        if (! $isFullyAvailable) {
                            throw ValidationException::withMessages([
                                'pesanan' => "Pemandu wisata {$guide->user->nama} baru saja dipesan oleh pengguna lain untuk salah satu tanggal perjalanan Anda. Silakan pilih pemandu lain.",
                            ]);
                        }

                        foreach ($availabilities as $avail) {
                            $avail->update([
                                'status' => 'ditahan',
                                'booking_ref' => 'PESANAN-'.$pesanan->id,
                            ]);
                        }

                        PesananGuide::create([
                            'pesanan_id' => $pesanan->id,
                            'guide_id' => $guide->id,
                            'tanggal_mulai' => $startDate,
                            'tanggal_selesai' => $endDate,
                            'tarif_snapshot' => $guide->tarif_per_hari,
                            'status' => 'menunggu_konfirmasi_guide',
                            'expires_at' => Carbon::now()->addHours($expiryHours),
                        ]);

                        Notification::create([
                            'user_id' => $guide->user_id,
                            'tipe' => 'booking_guide',
                            'judul' => 'Permintaan Pemanduan Wisata Baru!',
                            'isi' => "Wisatawan {$user->nama} memesan jasa pemanduan Anda untuk tanggal {$startDate} s/d {$endDate} ({$durasi} hari).",
                        ]);
                    }
                }

                // 5. Pesanan Travel Gear (dengan row-lock pessimistic)
                if (! empty($selectedGears)) {
                    foreach ($selectedGears as $gearId => $qty) {
                        $qty = (int) $qty;
                        if ($qty <= 0) {
                            continue;
                        }

                        $gear = TravelGear::with('mitra')->where('id', $gearId)->lockForUpdate()->first();
                        if (! $gear) {
                            continue;
                        }

                        if ($gear->stokTersedia($startDate, $endDate) < $qty) {
                            throw ValidationException::withMessages([
                                'pesanan' => "Stok barang '{$gear->nama_barang}' dari mitra ".($gear->mitra?->nama_usaha ?? 'Mitra').' tidak mencukupi untuk rentang tanggal tersebut.',
                            ]);
                        }

                        $itemDurasi = ($gear->tipe === 'sewa') ? $durasi : 1;
                        $itemSubtotal = $gear->harga * $itemDurasi * $qty;
                        $itemDeposit = ($gear->tipe === 'sewa') ? ($gear->deposit * $qty) : 0;

                        $pesananItem = PesananItem::create([
                            'pesanan_id' => $pesanan->id,
                            'gear_id' => $gear->id,
                            'mitra_id' => $gear->mitra_id,
                            'qty' => $qty,
                            'harga_snapshot' => $gear->harga,
                            'deposit_snapshot' => $gear->deposit,
                            'subtotal' => $itemSubtotal,
                            'deposit_total' => $itemDeposit,
                            'jumlah_hari' => $itemDurasi,
                            'durasi_hari' => $itemDurasi,
                            'tanggal_mulai' => $startDate,
                            'tanggal_selesai' => $endDate,
                            'metode_serah' => $gear->mitra->metode_serah ?? 'keduanya',
                            'status' => 'menunggu_konfirmasi_mitra',
                        ]);

                        GearReservation::create([
                            'gear_id' => $gear->id,
                            'pesanan_item_id' => $pesananItem->id,
                            'tanggal_mulai' => $startDate,
                            'tanggal_selesai' => $endDate,
                            'qty' => $qty,
                            'status' => 'ditahan',
                        ]);

                        Notification::create([
                            'user_id' => $gear->mitra->user_id,
                            'tipe' => 'pesanan_gear',
                            'judul' => 'Pesanan Perlengkapan Masuk!',
                            'isi' => "Wisatawan {$user->nama} memesan {$gear->nama_barang} (x{$qty}) untuk periode {$startDate} s/d {$endDate}.",
                        ]);
                    }
                }

                // 6. Audit Log
                AuditLog::record($user->id, 'create_pesanan', 'Pesanan', $pesanan->id, [
                    'total_bayar' => $totalBayar,
                    'guide_id' => $selectedGuideId,
                    'gears_count' => count($selectedGears),
                    'payment_channel' => 'midtrans',
                ]);

                return $pesanan;
            });
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('pesanan.store.failed', [
                'user_id' => $user->id,
                'message' => $e->getMessage(),
            ]);

            return back()->withInput()->with('error', 'Terjadi kesalahan saat membuat pesanan. Silakan coba lagi.');
        }

        session()->forget(['itinerary', 'preferensi', 'selected_guide', 'selected_gears', 'is_bundle']);

        return redirect()
            ->route('pesanan.bayar', $pesanan)
            ->with('success', 'Pesanan #'.$pesanan->id.' berhasil dibuat. Silakan selesaikan pembayaran.');
    }

    public function bayar(Pesanan $pesanan): View|RedirectResponse
    {
        abort_unless((int) $pesanan->user_id === (int) Auth::id(), 403);

        if ($pesanan->status_pembayaran === 'lunas') {
            return redirect()->route('pesanan.index')->with('info', 'Pesanan ini sudah lunas.');
        }

        abort_unless($pesanan->status_pembayaran === 'belum_bayar', 404);

        $pesanan->loadMissing(['itinerary', 'pesananGuide.guide.user', 'items.gear']);

        $midtransReady = $this->midtrans->isConfigured();

        return view('pesanan.bayar', compact('pesanan', 'midtransReady'));
    }

    public function index(): View
    {
        $user = Auth::user();

        if ($user) {
            $pesananEloquent = Pesanan::with(['itinerary', 'pesananGuide.guide.user', 'items.gear', 'items.mitra'])
                ->where('user_id', $user->id)
                ->latest()
                ->get();
        } else {
            $pesananEloquent = collect();
        }

        // Mapping agar kompatibel penuh dengan blade view lama maupun baru.
        $pesanan = $pesananEloquent->map(function (Pesanan $p) {
            return [
                'id' => $p->id,
                'email' => $p->user->email ?? '',
                'tgl_pesan' => $p->tgl_pesan ? $p->tgl_pesan->format('d M Y') : now()->format('d M Y'),
                'total_bayar' => $p->total_bayar,
                'status_pesanan' => match (true) {
                    $p->status_pembayaran === 'lunas' => 'lunas',
                    $p->status_pembayaran === 'ditolak' => 'ditolak',
                    $p->status_pembayaran === 'refund' => 'refund',
                    $p->status_pembayaran === 'menunggu_verifikasi' => 'menunggu_validasi',
                    default => 'menunggu_pembayaran',
                },
                'status_pesanan_raw' => $p->status_pesanan,
                'status_pembayaran' => $p->status_pembayaran,
                'kode_tiket' => $p->kode_tiket,
                'jenis_paket' => $p->pesananGuide ? 'Guide + Wisata' : 'Wisata Mandiri',
                'items_count' => $p->items->count(),
            ];
        });

        // Jika DB kosong (misal belum ada pesanan baru), tampilkan data lama dari JsonStore.
        if ($pesanan->isEmpty() && $user) {
            $allPesanan = JsonStore::read('pesanan.json');
            $pesanan = collect($allPesanan)->where('email', $user->email)->values();
        }

        return view('pesanan.index', compact('pesanan'));
    }

    /**
     * Ekstrak daftar tanggal unik dari jadwal itinerary.
     *
     * @return array<int, string>
     */
    protected function extractDatesFromItinerary(array $itinerary): array
    {
        $dates = [];

        if (! empty($itinerary['jadwal']) && is_array($itinerary['jadwal'])) {
            foreach ($itinerary['jadwal'] as $day) {
                if (empty($day['tanggal'])) {
                    continue;
                }

                try {
                    $dates[] = Carbon::parse($day['tanggal'])->toDateString();
                } catch (\Exception) {
                    // Abaikan tanggal yang tidak valid.
                }
            }
        }

        if (empty($dates)) {
            $start = Carbon::today();
            $durasi = (int) ($itinerary['durasi'] ?? 1);

            for ($i = 0; $i < $durasi; $i++) {
                $dates[] = $start->copy()->addDays($i)->toDateString();
            }
        }

        return array_values(array_unique($dates));
    }
}
