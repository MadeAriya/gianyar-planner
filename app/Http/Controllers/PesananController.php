<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Destinasi;
use App\Models\GearReservation;
use App\Models\GuideAvailability;
use App\Models\Itinerary;
use App\Models\ItineraryItem;
use App\Models\MidtransOrder;
use App\Models\Notification;
use App\Models\Pesanan;
use App\Models\PesananGuide;
use App\Models\PesananItem;
use App\Models\TourGuide;
use App\Models\TravelGear;
use App\Services\Payment\MidtransService;
use App\Services\Payment\MidtransStatusSynchronizer;
use App\Services\Payment\PesananPricingService;
use App\Services\TicketingService;
use App\Support\JsonStore;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PesananController extends Controller
{
    public function __construct(
        private readonly PesananPricingService $pricing,
        private readonly MidtransService $midtrans,
        private readonly TicketingService $ticketing,
        private readonly MidtransStatusSynchronizer $midtransStatusSync,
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
            'tiketDetails' => $pricing['tiket_details'],
            'totalTiket' => $pricing['tiket_cost'],
            'totalBayar' => $pricing['total'],
            'discount' => $pricing['discount'],
            'isBundle' => $isBundle,
            'bundleDiscount' => (float) config('gianyar.bundle_discount', 0.10),
            'canJemputHotel' => ($itinerary['lokasi_awal_zona'] ?? null) === 'dalam_gianyar',
            'lokasiAwalNama' => $itinerary['lokasi_awal_nama'] ?? ($preferensi['lokasi_awal_nama'] ?? null),
            'lokasiAwalZona' => $itinerary['lokasi_awal_zona'] ?? ($preferensi['lokasi_awal_zona'] ?? null),
            'hasGear' => count($pricing['gear_details']) > 0,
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

        $validated = $request->validate([
            'metode_pertemuan' => 'nullable|in:titik_kumpul,jemput_hotel',
            'lokasi_penjemputan' => 'nullable|string|max:500',
        ]);

        $metodePertemuan = $validated['metode_pertemuan'] ?? 'titik_kumpul';
        $lokasiPenjemputan = trim((string) ($validated['lokasi_penjemputan'] ?? ''));

        if ($lokasiPenjemputan === '') {
            $lokasiPenjemputan = (string) ($itinerary['lokasi_awal_nama'] ?? $preferensi['lokasi_awal_nama'] ?? '');
        }

        $zonaLokasi = $itinerary['lokasi_awal_zona'] ?? ($preferensi['lokasi_awal_zona'] ?? null);

        if ($metodePertemuan === 'jemput_hotel') {
            if ($zonaLokasi !== 'dalam_gianyar') {
                throw ValidationException::withMessages([
                    'metode_pertemuan' => 'Penjemputan di hotel hanya tersedia untuk penginapan di area Gianyar. Pilih titik kumpul jika menginap di luar Gianyar.',
                ]);
            }

            if ($lokasiPenjemputan === '') {
                throw ValidationException::withMessages([
                    'lokasi_penjemputan' => 'Lokasi penjemputan wajib diisi jika memilih jemput hotel.',
                ]);
            }
        }

        // Harga selalu dihitung ulang dari database, bukan dari input client.
        $pricing = $this->pricing->calculate($itinerary, $selectedGuideId, $selectedGears, $isBundle);
        $totalBayar = $pricing['total'];

        $dates = $this->extractDatesFromItinerary($itinerary);
        $startDate = $dates[0] ?? Carbon::today()->toDateString();
        $endDate = end($dates) ?: $startDate;
        $durasi = max(1, count($dates));
        $expiryHours = (int) config('midtrans.expiry_hours', 24);

        $sessionItineraryId = session('itinerary_id');

        try {
            $pesanan = DB::transaction(function () use (
                $user, $itinerary, $sessionItineraryId, $selectedGuideId, $selectedGears, $pricing,
                $dates, $startDate, $endDate, $durasi, $totalBayar, $expiryHours,
                $metodePertemuan, $lokasiPenjemputan
            ) {
                // 1. Gunakan ulang itinerary draft milik user jika tersedia di sesi
                // agar riwayat edit, exclusions, dan durasi override tetap terjaga.
                $itineraryModel = null;
                if ($sessionItineraryId) {
                    $candidate = Itinerary::where('user_id', $user->id)
                        ->lockForUpdate()
                        ->find($sessionItineraryId);

                    if ($candidate && ! $candidate->isLocked()) {
                        $candidate->update(['status' => 'terkunci']);
                        $itineraryModel = $candidate;
                    }
                }

                if (! $itineraryModel) {
                    $itineraryModel = Itinerary::create([
                        'user_id' => $user->id,
                        'tgl_berangkat' => $startDate,
                        'tgl_pulang' => $endDate,
                        'durasi' => $durasi,
                        'jumlah_orang' => (int) ($itinerary['jumlah_orang'] ?? 2),
                        'kategori' => $itinerary['kategori'] ?? ['alam'],
                        'tipe_traveler' => $itinerary['tipe_traveler'] ?? 'couple',
                        'tingkat_fisik' => $itinerary['tingkat_fisik'] ?? 'sedang',
                        'lokasi_awal_nama' => $itinerary['lokasi_awal_nama'] ?? null,
                        'lokasi_awal_zona' => $itinerary['lokasi_awal_zona'] ?? null,
                        'lokasi_awal_lat' => $itinerary['lokasi_awal_lat'] ?? null,
                        'lokasi_awal_lng' => $itinerary['lokasi_awal_lng'] ?? null,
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
                                $destinasiId = $item['destinasi_id'] ?? $item['destinasi']['id'] ?? $item['id'] ?? null;
                                if (! Destinasi::where('id', $destinasiId)->exists()) {
                                    $destinasi = Destinasi::where('slug', $item['slug'] ?? $item['destinasi']['slug'] ?? '')->first();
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
                                    'jarak_dari_sebelumnya_km' => $item['jarak_dari_sebelumnya_km'] ?? null,
                                    'jarak_dari_titik_awal_km' => $item['jarak_dari_titik_awal_km'] ?? null,
                                    'waktu_tempuh_menit' => $item['waktu_tempuh_menit'] ?? null,
                                    'alasan' => $item['alasan'] ?? null,
                                    'is_locked' => false,
                                    'sumber' => 'generator',
                                ]);
                            }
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
                    'metode_pertemuan' => $metodePertemuan,
                    'lokasi_penjemputan' => $lokasiPenjemputan !== '' ? $lokasiPenjemputan : null,
                    'total_tiket' => $pricing['tiket_cost'],
                    'expires_at' => Carbon::now()->addHours($expiryHours),
                ]);

                if (! empty($pricing['tiket_details'])) {
                    $pesanan->update([
                        'rincian_tiket' => $this->ticketing->withReferences($pesanan->id, $pricing['tiket_details']),
                    ]);
                }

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
                            'metode_serah' => 'ambil_di_tempat',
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
                    'total_tiket' => $pricing['tiket_cost'],
                    'metode_pertemuan' => $metodePertemuan,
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

        session()->forget(['itinerary', 'itinerary_id', 'preferensi', 'selected_guide', 'selected_gears', 'is_bundle']);

        return redirect()
            ->route('pesanan.bayar', $pesanan)
            ->with('success', 'Pesanan #'.$pesanan->id.' berhasil dibuat. Silakan selesaikan pembayaran.');
    }

    public function show(Pesanan $pesanan): View
    {
        abort_unless((int) $pesanan->user_id === (int) Auth::id(), 403);

        // Fallback ketika webhook Midtrans tidak sampai ke server lokal:
        // cek status langsung saat detail pesanan dibuka.
        $this->syncPesananPayment($pesanan);

        $pesanan->load([
            'user',
            'itinerary.items.destinasi',
            'pesananGuide.guide.user',
            'items.gear',
            'items.mitra',
        ]);

        return view('pesanan.show', compact('pesanan'));
    }

    /**
     * Cek ulang status pembayaran Midtrans secara manual dari detail pesanan.
     */
    public function syncPayment(Pesanan $pesanan): RedirectResponse
    {
        abort_unless((int) $pesanan->user_id === (int) Auth::id(), 403);

        $settled = $this->syncPesananPayment($pesanan, force: true);

        $redirectUrl = $settled
            ? route('pesanan.show', $pesanan).'#e-tiket'
            : route('pesanan.show', $pesanan);

        return redirect($redirectUrl)->with(
            $settled ? 'success' : 'info',
            $settled
                ? 'Pembayaran berhasil. E-tiket Anda sudah aktif.'
                : 'Status pembayaran belum berubah. Jika baru saja membayar, tunggu beberapa saat lalu coba lagi.'
        );
    }

    public function bayar(Pesanan $pesanan): View|RedirectResponse
    {
        abort_unless((int) $pesanan->user_id === (int) Auth::id(), 403);

        if ($pesanan->status_pembayaran === 'lunas') {
            return redirect()->route('pesanan.show', $pesanan)->with('info', 'Pesanan ini sudah lunas.');
        }

        abort_unless($pesanan->status_pembayaran === 'belum_bayar', 404);

        $pesanan->loadMissing(['itinerary', 'pesananGuide.guide.user', 'items.gear']);

        $midtransReady = $this->midtrans->isConfigured();

        return view('pesanan.bayar', compact('pesanan', 'midtransReady'));
    }

    public function index(Request $request): View
    {
        $user = Auth::user();

        if ($user) {
            if ($request->filled('order_id')) {
                $this->syncOrderById((string) $request->query('order_id'), (int) $user->id, force: true);
            } else {
                $this->syncLatestPendingOrder((int) $user->id);
            }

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
                'total_tiket' => $p->total_tiket,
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
     * Sinkronkan status pembayaran pesanan dengan Midtrans jika masih pending.
     */
    private function syncPesananPayment(Pesanan $pesanan, bool $force = false): bool
    {
        if ($pesanan->status_pembayaran !== 'belum_bayar') {
            return $pesanan->isLunas();
        }

        $order = MidtransOrder::where('pesanan_id', $pesanan->id)->latest('id')->first();

        if (! $order) {
            return false;
        }

        $settled = $this->syncMidtransOrder($order, $force);
        $pesanan->refresh();

        return $settled;
    }

    /**
     * Cek status order pending terbaru milik user saat halaman daftar pesanan dibuka.
     */
    private function syncLatestPendingOrder(int $userId): void
    {
        $order = MidtransOrder::with('pesanan')
            ->where('status', 'pending')
            ->whereHas('pesanan', function ($query) use ($userId): void {
                $query->where('user_id', $userId)
                    ->where('status_pembayaran', 'belum_bayar');
            })
            ->latest('id')
            ->first();

        if ($order) {
            $this->syncMidtransOrder($order);
        }
    }

    /**
     * Cek status order tertentu (mis. dari query ?order_id= pada finish redirect).
     */
    private function syncOrderById(string $orderId, int $userId, bool $force = false): void
    {
        $order = MidtransOrder::with('pesanan')->where('order_id', $orderId)->first();

        if (! $order || ! $order->pesanan || (int) $order->pesanan->user_id !== $userId) {
            return;
        }

        $this->syncMidtransOrder($order, $force);
    }

    /**
     * Jalankan sinkronisasi dengan throttle singkat agar tidak memanggil API berulang.
     */
    private function syncMidtransOrder(MidtransOrder $order, bool $force = false): bool
    {
        $cacheKey = 'midtrans:sync:'.$order->order_id;

        if (! $force && Cache::has($cacheKey)) {
            return false;
        }

        Cache::put($cacheKey, true, now()->addSeconds(15));

        try {
            return $this->midtransStatusSync->sync($order);
        } catch (\Throwable $e) {
            Log::warning('midtrans.status_sync.failed', [
                'order_id' => $order->order_id,
                'message' => $e->getMessage(),
            ]);

            return false;
        }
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
