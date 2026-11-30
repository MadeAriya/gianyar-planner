@extends('layouts.app')
@section('title', 'Koleksi Itinerary — GianyarPlanner')

@section('content')
<div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-8">
    <div>
        <p class="font-inter font-semibold text-terracotta text-xs tracking-[2.20px] uppercase mb-2">KOLEKSI PRIBADI</p>
        <h1 class="font-playfair text-4xl text-text tracking-tight mb-2">Itinerary Tersimpan</h1>
        <p class="text-muted text-[15px]">Semua rencana perjalanan yang Anda simpan dari halaman itinerary.</p>
    </div>
    <a href="{{ route('preferensi.create') }}"
       class="inline-flex items-center justify-center h-11 px-5 bg-forest hover:bg-forest-dark text-white rounded text-sm font-inter font-medium transition-colors whitespace-nowrap">
        + Buat Itinerary Baru
    </a>
</div>

@if($itineraries->isEmpty())
    <x-card class="p-10 text-center">
        <div class="text-4xl mb-3">📚</div>
        <h2 class="font-playfair text-xl text-text mb-2">Belum ada itinerary tersimpan</h2>
        <p class="text-muted text-sm mb-5">Susun rencana perjalanan lalu tekan tombol <strong class="text-text">Simpan Itinerary</strong> untuk menambahkannya ke koleksi.</p>
        <a href="{{ route('preferensi.create') }}" class="inline-block text-forest font-medium text-sm hover:underline">Mulai susun itinerary →</a>
    </x-card>
@else
    <div class="flex flex-col gap-4">
        @foreach($itineraries as $item)
            @php
                $isLocked = $item->isLocked();
                $statusLabel = $isLocked ? 'Terkunci Pesanan Aktif' : 'Tersimpan';
                $statusClass = $isLocked ? 'bg-amber-100 text-amber-800' : 'bg-green-100 text-green-800';
                $kategoriLabels = collect($item->kategori ?? [])
                    ->map(fn ($key) => \App\Support\DummyData::kategoriLabel($key))
                    ->filter()
                    ->values();
                $destinasiNames = $item->items
                    ->pluck('destinasi.nama')
                    ->filter()
                    ->values();
            @endphp

            <x-card class="p-6">
                <div class="flex flex-col lg:flex-row items-start justify-between gap-5">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2 mb-2">
                            <span class="inline-block px-3 py-1 rounded-full text-xs font-medium {{ $statusClass }}">{{ $statusLabel }}</span>
                            <span class="text-xs text-muted">Diperbarui {{ $item->updated_at?->diffForHumans() ?? '—' }}</span>
                        </div>

                        <h2 class="font-playfair text-xl text-text">
                            {{ $item->lokasi_awal_nama ?: 'Itinerary Gianyar' }}
                        </h2>
                        <p class="text-muted text-sm mt-1">
                            {{ $item->tgl_berangkat?->format('d M Y') ?? '—' }} – {{ $item->tgl_pulang?->format('d M Y') ?? '—' }}
                            · {{ $item->durasi }} Hari {{ max(0, $item->durasi - 1) }} Malam
                            · {{ $item->jumlah_orang }} Orang
                        </p>

                        @if($kategoriLabels->isNotEmpty())
                            <div class="flex flex-wrap gap-2 mt-3">
                                @foreach($kategoriLabels as $label)
                                    <span class="px-2 py-0.5 rounded-full bg-sand text-muted text-xs border border-line">{{ $label }}</span>
                                @endforeach
                            </div>
                        @endif

                        @if($destinasiNames->isNotEmpty())
                            <p class="text-xs text-muted mt-3 leading-relaxed">
                                <span class="font-semibold text-text">Destinasi:</span>
                                {{ $destinasiNames->take(4)->implode(', ') }}{{ $destinasiNames->count() > 4 ? ', +'.($destinasiNames->count() - 4).' lainnya' : '' }}
                            </p>
                        @endif
                    </div>

                    <div class="flex flex-col sm:flex-row items-start sm:items-center gap-2 shrink-0">
                        <a href="{{ route('itinerary.open', $item) }}"
                           class="inline-flex items-center justify-center h-11 px-5 bg-forest hover:bg-forest-dark text-white rounded text-xs font-inter font-semibold transition-colors whitespace-nowrap">
                            Buka Itinerary →
                        </a>
                        @if($isLocked)
                            <a href="{{ route('pesanan.index') }}"
                               class="inline-flex items-center justify-center h-11 px-5 border border-line text-text hover:border-forest rounded text-xs font-inter font-semibold transition-colors whitespace-nowrap">
                                Lihat Pesanan
                            </a>
                        @endif
                    </div>
                </div>
            </x-card>
        @endforeach
    </div>
@endif
@endsection
