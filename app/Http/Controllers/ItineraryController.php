<?php

namespace App\Http\Controllers;

use App\Models\Itinerary;
use App\Models\ItineraryItem;
use App\Services\GearRecommendationService;
use App\Services\GuideMatchingService;
use App\Services\ItineraryEditService;
use App\Services\ItineraryGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ItineraryController extends Controller
{
    public function show(
        ItineraryGenerator $generator,
        GuideMatchingService $guideMatcher,
        GearRecommendationService $gearService,
        ItineraryEditService $editService
    ): View|RedirectResponse {
        $preferensi = session('preferensi');
        if (! $preferensi) {
            return redirect()->route('preferensi.create')->with('error', 'Silakan isi preferensi terlebih dahulu.');
        }

        $itineraryId = session('itinerary_id');
        $itineraryModel = null;
        if ($itineraryId) {
            $itineraryModel = Itinerary::with(['items.destinasi', 'exclusions.destinasi'])
                ->where('user_id', Auth::id())
                ->find($itineraryId);
        }

        if (! $itineraryModel) {
            $raw = $generator->generate($preferensi);

            $itineraryModel = Itinerary::create([
                'user_id' => Auth::id(),
                'tgl_berangkat' => $raw['tgl_berangkat'],
                'tgl_pulang' => $raw['tgl_pulang'],
                'durasi' => $raw['durasi'],
                'jumlah_orang' => $raw['jumlah_orang'],
                'kategori' => $raw['kategori'],
                'tipe_traveler' => $raw['tipe_traveler'],
                'tingkat_fisik' => $raw['tingkat_fisik'],
                'lokasi_awal_nama' => $raw['lokasi_awal_nama'] ?? null,
                'lokasi_awal_zona' => $raw['lokasi_awal_zona'] ?? null,
                'lokasi_awal_lat' => $raw['lokasi_awal_lat'] ?? null,
                'lokasi_awal_lng' => $raw['lokasi_awal_lng'] ?? null,
                'status' => 'draft',
                'seed' => $raw['seed'],
                'seed_dasar' => $raw['seed_dasar'] ?? $raw['seed'],
                'versi' => 1,
                'jumlah_edit' => 0,
            ]);

            foreach ($raw['jadwal'] as $day) {
                foreach ($day['items'] as $index => $item) {
                    ItineraryItem::create([
                        'itinerary_id' => $itineraryModel->id,
                        'destinasi_id' => $item['destinasi_id'] ?? $item['id'],
                        'hari_ke' => $day['hari_ke'],
                        'urutan' => $index + 1,
                        'slot' => $item['slot'],
                        'slot_label' => $item['slot_label'],
                        'jam_mulai' => $item['jam_mulai'],
                        'jam_selesai' => $item['jam_selesai'],
                        'durasi_menit' => $item['durasi_menit'],
                        'jarak_dari_sebelumnya_km' => $item['jarak_dari_sebelumnya_km'] ?? null,
                        'jarak_dari_titik_awal_km' => $item['jarak_dari_titik_awal_km'] ?? null,
                        'waktu_tempuh_menit' => $item['waktu_tempuh_menit'] ?? null,
                        'alasan' => $item['alasan'] ?? null,
                        'is_locked' => false,
                        'sumber' => 'generated',
                    ]);
                }
            }

            $editService->recordSnapshot($itineraryModel, 'generate', 'Pembangkitan jadwal otomatis awal');
            session(['itinerary_id' => $itineraryModel->id]);
        }

        // Format data untuk view dan simpan di session
        $itinerary = $editService->formatItineraryForService($itineraryModel);
        $itinerary['id'] = $itineraryModel->id;
        $itinerary['versi'] = $itineraryModel->versi;
        $itinerary['jumlah_edit'] = $itineraryModel->jumlah_edit;
        $itinerary['is_locked'] = $itineraryModel->isLocked();
        $itinerary['status'] = $itineraryModel->status;
        $itinerary['items_raw'] = $itineraryModel->items()->with('destinasi')->get();
        session(['itinerary' => $itinerary]);

        // Rekomendasi Tour Guide dinamis berdasarkan itinerary & ketersediaan tanggal
        $guides = $guideMatcher->getRecommendations($itinerary, $preferensi, 6);

        // Rekomendasi Travel Gear dinamis berdasarkan konteks destinasi
        $gearRecommendations = $gearService->getRecommendations($itinerary, $preferensi);
        $gears = collect($gearRecommendations['all_items'])->pluck('gear')->unique('id')->values();

        $bundleDiscount = config('gianyar.bundle_discount', 0.10);
        $selectedGuide = session('selected_guide');
        $selectedGears = session('selected_gears', []);
        $isBundle = session('is_bundle', false);

        return view('itinerary.show', compact(
            'itinerary',
            'itineraryModel',
            'preferensi',
            'guides',
            'gears',
            'gearRecommendations',
            'bundleDiscount',
            'selectedGuide',
            'selectedGears',
            'isBundle',
        ));
    }

    /**
     * Acak ulang itinerary dengan preferensi yang sama untuk variasi alternatif rute.
     * Daftar exclusions dipertahankan dan seed diperbarui agar hasil tidak baku.
     */
    public function regenerate(ItineraryGenerator $generator, ItineraryEditService $editService): RedirectResponse
    {
        $preferensi = session('preferensi');
        if (! $preferensi) {
            return redirect()->route('preferensi.create')->with('error', 'Silakan isi preferensi terlebih dahulu.');
        }

        $itineraryModel = session('itinerary_id')
            ? Itinerary::with('exclusions')->find(session('itinerary_id'))
            : null;

        if (! $itineraryModel) {
            session()->forget(['itinerary', 'itinerary_id']);

            return redirect()->route('itinerary.show')->with('success', 'Itinerary berhasil diacak ulang dengan alternatif rute baru.');
        }

        if ($itineraryModel->isLocked()) {
            return back()->with('error', 'Itinerary terkunci karena sudah terhubung dengan pesanan aktif dan tidak dapat diacak.');
        }

        $excludeIds = $itineraryModel->exclusions()->pluck('destinasi_id')->all();
        $seedDasar = (int) ($itineraryModel->seed_dasar ?: mt_rand(100000, 999999));
        $newSeed = $seedDasar + (($itineraryModel->versi + 1) * 1000) + random_int(1, 9999);

        $preferensiLengkap = array_merge($preferensi, [
            'tgl_berangkat' => $itineraryModel->tgl_berangkat?->toDateString() ?? ($preferensi['tgl_berangkat'] ?? now()->toDateString()),
            'tgl_pulang' => $itineraryModel->tgl_pulang?->toDateString() ?? ($preferensi['tgl_pulang'] ?? now()->addDay()->toDateString()),
            'durasi' => $itineraryModel->durasi,
            'jumlah_orang' => $itineraryModel->jumlah_orang,
            'kategori' => $itineraryModel->kategori ?? ($preferensi['kategori'] ?? []),
            'tipe_traveler' => $itineraryModel->tipe_traveler,
            'tingkat_fisik' => $itineraryModel->tingkat_fisik,
            'lokasi_awal_nama' => $itineraryModel->lokasi_awal_nama,
            'lokasi_awal_zona' => $itineraryModel->lokasi_awal_zona,
            'lokasi_awal_lat' => $itineraryModel->lokasi_awal_lat,
            'lokasi_awal_lng' => $itineraryModel->lokasi_awal_lng,
            'seed_dasar' => $seedDasar,
        ]);

        $raw = $generator->generate($preferensiLengkap, $newSeed, $excludeIds);

        DB::transaction(function () use ($itineraryModel, $raw, $newSeed, $seedDasar, $editService): void {
            $itineraryModel->items()->delete();

            foreach ($raw['jadwal'] as $day) {
                foreach ($day['items'] as $index => $item) {
                    ItineraryItem::create([
                        'itinerary_id' => $itineraryModel->id,
                        'destinasi_id' => $item['destinasi_id'] ?? $item['id'],
                        'hari_ke' => $day['hari_ke'],
                        'urutan' => $index + 1,
                        'slot' => $item['slot'],
                        'slot_label' => $item['slot_label'],
                        'jam_mulai' => $item['jam_mulai'],
                        'jam_selesai' => $item['jam_selesai'],
                        'durasi_menit' => $item['durasi_menit'],
                        'jarak_dari_sebelumnya_km' => $item['jarak_dari_sebelumnya_km'] ?? null,
                        'jarak_dari_titik_awal_km' => $item['jarak_dari_titik_awal_km'] ?? null,
                        'waktu_tempuh_menit' => $item['waktu_tempuh_menit'] ?? null,
                        'alasan' => $item['alasan'] ?? null,
                        'is_locked' => false,
                        'sumber' => 'generated',
                    ]);
                }
            }

            $itineraryModel->update([
                'seed' => $newSeed,
                'seed_dasar' => $seedDasar,
                'versi' => $itineraryModel->versi + 1,
            ]);

            $editService->recordSnapshot($itineraryModel, 'regenerate', 'Acak total rute dengan mempertahankan daftar destinasi yang disembunyikan.');
        });

        session()->forget('itinerary');

        return redirect()->route('itinerary.show')->with('success', 'Itinerary berhasil diacak ulang dengan alternatif rute baru.');
    }

    /**
     * Tampilkan koleksi itinerary yang telah disimpan wisatawan.
     */
    public function bookmarks(): View
    {
        $itineraries = Itinerary::with('items.destinasi')
            ->where('user_id', Auth::id())
            ->whereIn('status', ['tersimpan', 'terkunci'])
            ->latest('updated_at')
            ->get();

        return view('itinerary.bookmarks', compact('itineraries'));
    }

    /**
     * Buka kembali itinerary dari koleksi dan pulihkan preferensi sesi.
     */
    public function open(Itinerary $itinerary): RedirectResponse
    {
        abort_unless((int) $itinerary->user_id === (int) Auth::id(), 403);

        session([
            'itinerary_id' => $itinerary->id,
            'preferensi' => [
                'tgl_berangkat' => $itinerary->tgl_berangkat?->toDateString(),
                'tgl_pulang' => $itinerary->tgl_pulang?->toDateString(),
                'durasi' => $itinerary->durasi,
                'jumlah_orang' => $itinerary->jumlah_orang,
                'kategori' => $itinerary->kategori ?? [],
                'tipe_traveler' => $itinerary->tipe_traveler,
                'tingkat_fisik' => $itinerary->tingkat_fisik,
                'lokasi_awal_nama' => $itinerary->lokasi_awal_nama,
                'lokasi_awal_zona' => $itinerary->lokasi_awal_zona,
                'lokasi_awal_lat' => $itinerary->lokasi_awal_lat,
                'lokasi_awal_lng' => $itinerary->lokasi_awal_lng,
                'seed_dasar' => $itinerary->seed_dasar,
            ],
        ]);

        session()->forget(['itinerary', 'selected_guide', 'selected_gears', 'is_bundle']);

        return redirect()->route('itinerary.show');
    }

    public function save(): RedirectResponse
    {
        $itineraryModel = session('itinerary_id')
            ? Itinerary::where('user_id', Auth::id())->find(session('itinerary_id'))
            : null;

        if (! $itineraryModel) {
            return redirect()->route('itinerary.show')->with('error', 'Itinerary belum tersedia untuk disimpan.');
        }

        if (! $itineraryModel->isLocked()) {
            $itineraryModel->update(['status' => 'tersimpan']);
        }

        $itinerary = session('itinerary');
        if ($itinerary) {
            $itinerary['status'] = $itineraryModel->status;
            session(['itinerary' => $itinerary]);
        }

        return redirect()->route('itinerary.show')->with('success', 'Itinerary berhasil disimpan ke koleksi Anda.');
    }

    public function saveAddons(
        Request $request,
        GuideMatchingService $guideMatcher,
        GearRecommendationService $gearService
    ): RedirectResponse {
        $itinerary = session('itinerary', []);
        $preferensi = session('preferensi', []);

        if ($request->has('guide_id')) {
            $guideId = $request->input('guide_id');

            // Klik ulang card guide yang sudah terpilih mengirim nilai kosong,
            // artinya user membatalkan pilihan.
            if (is_numeric($guideId)) {
                session(['selected_guide' => (int) $guideId]);
            } else {
                session()->forget('selected_guide');
            }
        }

        $gears = [];
        if ($request->has('gears')) {
            foreach ($request->gears as $gearId => $qty) {
                $qty = (int) $qty;
                if ($qty > 0) {
                    $gears[(int) $gearId] = $qty;
                }
            }
        }
        session(['selected_gears' => $gears]);

        if ($request->has('bundle')) {
            session(['is_bundle' => true]);

            // Pilih guide terbaik jika belum dipilih
            if (! session('selected_guide')) {
                $recommendedGuides = $guideMatcher->getRecommendations($itinerary, $preferensi, 1);
                if ($recommendedGuides->isNotEmpty()) {
                    session(['selected_guide' => $recommendedGuides->first()->id]);
                }
            }

            // Pilih 3 gear rekomendasi utama
            $gearRec = $gearService->getRecommendations($itinerary, $preferensi);
            $bundleGears = [];
            foreach (array_slice($gearRec['all_items'], 0, 3) as $item) {
                $bundleGears[$item['gear']->id] = $item['qty'];
            }
            if (! empty($bundleGears)) {
                session(['selected_gears' => $bundleGears]);
            }
        } else {
            // Jika pengguna mengubah pilihan manual dan tidak lagi memiliki guide + gear,
            // nonaktifkan status bundle agar diskon tidak terbawa keliru.
            $hasGuide = (bool) session('selected_guide');
            $hasGear = ! empty(session('selected_gears', []));
            if (! $hasGuide || ! $hasGear) {
                session(['is_bundle' => false]);
            }
        }

        if ($request->input('redirect_to') === 'ringkasan') {
            return redirect()->route('pesanan.ringkasan');
        }

        return redirect()->route('itinerary.show')->with('success', 'Add-ons diperbarui.');
    }
}
