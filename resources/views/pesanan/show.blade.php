@extends('layouts.app')
@section('title', 'Detail Pesanan #' . $pesanan->id . ' — GianyarPlanner')

@section('content')
@php
    $plan = $pesanan->meetingPlan();
    $tiket = $pesanan->rincianTiket();
    $lunas = $pesanan->isLunas();

    $statusColors = [
        'belum_bayar' => 'bg-yellow-100 text-yellow-800',
        'menunggu_pembayaran' => 'bg-yellow-100 text-yellow-800',
        'menunggu_verifikasi' => 'bg-blue-100 text-blue-800',
        'lunas' => 'bg-green-100 text-green-800',
        'ditolak' => 'bg-red-100 text-red-800',
        'refund' => 'bg-purple-100 text-purple-800',
    ];
    $statusLabel = [
        'belum_bayar' => 'Menunggu Pembayaran',
        'menunggu_pembayaran' => 'Menunggu Pembayaran',
        'menunggu_verifikasi' => 'Menunggu Verifikasi',
        'lunas' => 'Lunas',
        'ditolak' => 'Ditolak',
        'refund' => 'Dikembalikan',
    ];
    $badge = $statusColors[$pesanan->status_pembayaran] ?? 'bg-gray-100 text-gray-800';
    $label = $statusLabel[$pesanan->status_pembayaran] ?? ucfirst(str_replace('_', ' ', (string) $pesanan->status_pembayaran));
@endphp

