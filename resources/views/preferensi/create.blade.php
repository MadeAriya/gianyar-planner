@extends('layouts.app')
@section('title', 'Atur Preferensi Perjalanan — GianyarPlanner')

@section('content')
<x-stepper :current="1" :total="2" next_label="itinerary-mu" />

{{-- Header --}}
<div class="mb-10">
    <p class="font-inter font-semibold text-terracotta text-xs tracking-[2.20px] uppercase mb-4">LANGKAH 1 DARI 2 · ATUR PREFERENSI</p>
    <h1 class="font-playfair text-4xl sm:text-5xl text-text tracking-tight leading-tight">Beritahu Kami Liburan Impianmu.</h1>
    <p class="text-muted text-[17px] mt-3">Tentukan waktu, gaya perjalanan, dan minat wisatamu. Sistem pintar kami akan menyusun itinerary yang variatif dan rute yang efisien.</p>
</div>

@if($errors->any())
    <x-alert type="error" class="mb-6">
        <ul class="list-disc list-inside">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </x-alert>
@endif

<form method="POST" action="{{ route('preferensi.store') }}" class="flex flex-col gap-10" id="preferensi-form">
    @csrf

    {{-- Tanggal, Durasi & Profil Perjalanan --}}
    <div class="grid grid-cols-1 lg:grid-cols-[1fr_320px] gap-6">
        {{-- Tanggal & Jumlah Orang Card --}}
        <x-card class="p-8">
            <h2 class="font-playfair text-xl text-text mb-6">Waktu & Jumlah Wisatawan</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                <div class="flex flex-col gap-2">
                    <label for="tgl_berangkat" class="text-xs font-inter font-semibold uppercase tracking-wider text-muted">Tanggal Check-in (Mulai)</label>
                    <input type="date" name="tgl_berangkat" id="tgl_berangkat"
                        value="{{ old('tgl_berangkat', $preferensi['tgl_berangkat'] ?? date('Y-m-d')) }}"
                        min="{{ date('Y-m-d') }}" required
                        class="w-full h-12 px-4 border border-line rounded bg-white font-inter text-[15px] text-text focus:border-forest focus:ring-1 focus:ring-forest outline-none" />
                    @error('tgl_berangkat')
                        <p class="text-red-600 text-xs">{{ $message }}</p>
                    @enderror
                </div>
                <div class="flex flex-col gap-2">
                    <label for="tgl_pulang" class="text-xs font-inter font-semibold uppercase tracking-wider text-muted">Tanggal Check-out (Selesai)</label>
                    <input type="date" name="tgl_pulang" id="tgl_pulang"
                        value="{{ old('tgl_pulang', $preferensi['tgl_pulang'] ?? date('Y-m-d', strtotime('+2 days'))) }}"
                        min="{{ date('Y-m-d', strtotime('+1 day')) }}" required
                        class="w-full h-12 px-4 border border-line rounded bg-white font-inter text-[15px] text-text focus:border-forest focus:ring-1 focus:ring-forest outline-none" />
                    @error('tgl_pulang')
                        <p class="text-red-600 text-xs">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            {{-- Profil Tambahan: Tipe Traveler & Tingkat Fisik --}}
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-6 mt-6 pt-6 border-t border-line/70">
                <div class="flex flex-col gap-2">
                    <label for="jumlah_orang" class="text-xs font-inter font-semibold uppercase tracking-wider text-muted">Jumlah Orang</label>
                    <input type="number" name="jumlah_orang" id="jumlah_orang" min="1" max="50"
                        value="{{ old('jumlah_orang', $preferensi['jumlah_orang'] ?? 2) }}" required
                        class="w-full h-12 px-4 border border-line rounded bg-white font-inter text-[15px] text-text focus:border-forest focus:ring-1 focus:ring-forest outline-none" />
                </div>

                <div class="flex flex-col gap-2">
                    <label for="tipe_traveler" class="text-xs font-inter font-semibold uppercase tracking-wider text-muted">Tipe Traveler</label>
                    <select name="tipe_traveler" id="tipe_traveler"
                        class="w-full h-12 px-4 border border-line rounded bg-white font-inter text-[15px] text-text focus:border-forest focus:ring-1 focus:ring-forest outline-none">
                        @php
                            $currentTipe = old('tipe_traveler', $preferensi['tipe_traveler'] ?? 'couple');
                        @endphp
                        <option value="couple" {{ $currentTipe === 'couple' ? 'selected' : '' }}>Pasangan (Couple)</option>
                        <option value="solo" {{ $currentTipe === 'solo' ? 'selected' : '' }}>Solo Traveler</option>
                        <option value="family" {{ $currentTipe === 'family' ? 'selected' : '' }}>Keluarga (Family)</option>
                        <option value="group" {{ $currentTipe === 'group' ? 'selected' : '' }}>Rombongan (Group)</option>
                    </select>
                </div>

                <div class="flex flex-col gap-2">
                    <label for="tingkat_fisik" class="text-xs font-inter font-semibold uppercase tracking-wider text-muted">Intensitas Fisik</label>
                    <select name="tingkat_fisik" id="tingkat_fisik"
                        class="w-full h-12 px-4 border border-line rounded bg-white font-inter text-[15px] text-text focus:border-forest focus:ring-1 focus:ring-forest outline-none">
                        @php
                            $currentFisik = old('tingkat_fisik', $preferensi['tingkat_fisik'] ?? 'sedang');
                        @endphp
                        <option value="santai" {{ $currentFisik === 'santai' ? 'selected' : '' }}>Santai (Jalur Ringan)</option>
                        <option value="sedang" {{ $currentFisik === 'sedang' ? 'selected' : '' }}>Sedang (Jalan Santai & Tangga)</option>
                        <option value="aktif" {{ $currentFisik === 'aktif' ? 'selected' : '' }}>Aktif / Petualang (Trekking / Rafting)</option>
                    </select>
                </div>
            </div>
        </x-card>

        {{-- Durasi Liburan Card --}}
        <x-card class="p-8 flex flex-col items-center justify-center text-center">
            <h2 class="font-playfair text-xl text-text mb-6">Durasi Liburan</h2>
            <div class="flex items-center gap-6">
                <button type="button" id="durasi-minus"
                    class="w-10 h-10 rounded-full border border-line flex items-center justify-center text-text text-xl hover:border-forest cursor-pointer select-none">−</button>
                <div>
                    <p id="durasi-value" class="font-inter font-bold text-2xl text-text">{{ old('durasi', $preferensi['durasi'] ?? 2) }} Hari</p>
                    <p id="malam-label" class="text-muted text-sm mt-1">{{ max(0, (old('durasi', $preferensi['durasi'] ?? 2)) - 1) }} Malam</p>
                </div>
                <button type="button" id="durasi-plus"
                    class="w-10 h-10 rounded-full bg-forest text-white flex items-center justify-center text-xl cursor-pointer hover:bg-forest-dark select-none">+</button>
            </div>
            <p class="text-xs text-muted mt-5">Sistem membagi 3 slot kunjungan optimal per hari</p>
            <input type="hidden" name="durasi" id="durasi-input" value="{{ old('durasi', $preferensi['durasi'] ?? 2) }}">
        </x-card>
    </div>

    {{-- Lokasi Menginap / Titik Awal --}}
    <x-card class="p-8">
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3 mb-6">
            <div>
                <p class="font-inter font-semibold text-terracotta text-xs tracking-[2.20px] uppercase mb-2">TITIK AWAL PERJALANAN</p>
                <h2 class="font-playfair text-xl text-text">Lokasi Menginap / Titik Kumpul</h2>
                <p class="text-muted text-sm mt-1">Jarak dari lokasi ini dipakai untuk menyusun rute yang efisien, bukan urutan yang selalu sama.</p>
            </div>
            <span class="text-[11px] px-2.5 py-1 rounded-full bg-forest/10 text-forest font-semibold whitespace-nowrap">Wajib diisi</span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
            <div class="flex flex-col gap-2">
                <label for="lokasi_awal_nama" class="text-xs font-inter font-semibold uppercase tracking-wider text-muted">Nama Hotel / Penginapan / Titik Awal</label>
                <input type="text" name="lokasi_awal_nama" id="lokasi_awal_nama"
                    value="{{ old('lokasi_awal_nama', $preferensi['lokasi_awal_nama'] ?? '') }}"
                    placeholder="Contoh: Ubud Aura Retreat, atau Titik Kumpul Pasar Ubud" required maxlength="150"
                    class="w-full h-12 px-4 border border-line rounded bg-white font-inter text-[15px] text-text focus:border-forest focus:ring-1 focus:ring-forest outline-none" />
                @error('lokasi_awal_nama')
                    <p class="text-red-600 text-xs">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex flex-col gap-2">
                <label for="lokasi_awal_zona" class="text-xs font-inter font-semibold uppercase tracking-wider text-muted">Zona Lokasi</label>
                @php
                    $currentZona = old('lokasi_awal_zona', $preferensi['lokasi_awal_zona'] ?? 'dalam_gianyar');
                @endphp
                <select name="lokasi_awal_zona" id="lokasi_awal_zona" required
                    class="w-full h-12 px-4 border border-line rounded bg-white font-inter text-[15px] text-text focus:border-forest focus:ring-1 focus:ring-forest outline-none">
                    <option value="dalam_gianyar" {{ $currentZona === 'dalam_gianyar' ? 'selected' : '' }}>Dalam Area Gianyar</option>
                    <option value="luar_gianyar" {{ $currentZona === 'luar_gianyar' ? 'selected' : '' }}>Luar Area Gianyar</option>
                </select>
                @error('lokasi_awal_zona')
                    <p class="text-red-600 text-xs">{{ $message }}</p>
                @enderror
                <p class="text-[11px] text-muted leading-relaxed">Penjemputan di hotel hanya tersedia untuk penginapan di area Gianyar. Di luar Gianyar, pertemuan dilakukan di titik kumpul.</p>
            </div>
        </div>

        <div class="mt-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-2">
                <label class="text-xs font-inter font-semibold uppercase tracking-wider text-muted">Pilih Titik di Peta</label>
                <button type="button" id="btn-use-my-location"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-inter font-semibold rounded border border-forest text-forest hover:bg-forest hover:text-white transition-colors cursor-pointer">
                    📍 Gunakan Lokasi Saya
                </button>
            </div>
            <div id="lokasi-awal-map" class="w-full rounded border border-line bg-sand/30" style="height: 260px;"></div>
            <p class="text-[11px] text-muted mt-2">Klik peta atau geser pin. Koordinat juga bisa diisi manual di bawah.</p>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 mt-5">
            <div class="flex flex-col gap-2">
                <label for="lokasi_awal_lat" class="text-xs font-inter font-semibold uppercase tracking-wider text-muted">Latitude</label>
                <input type="number" step="0.0000001" min="-90" max="90" name="lokasi_awal_lat" id="lokasi_awal_lat"
                    value="{{ old('lokasi_awal_lat', $preferensi['lokasi_awal_lat'] ?? '-8.5069000') }}" required
                    class="w-full h-12 px-4 border border-line rounded bg-white font-inter text-[15px] text-text focus:border-forest focus:ring-1 focus:ring-forest outline-none" />
                @error('lokasi_awal_lat')
                    <p class="text-red-600 text-xs">{{ $message }}</p>
                @enderror
            </div>
            <div class="flex flex-col gap-2">
                <label for="lokasi_awal_lng" class="text-xs font-inter font-semibold uppercase tracking-wider text-muted">Longitude</label>
                <input type="number" step="0.0000001" min="-180" max="180" name="lokasi_awal_lng" id="lokasi_awal_lng"
                    value="{{ old('lokasi_awal_lng', $preferensi['lokasi_awal_lng'] ?? '115.2625000') }}" required
                    class="w-full h-12 px-4 border border-line rounded bg-white font-inter text-[15px] text-text focus:border-forest focus:ring-1 focus:ring-forest outline-none" />
                @error('lokasi_awal_lng')
                    <p class="text-red-600 text-xs">{{ $message }}</p>
                @enderror
            </div>
        </div>
    </x-card>

    <div>
        <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-2 mb-6">
            <div>
                <p class="font-inter font-semibold text-terracotta text-xs tracking-[2.20px] uppercase mb-2">PILIH MINAT ANDA</p>
                <h2 class="font-playfair text-3xl sm:text-4xl text-text">Kategori Wisata Gianyar</h2>
            </div>
            <p class="text-muted text-sm">Wajib pilih minimal 1 subkategori yang Anda minati</p>
        </div>

        @error('kategori')
            <p class="text-red-600 text-sm mb-4 font-medium">{{ $message }}</p>
        @enderror

        @php
            $oldKategori = old('kategori', $preferensi['kategori'] ?? []);
            $categories = $kategoriList ?? \App\Support\DummyData::kategoriList();
        @endphp

        <div class="flex flex-col gap-10">
            @foreach($categories as $katKey => $utama)
                <div class="border border-line rounded-lg p-6 bg-white" data-category-group="{{ $katKey }}">
                    {{-- Category Header & Select All Button --}}
                    <div class="flex items-center justify-between pb-4 mb-6 border-b border-line">
                        <div class="flex items-center gap-3">
                            <span class="text-2xl">{{ $utama['icon'] }}</span>
                            <div>
                                <h3 class="font-playfair text-xl font-bold text-text">{{ $utama['label'] }}</h3>
                                <p class="text-xs text-muted">{{ count($utama['subkategori']) }} pilihan destinasi</p>
                            </div>
                        </div>
                        <button type="button" data-toggle-group="{{ $katKey }}"
                            class="text-xs font-inter font-semibold px-3 py-1.5 rounded border border-line text-muted hover:text-text hover:border-forest transition-colors cursor-pointer">
                            Pilih Semua
                        </button>
                    </div>

                    {{-- Subcategory Cards Grid --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
                        @foreach($utama['subkategori'] as $subKey => $sub)
                            @php
                                $isSelected = in_array($subKey, $oldKategori) || in_array($katKey, $oldKategori);
                            @endphp
                            <label data-kategori="{{ $subKey }}"
                                class="relative cursor-pointer block rounded-md overflow-hidden h-[200px] border-2 transition-all duration-200 group {{ $isSelected ? 'border-forest ring-1 ring-forest' : 'border-line hover:border-muted' }}">
                                <input type="checkbox" name="kategori[]" value="{{ $subKey }}" class="hidden" {{ $isSelected ? 'checked' : '' }}>
                                <img src="{{ $sub['foto'] }}" alt="{{ $sub['label'] }}" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300" loading="lazy" />
                                <div class="absolute inset-0 bg-gradient-to-t from-black/85 via-black/35 to-transparent"></div>

                                {{-- Check Badge --}}
                                <div class="kategori-check absolute top-3 right-3 w-7 h-7 rounded-full bg-forest text-white flex items-center justify-center {{ $isSelected ? '' : 'hidden' }}">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                    </svg>
                                </div>

                                {{-- Text Info --}}
                                <div class="absolute bottom-0 left-0 right-0 p-4 text-white">
                                    <h4 class="font-playfair text-lg font-semibold leading-snug">{{ $sub['label'] }}</h4>
                                    <p class="text-white/80 text-xs mt-1 leading-relaxed line-clamp-2">{{ $sub['deskripsi'] }}</p>
                                </div>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    {{-- Submit Button --}}
    <div class="pt-4">
        <x-button type="submit" class="w-full rounded-full text-base py-4">
            Generate Itinerary Sekarang
            <svg class="w-5 h-5 ml-2" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3"/>
            </svg>
        </x-button>
    </div>
</form>

<div class="mt-8 pb-12">
    <a href="/" class="inline-flex items-center gap-2 text-muted text-sm hover:text-text">
        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
        </svg>
        Kembali ke Beranda
    </a>
</div>
@endsection

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
@endpush

@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const mapEl = document.getElementById('lokasi-awal-map');
    const latInput = document.getElementById('lokasi_awal_lat');
    const lngInput = document.getElementById('lokasi_awal_lng');
    const locateBtn = document.getElementById('btn-use-my-location');

    if (!mapEl || !latInput || !lngInput || typeof L === 'undefined') {
        return;
    }

    const startLat = parseFloat(latInput.value);
    const startLng = parseFloat(lngInput.value);
    const center = [
        Number.isFinite(startLat) ? startLat : -8.5069,
        Number.isFinite(startLng) ? startLng : 115.2625,
    ];

    const map = L.map(mapEl, { scrollWheelZoom: false }).setView(center, 13);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors',
    }).addTo(map);

    const marker = L.marker(center, { draggable: true }).addTo(map);

    function writeCoordinates(latlng) {
        latInput.value = latlng.lat.toFixed(7);
        lngInput.value = latlng.lng.toFixed(7);
    }

    function readCoordinates() {
        const lat = parseFloat(latInput.value);
        const lng = parseFloat(lngInput.value);
        return Number.isFinite(lat) && Number.isFinite(lng) ? [lat, lng] : null;
    }

    marker.on('dragend', function () {
        writeCoordinates(marker.getLatLng());
    });

    map.on('click', function (event) {
        marker.setLatLng(event.latlng);
        writeCoordinates(event.latlng);
    });

    [latInput, lngInput].forEach(function (input) {
        input.addEventListener('change', function () {
            const coords = readCoordinates();
            if (!coords) return;
            marker.setLatLng(coords);
            map.setView(coords, map.getZoom());
        });
    });

    if (locateBtn) {
        locateBtn.addEventListener('click', function () {
            if (!navigator.geolocation) {
                alert('Browser Anda tidak mendukung geolokasi. Silakan isi koordinat manual atau klik peta.');
                return;
            }

            locateBtn.disabled = true;
            locateBtn.textContent = 'Mencari lokasi...';

            navigator.geolocation.getCurrentPosition(function (position) {
                const latlng = [position.coords.latitude, position.coords.longitude];
                marker.setLatLng(latlng);
                map.setView(latlng, 16);
                writeCoordinates({ lat: latlng[0], lng: latlng[1] });
                locateBtn.disabled = false;
                locateBtn.textContent = '📍 Gunakan Lokasi Saya';
            }, function () {
                alert('Gagal mengambil lokasi. Izinkan akses lokasi di browser atau isi koordinat manual.');
                locateBtn.disabled = false;
                locateBtn.textContent = '📍 Gunakan Lokasi Saya';
            }, { enableHighAccuracy: true, timeout: 10000 });
        });
    }

    setTimeout(function () { map.invalidateSize(); }, 200);
});
</script>
@endpush
