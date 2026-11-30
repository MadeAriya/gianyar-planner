@extends('layouts.app')
@section('title', 'Ringkasan Pesanan — GianyarPlanner')

@section('content')
@php
    $firstItem = $itinerary['jadwal'][0]['items'][0] ?? null;
    $firstDestinasi = $firstItem['destinasi']['nama'] ?? $firstItem['nama'] ?? 'destinasi pertama';
    $gearPickupPoints = collect($gearDetails)
        ->filter(fn ($g) => !empty($g['mitra_alamat']))
        ->unique('mitra_nama')
        ->values();
@endphp

<div class="max-w-3xl mx-auto">
    <h1 class="font-playfair text-4xl text-text tracking-tight mb-2">Ringkasan Pesanan</h1>
    <p class="text-muted text-[15px] mb-8">Periksa detail pesanan dan atur titik pertemuan sebelum melakukan pembayaran.</p>

    @if($errors->any())
        <x-alert type="error" class="mb-6">
            <ul class="list-disc list-inside">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </x-alert>
    @endif

    {{-- Itinerary summary --}}
    <x-card class="p-6 mb-6">
        <h2 class="font-inter font-semibold text-text text-sm uppercase tracking-wider mb-4">Detail Itinerary</h2>
        <div class="grid grid-cols-2 gap-4 text-sm">
            <div>
                <span class="text-muted">Tanggal Berangkat</span>
                <p class="font-medium text-text">{{ $preferensi['tgl_berangkat'] }}</p>
            </div>
            <div>
                <span class="text-muted">Durasi</span>
                <p class="font-medium text-text">{{ $itinerary['durasi'] }} Hari {{ $itinerary['durasi'] - 1 }} Malam</p>
            </div>
            <div>
                <span class="text-muted">Jumlah Orang</span>
                <p class="font-medium text-text">{{ $itinerary['jumlah_orang'] }} Orang</p>
            </div>
            <div>
                <span class="text-muted">Kategori</span>
                <p class="font-medium text-text">{{ implode(', ', array_map(fn($k) => \App\Support\DummyData::kategoriLabel($k), $itinerary['kategori'])) }}</p>
            </div>
            <div class="col-span-2">
                <span class="text-muted">Titik Awal Perjalanan</span>
                <p class="font-medium text-text">
                    {{ $lokasiAwalNama ?: 'Belum diatur' }}
                    @if($lokasiAwalZona)
                        <span class="ml-2 text-[11px] px-2 py-0.5 rounded-full bg-sand text-muted font-inter">
                            {{ $lokasiAwalZona === 'dalam_gianyar' ? 'Dalam Gianyar' : 'Luar Gianyar' }}
                        </span>
                    @endif
                </p>
            </div>
        </div>
    </x-card>

    {{-- Guide --}}
    @if($guide)
        <x-card class="p-6 mb-6">
            <h2 class="font-inter font-semibold text-text text-sm uppercase tracking-wider mb-4">Tour Guide</h2>
            <div class="flex items-center gap-4">
                <img src="{{ $guide['foto'] }}" alt="{{ $guide['nama'] }}" class="w-12 h-12 rounded-full object-cover" />
                <div class="flex-1">
                    <p class="font-semibold text-text text-sm">{{ $guide['nama'] }}</p>
                    <p class="text-muted text-xs">★ {{ $guide['rating'] }} · {{ $guide['bahasa'] }}</p>
                </div>
                <div class="text-right">
                    <p class="text-muted text-xs">{{ $itinerary['durasi'] }} hari × Rp {{ number_format($guide['tarif'], 0, ',', '.') }}</p>
                    <p class="font-semibold text-text text-sm">Rp {{ number_format($guideCost, 0, ',', '.') }}</p>
                </div>
            </div>
        </x-card>
    @endif

    {{-- Gear --}}
    @if(count($gearDetails) > 0)
        <x-card class="p-6 mb-6">
            <h2 class="font-inter font-semibold text-text text-sm uppercase tracking-wider mb-4">Perlengkapan</h2>
            <div class="flex flex-col gap-3">
                @foreach($gearDetails as $g)
                    <div class="flex items-center justify-between text-sm pb-2 border-b border-line/40 last:border-0 last:pb-0">
                        <div>
                            <span class="text-text font-medium">{{ $g['nama_barang'] }} × {{ $g['jumlah'] }}</span>
                            <span class="text-xs text-muted block">{{ $g['mitra_nama'] ?? 'Mitra Gianyar' }} · {{ ucfirst($g['tipe'] ?? 'Sewa') }}</span>
                        </div>
                        <div class="text-right">
                            <span class="font-semibold text-text">Rp {{ number_format($g['subtotal'], 0, ',', '.') }}</span>
                            @if(!empty($g['deposit_total']) && $g['deposit_total'] > 0)
                                <span class="text-[10px] text-muted block">+ Deposit: Rp {{ number_format($g['deposit_total'], 0, ',', '.') }}</span>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            @if($gearPickupPoints->isNotEmpty())
                <div class="mt-5 pt-4 border-t border-line">
                    <p class="font-inter font-semibold text-text text-xs uppercase tracking-wider mb-2">Titik Ambil Perlengkapan</p>
                    <ul class="flex flex-col gap-2 text-xs text-muted">
                        @foreach($gearPickupPoints as $point)
                            <li class="p-2.5 rounded bg-sand/40 border border-line/60">
                                <span class="font-semibold text-text">{{ $point['mitra_nama'] }}</span>
                                <span class="block mt-0.5">{{ $point['mitra_alamat'] }}@if(!empty($point['mitra_kecamatan'])) · {{ $point['mitra_kecamatan'] }}@endif</span>
                            </li>
                        @endforeach
                    </ul>
                    <p class="text-[11px] text-muted mt-2">Perlengkapan selalu diambil di gerai mitra. Tidak ada pengantaran gear ke hotel.</p>
                </div>
            @endif
        </x-card>
    @endif

    {{-- Tiket Masuk Destinasi --}}
    @if(count($tiketDetails) > 0)
        <x-card class="p-6 mb-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="font-inter font-semibold text-text text-sm uppercase tracking-wider">Tiket Masuk Destinasi</h2>
                <span class="text-[11px] text-muted">{{ count($tiketDetails) }} destinasi</span>
            </div>
            <div class="flex flex-col gap-3">
                @foreach($tiketDetails as $tiket)
                    <div class="flex items-center justify-between text-sm pb-2 border-b border-line/40 last:border-0 last:pb-0">
                        <div>
                            <span class="text-text font-medium">{{ $tiket['nama_destinasi'] }}</span>
                            <span class="text-xs text-muted block">
                                Hari ke-{{ $tiket['hari_ke'] }} · {{ $tiket['jumlah_orang'] }} orang
                                @if(!empty($tiket['jam_mulai'])) · {{ $tiket['jam_mulai'] }}@endif
                            </span>
                        </div>
                        <div class="text-right">
                            @if(!empty($tiket['gratis']))
                                <span class="text-[11px] whitespace-nowrap px-2 py-0.5 rounded-full bg-forest/10 text-forest font-semibold">Gratis / Tanpa Tiket</span>
                            @else
                                <span class="font-semibold text-text">Rp {{ number_format($tiket['subtotal'], 0, ',', '.') }}</span>
                                <span class="text-[10px] text-muted block">Rp {{ number_format($tiket['harga_satuan'], 0, ',', '.') }} × {{ $tiket['jumlah_orang'] }}</span>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="flex items-center justify-between mt-4 pt-3 border-t border-line text-sm">
                <span class="text-muted">Total Tiket</span>
                <span class="font-semibold text-text">Rp {{ number_format($totalTiket, 0, ',', '.') }}</span>
            </div>
            <p class="text-[11px] text-muted mt-2">E-tiket per destinasi akan diterbitkan otomatis setelah pembayaran lunas.</p>
        </x-card>
    @endif

    <form method="POST" action="{{ route('pesanan.store') }}" id="form-pesanan">
        @csrf

        {{-- Rencana Pertemuan --}}
        <x-card class="p-6 mb-6">
            <div class="flex items-start justify-between gap-3 mb-4">
                <div>
                    <h2 class="font-inter font-semibold text-text text-sm uppercase tracking-wider">Rencana Pertemuan</h2>
                    <p class="text-muted text-xs mt-1">Pilih bagaimana Anda dan guide akan bertemu.</p>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <label class="cursor-pointer rounded-lg border border-line p-4 hover:border-forest transition-colors has-[:checked]:border-forest has-[:checked]:bg-forest/5">
                    <input type="radio" name="metode_pertemuan" value="titik_kumpul" class="sr-only"
                        {{ old('metode_pertemuan', 'titik_kumpul') === 'titik_kumpul' ? 'checked' : '' }}>
                    <span class="block font-semibold text-text text-sm">Titik Kumpul</span>
                    <span class="block text-muted text-xs mt-1">
                        @if($hasGear)
                            Bertemu di gerai penyedia perlengkapan, lalu berangkat bersama.
                        @else
                            Bertemu langsung di destinasi pertama ({{ $firstDestinasi }}).
                        @endif
                    </span>
                </label>

                <label class="rounded-lg border border-line p-4 transition-colors {{ $canJemputHotel ? 'cursor-pointer hover:border-forest has-[:checked]:border-forest has-[:checked]:bg-forest/5' : 'opacity-60 cursor-not-allowed' }}">
                    <input type="radio" name="metode_pertemuan" value="jemput_hotel" class="sr-only"
                        {{ old('metode_pertemuan') === 'jemput_hotel' ? 'checked' : '' }}
                        {{ $canJemputHotel ? '' : 'disabled' }}>
                    <span class="block font-semibold text-text text-sm">Jemput di Hotel</span>
                    <span class="block text-muted text-xs mt-1">
                        @if($canJemputHotel)
                            Guide menjemput Anda di penginapan area Gianyar.
                        @else
                            Hanya tersedia untuk penginapan di dalam area Gianyar.
                        @endif
                    </span>
                </label>
            </div>

            <div id="pickup-wrapper" class="mt-4 {{ old('metode_pertemuan', 'titik_kumpul') === 'jemput_hotel' ? '' : 'hidden' }}">
                <label for="lokasi_penjemputan" class="text-xs font-inter font-semibold uppercase tracking-wider text-muted">Alamat Penjemputan</label>
                <input type="text" name="lokasi_penjemputan" id="lokasi_penjemputan"
                    value="{{ old('lokasi_penjemputan', $lokasiAwalNama) }}"
                    maxlength="500" placeholder="Nama dan alamat penginapan"
                    class="mt-2 w-full h-12 px-4 border border-line rounded bg-white font-inter text-[15px] text-text focus:border-forest focus:ring-1 focus:ring-forest outline-none" />
                @error('lokasi_penjemputan')
                    <p class="text-red-600 text-xs mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div class="mt-5 p-4 rounded-lg bg-sand/50 border border-line">
                <p class="font-inter font-semibold text-text text-xs uppercase tracking-wider mb-1">Rencana Perjalanan</p>
                <p id="meeting-plan-text" class="text-sm text-muted leading-relaxed">
                    @if($hasGear)
                        Anda dan guide bertemu di gerai penyedia perlengkapan, mengambil gear, lalu menuju {{ $firstDestinasi }}.
                    @else
                        Anda dan guide bertemu langsung di {{ $firstDestinasi }}.
                    @endif
                </p>
            </div>
        </x-card>

        {{-- Total --}}
        <x-card class="p-6 mb-8">
            @if($isBundle && $discount > 0)
                <div class="flex items-center justify-between text-sm mb-2">
                    <span class="text-muted">Subtotal</span>
                    <span class="text-text">Rp {{ number_format(($guideCost + $gearCost), 0, ',', '.') }}</span>
                </div>
                <div class="flex items-center justify-between text-sm mb-2">
                    <span class="text-terracotta">Diskon Bundle ({{ $bundleDiscount * 100 }}%)</span>
                    <span class="text-terracotta">- Rp {{ number_format($discount, 0, ',', '.') }}</span>
                </div>
            @endif
            @if($totalTiket > 0)
                <div class="flex items-center justify-between text-sm mb-2">
                    <span class="text-muted">Tiket Masuk Destinasi</span>
                    <span class="text-text">Rp {{ number_format($totalTiket, 0, ',', '.') }}</span>
                </div>
            @endif
            @if($depositCost > 0)
                <div class="flex items-center justify-between text-sm mb-2">
                    <span class="text-muted">Deposit (dikembalikan setelah gear kembali)</span>
                    <span class="text-text">Rp {{ number_format($depositCost, 0, ',', '.') }}</span>
                </div>
            @endif
            <div class="flex items-center justify-between border-t border-line pt-3">
                <span class="font-inter font-bold text-text text-lg">Total Bayar</span>
                <span class="font-inter font-bold text-text text-lg">Rp {{ number_format($totalBayar, 0, ',', '.') }}</span>
            </div>
        </x-card>

        {{-- Lanjut ke pembayaran Midtrans --}}
        <x-card class="p-6 mb-8">
            <h2 class="font-inter font-semibold text-text text-sm uppercase tracking-wider mb-2">Pembayaran Aman via Midtrans</h2>
            <p class="text-muted text-sm mb-4">
                Satu transaksi untuk guide, perlengkapan, dan seluruh tiket destinasi. Pesanan dikonfirmasi otomatis setelah pembayaran berhasil.
            </p>

            <x-button type="submit" class="w-full">Lanjut ke Pembayaran</x-button>
        </x-card>
    </form>

    <a href="{{ route('itinerary.show') }}" class="inline-flex items-center gap-2 text-muted text-sm hover:text-text">
        ← Kembali ke Itinerary
    </a>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const radios = document.querySelectorAll('input[name="metode_pertemuan"]');
    const pickupWrapper = document.getElementById('pickup-wrapper');
    const pickupInput = document.getElementById('lokasi_penjemputan');
    const planText = document.getElementById('meeting-plan-text');

    const hasGear = @json($hasGear);
    const firstDestination = @json($firstDestinasi);
    const pickupName = @json($lokasiAwalNama ?: 'penginapan Anda');
    const gearStops = @json($gearPickupPoints->pluck('mitra_nama')->all());

    function render() {
        const selected = document.querySelector('input[name="metode_pertemuan"]:checked');
        const mode = selected ? selected.value : 'titik_kumpul';

        if (pickupWrapper) {
            pickupWrapper.classList.toggle('hidden', mode !== 'jemput_hotel');
        }

        if (pickupInput) {
            pickupInput.disabled = mode !== 'jemput_hotel';
        }

        if (!planText) {
            return;
        }

        const stopLabel = gearStops.length > 0 ? gearStops.join(', ') : 'gerai penyedia perlengkapan';

        if (mode === 'jemput_hotel') {
            planText.textContent = hasGear
                ? `Guide menjemput Anda di ${pickupName}, lalu singgah ke ${stopLabel} untuk mengambil perlengkapan sebelum menuju ${firstDestination}.`
                : `Guide menjemput Anda di ${pickupName}, lalu langsung menuju ${firstDestination}.`;
        } else {
            planText.textContent = hasGear
                ? `Anda dan guide bertemu di ${stopLabel}, mengambil perlengkapan, lalu berangkat bersama menuju ${firstDestination}.`
                : `Anda dan guide bertemu langsung di ${firstDestination}.`;
        }
    }

    radios.forEach(function (radio) {
        radio.addEventListener('change', render);
    });

    render();
});
</script>
@endpush