<div class="max-w-3xl mx-auto">
    <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4 mb-8">
        <div>
            <a href="{{ route('pesanan.index') }}" class="text-xs text-muted hover:text-text mb-2 inline-block">← Kembali ke Pesanan Saya</a>
            <h1 class="font-playfair text-4xl text-text tracking-tight">Pesanan #{{ $pesanan->id }}</h1>
            <p class="text-muted text-[15px] mt-1">
                Dibuat {{ $pesanan->tgl_pesan?->format('d M Y') ?? '-' }}
                @if($pesanan->itinerary)
                    · {{ $pesanan->itinerary->durasi }} hari · {{ $pesanan->itinerary->jumlah_orang }} orang
                @endif
            </p>
        </div>
        <span class="inline-block px-3 py-1 rounded-full text-xs font-semibold {{ $badge }}">{{ $label }}</span>
    </div>

    @if(session('success'))
        <x-alert type="success" class="mb-6">{{ session('success') }}</x-alert>
    @endif
    @if(session('info'))
        <x-alert type="info" class="mb-6">{{ session('info') }}</x-alert>
    @endif

    {{-- Pembayaran --}}
    <x-card class="p-6 mb-6">
        <div class="flex items-center justify-between gap-4">
            <div>
                <p class="text-muted text-xs uppercase tracking-wider font-inter font-semibold">Total Bayar</p>
                <p class="font-playfair font-bold text-2xl text-text mt-1">
                    Rp {{ number_format($pesanan->total_bayar, 0, ',', '.') }}
                </p>
                @if($pesanan->total_tiket > 0)
                    <p class="text-xs text-muted mt-1">Termasuk tiket destinasi Rp {{ number_format($pesanan->total_tiket, 0, ',', '.') }}</p>
                @endif
            </div>

            @if($pesanan->status_pembayaran === 'belum_bayar')
                <div class="flex flex-col sm:flex-row items-start sm:items-center gap-2">
                    <a href="{{ route('pesanan.bayar', $pesanan) }}"
                       class="inline-block px-5 py-2.5 bg-forest text-white rounded text-sm font-semibold hover:bg-forest-dark">
                        Bayar Sekarang →
                    </a>
                    <form method="POST" action="{{ route('pesanan.sync', $pesanan) }}">
                        @csrf
                        <button type="submit"
                            class="inline-block px-5 py-2.5 border border-line text-text rounded text-sm font-semibold hover:border-forest">
                            Cek Status Pembayaran
                        </button>
                    </form>
                </div>
            @elseif($lunas)
                <span class="text-2xl" title="Lunas">✓</span>
            @endif
        </div>

        @if($pesanan->status_pembayaran === 'belum_bayar' && $pesanan->expires_at)
            <p class="text-xs text-muted mt-3">Batas waktu pembayaran: {{ $pesanan->expires_at->format('d M Y H:i') }}</p>
        @endif
        @if($pesanan->paid_at)
            <p class="text-xs text-muted mt-3">Dibayar pada {{ $pesanan->paid_at->format('d M Y H:i') }}</p>
        @endif
    </x-card>

    {{-- Rencana Pertemuan --}}
    <x-card class="p-6 mb-6">
        <h2 class="font-inter font-semibold text-text text-sm uppercase tracking-wider mb-3">Rencana Pertemuan</h2>

        <div class="flex items-center gap-2 mb-3">
            <span class="text-[11px] px-2.5 py-1 rounded-full bg-forest/10 text-forest font-semibold">
                {{ $plan['mode'] === 'jemput_hotel' ? 'Jemput di Hotel' : 'Titik Kumpul' }}
            </span>
            @if($plan['has_gear'])
                <span class="text-[11px] px-2.5 py-1 rounded-full bg-terracotta/10 text-terracotta font-semibold">Dengan Perlengkapan</span>
            @endif
        </div>

        <p class="text-sm text-text leading-relaxed">{{ $plan['headline'] }}</p>

        @if($plan['pickup'] || $plan['meeting_point'])
            <div class="mt-4 text-sm">
                <span class="text-muted text-xs uppercase tracking-wider font-inter font-semibold">
                    {{ $plan['pickup'] ? 'Lokasi Penjemputan' : 'Titik Kumpul' }}
                </span>
                <p class="font-medium text-text mt-0.5">{{ $plan['pickup'] ?: $plan['meeting_point'] }}</p>
            </div>
        @endif

        @if($plan['first_destination'])
            <div class="mt-3 text-sm">
                <span class="text-muted text-xs uppercase tracking-wider font-inter font-semibold">Destinasi Pertama</span>
                <p class="font-medium text-text mt-0.5">{{ $plan['first_destination'] }}</p>
            </div>
        @endif

        {{-- Alamat penyedia gear hanya dibuka setelah pembayaran lunas. --}}
        @if($lunas && !empty($plan['stops']))
            <div class="mt-4 pt-4 border-t border-line">
                <span class="text-muted text-xs uppercase tracking-wider font-inter font-semibold">Titik Ambil Perlengkapan</span>
                <ul class="flex flex-col gap-2 mt-2">
                    @foreach($plan['stops'] as $stop)
                        <li class="p-3 rounded-lg bg-sand/40 border border-line/60 text-sm">
                            <span class="font-semibold text-text">{{ $stop['nama_usaha'] }}</span>
                            <span class="block text-xs text-muted mt-0.5">
                                {{ $stop['alamat'] }}@if(!empty($stop['kecamatan'])) · {{ $stop['kecamatan'] }}@endif
                            </span>
                        </li>
                    @endforeach
                </ul>
                <p class="text-[11px] text-muted mt-2">
                    Guide akan mendampingi Anda mengambil perlengkapan di gerai mitra sebelum menuju destinasi pertama.
                </p>
            </div>
        @endif
    </x-card>

    {{-- Guide --}}
    @if($pesanan->pesananGuide?->guide)
        @php
            $guide = $pesanan->pesananGuide->guide;
            $guideUser = $guide->user;
            $guideContactUnlocked = $pesanan->pesananGuide->contactUnlocked();
        @endphp
        <x-card class="p-6 mb-6">
            <h2 class="font-inter font-semibold text-text text-sm uppercase tracking-wider mb-4">Tour Guide</h2>
            <div class="flex items-center gap-4">
                <img src="{{ $guide->foto }}" alt="{{ $guideUser->nama ?? 'Guide' }}" class="w-12 h-12 rounded-full object-cover" />
                <div class="flex-1">
                    <p class="font-semibold text-text text-sm">{{ $guideUser->nama ?? 'Pemandu Wisata' }}</p>
                    <p class="text-muted text-xs">★ {{ $guide->rating_avg }} · {{ implode(', ', (array) $guide->bahasa) }}</p>
                    <p class="text-muted text-xs mt-0.5">
                        {{ $pesanan->pesananGuide->tanggal_mulai?->format('d M') }} –
                        {{ $pesanan->pesananGuide->tanggal_selesai?->format('d M Y') }}
                    </p>
                    @if($guideContactUnlocked && $guideUser)
                        <p class="text-xs mt-1.5 flex flex-wrap items-center gap-2">
                            <span class="text-muted">Kontak:</span>
                            @if($guideUser->no_hp)
                                <span class="font-medium text-text">{{ $guideUser->no_hp }}</span>
                            @endif
                            @if($guideUser->whatsappUrl())
                                <a href="{{ $guideUser->whatsappUrl() }}" target="_blank" rel="noopener"
                                   class="text-forest font-semibold hover:underline">Chat WhatsApp →</a>
                            @endif
                        </p>
                    @else
                        <p class="text-[11px] text-muted mt-1.5">
                            @if(in_array($pesanan->pesananGuide->status, ['ditolak', 'dibatalkan_guide', 'dibatalkan_user', 'kedaluwarsa'], true))
                                Kontak guide tidak tersedia untuk pesanan ini.
                            @else
                                Kontak guide dibuka setelah guide menerima pesanan Anda.
                            @endif
                        </p>
                    @endif
                </div>
                <div class="text-right">
                    <p class="font-semibold text-text text-sm">Rp {{ number_format($pesanan->pesananGuide->tarif_snapshot, 0, ',', '.') }}</p>
                    <p class="text-[10px] text-muted">per hari</p>
                </div>
            </div>
        </x-card>
    @endif

    {{-- Perlengkapan (detail hanya setelah lunas) --}}
    @if($pesanan->items->isNotEmpty())
        <x-card class="p-6 mb-6">
            <h2 class="font-inter font-semibold text-text text-sm uppercase tracking-wider mb-4">Perlengkapan</h2>

            @if($lunas)
                <div class="flex flex-col gap-3">
                    @foreach($pesanan->items as $item)
                        <div class="flex items-start justify-between gap-3 text-sm pb-3 border-b border-line/40 last:border-0 last:pb-0">
                            <div>
                                <span class="text-text font-medium">{{ $item->gear->nama_barang ?? 'Perlengkapan' }} × {{ $item->qty }}</span>
                                <span class="text-xs text-muted block">
                                    {{ $item->mitra->nama_usaha ?? 'Mitra Gianyar' }} · {{ $item->jumlah_hari }} hari
                                </span>
                                @if($item->mitra)
                                    <span class="text-[11px] text-muted block mt-1">
                                        Ambil di: {{ $item->mitra->alamat }}@if($item->mitra->kecamatan) · {{ $item->mitra->kecamatan }}@endif
                                    </span>
                                @endif
                                @if($item->contactUnlocked() && $item->mitra?->user)
                                    @php $mitraUser = $item->mitra->user; @endphp
                                    <span class="text-[11px] text-muted block mt-1">
                                        Kontak mitra:
                                        @if($mitraUser->no_hp){{ $mitraUser->no_hp }}@endif
                                        @if($mitraUser->whatsappUrl())
                                            · <a href="{{ $mitraUser->whatsappUrl() }}" target="_blank" rel="noopener"
                                                 class="text-forest font-semibold hover:underline">WhatsApp</a>
                                        @endif
                                    </span>
                                @endif
                            </div>
                            <div class="text-right shrink-0">
                                <span class="font-semibold text-text">Rp {{ number_format($item->subtotal, 0, ',', '.') }}</span>
                                @if($item->deposit_total > 0)
                                    <span class="text-[10px] text-muted block">+ Deposit: Rp {{ number_format($item->deposit_total, 0, ',', '.') }}</span>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
                <p class="text-[11px] text-muted mt-3">
                    Tunjukkan halaman ini saat mengambil perlengkapan. Deposit dikembalikan setelah gear dikembalikan lengkap.
                </p>
            @else
                <x-alert type="info">
                    Rincian dan alamat pengambilan perlengkapan akan muncul setelah pembayaran lunas.
                </x-alert>
            @endif
        </x-card>
    @endif

    {{-- E-Tiket Destinasi (hanya setelah lunas) --}}
    @if(!empty($tiket))
        <div class="mb-6" id="e-tiket">
            <div class="flex items-center justify-between mb-3">
                <h2 class="font-inter font-semibold text-text text-sm uppercase tracking-wider">E-Tiket Destinasi</h2>
                <span class="text-[11px] text-muted">{{ count($tiket) }} tiket</span>
            </div>

            @if($lunas)
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    @foreach($tiket as $t)
                        @php $gratis = (int) ($t['harga_satuan'] ?? 0) === 0; @endphp
                        <div class="relative rounded-xl border-2 border-dashed {{ $gratis ? 'border-forest/40 bg-forest/5' : 'border-terracotta/40 bg-sand/40' }} p-4">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <p class="font-playfair font-bold text-text text-lg leading-tight">{{ $t['nama_destinasi'] ?? 'Destinasi' }}</p>
                                    <p class="text-[11px] text-muted mt-1">
                                        Hari ke-{{ $t['hari_ke'] ?? 1 }}
                                        @if(!empty($t['tanggal'])) · {{ $t['tanggal'] }}@endif
                                        @if(!empty($t['jam_mulai'])) · {{ $t['jam_mulai'] }}@endif
                                    </p>
                                </div>
                                <span class="text-[10px] whitespace-nowrap px-2 py-0.5 rounded-full font-semibold {{ $gratis ? 'bg-forest text-white' : 'bg-terracotta text-white' }}">
                                    {{ $t['label'] ?? ($gratis ? 'Gratis / Tanpa Tiket' : 'E-TIKET') }}
                                </span>
                            </div>

                            <div class="mt-3 pt-3 border-t border-dashed {{ $gratis ? 'border-forest/30' : 'border-terracotta/30' }} grid grid-cols-2 gap-2 text-xs">
                                <div>
                                    <p class="text-muted">Jumlah Orang</p>
                                    <p class="font-semibold text-text">{{ $t['jumlah_orang'] ?? 0 }} orang</p>
                                </div>
                                <div class="text-right">
                                    <p class="text-muted">Harga</p>
                                    <p class="font-semibold text-text">
                                        {{ $gratis ? 'Gratis' : 'Rp ' . number_format((int) ($t['subtotal'] ?? 0), 0, ',', '.') }}
                                    </p>
                                </div>
                            </div>

                            <div class="mt-3 pt-3 border-t border-dashed {{ $gratis ? 'border-forest/30' : 'border-terracotta/30' }}">
                                <p class="text-[10px] text-muted uppercase tracking-wider">Kode Referensi</p>
                                <p class="font-mono font-bold text-text text-sm mt-0.5">{{ $t['kode_referensi'] ?? '-' }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
                <p class="text-[11px] text-muted mt-3">
                    Tunjukkan e-tiket ini di pintu masuk destinasi. Setiap tiket berlaku untuk jumlah orang yang tertera.
                </p>
            @else
                <x-card class="p-5">
                    <x-alert type="info" class="mb-0">
                        E-tiket destinasi akan diterbitkan otomatis setelah pembayaran lunas.
                    </x-alert>
                </x-card>
            @endif
        </div>
    @endif

    {{-- Itinerary --}}
    @if($pesanan->itinerary)
        <x-card class="p-6 mb-8">
            <h2 class="font-inter font-semibold text-text text-sm uppercase tracking-wider mb-4">Rencana Perjalanan</h2>
            <div class="flex flex-col gap-4">
                @foreach($pesanan->itinerary->items->groupBy('hari_ke') as $hariKe => $items)
                    <div>
                        <p class="font-inter font-semibold text-text text-xs uppercase tracking-wider mb-2">Hari ke-{{ $hariKe }}</p>
                        <div class="flex flex-col gap-2">
                            @foreach($items as $item)
                                <div class="flex items-center justify-between gap-3 text-sm p-2.5 rounded bg-sand/30 border border-line/50">
                                    <div>
                                        <span class="font-medium text-text">{{ $item->destinasi->nama ?? 'Destinasi' }}</span>
                                        <span class="text-xs text-muted block">{{ $item->jam_mulai }} – {{ $item->jam_selesai }} · {{ $item->slot_label }}</span>
                                    </div>
                                    @if(($item->destinasi->harga_tiket ?? 0) > 0)
                                        <span class="text-[11px] text-muted shrink-0">Rp {{ number_format($item->destinasi->harga_tiket, 0, ',', '.') }}</span>
                                    @else
                                        <span class="text-[11px] px-2 py-0.5 rounded-full bg-forest/10 text-forest font-semibold shrink-0">Gratis</span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </x-card>
    @endif

    <a href="{{ route('pesanan.index') }}" class="inline-flex items-center gap-2 text-muted text-sm hover:text-text">
        ← Kembali ke Pesanan Saya
    </a>
</div>
@endsection
