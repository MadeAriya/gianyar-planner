@extends('layouts.app')
@section('title', 'Detail Pesanan #' . $pesanan->id . ' — Admin GianyarPlanner')

@section('content')
@php
    $plan = $pesanan->meetingPlan();
    $tiket = $pesanan->rincianTiket();
    $lunas = $pesanan->isLunas();

    $badge = match ($pesanan->status_pembayaran) {
        'lunas' => 'bg-green-100 text-green-800',
        'belum_bayar', 'menunggu_verifikasi' => 'bg-yellow-100 text-yellow-800',
        'refund' => 'bg-purple-100 text-purple-800',
        default => 'bg-red-100 text-red-800',
    };
@endphp

<div class="flex flex-col gap-6">
    <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4 pb-4 border-b border-line">
        <div>
            <a href="{{ route('admin.pembayaran.index') }}" class="text-xs text-muted hover:text-text mb-1 inline-block">← Kembali ke Monitoring Pembayaran</a>
            <h1 class="font-playfair text-3xl text-text">Pesanan #{{ $pesanan->id }}</h1>
            <p class="text-xs text-muted mt-1">
                Dibuat {{ $pesanan->tgl_pesan?->format('d M Y') ?? '-' }}
                @if($pesanan->paid_at) · Dibayar {{ $pesanan->paid_at->format('d M Y H:i') }}@endif
            </p>
        </div>
        <span class="px-3 py-1 rounded-full text-xs font-semibold {{ $badge }}">
            {{ ucfirst(str_replace('_', ' ', (string) $pesanan->status_pembayaran)) }}
        </span>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Wisatawan --}}
        <x-card class="p-6 lg:col-span-1">
            <h2 class="font-inter font-semibold text-text text-xs uppercase tracking-wider mb-3">Wisatawan</h2>
            <p class="font-semibold text-text text-sm">{{ $pesanan->user->nama ?? $pesanan->user->name ?? '-' }}</p>
            <p class="text-xs text-muted mt-1">{{ $pesanan->user->email ?? '-' }}</p>
            <p class="text-xs text-muted mt-0.5">{{ $pesanan->user->no_hp ?? '-' }}</p>

            <div class="mt-4 pt-4 border-t border-line text-xs">
                <div class="flex justify-between gap-3 mb-1.5">
                    <span class="text-muted">Status Pesanan</span>
                    <span class="font-semibold text-text">{{ ucfirst(str_replace('_', ' ', (string) $pesanan->status_pesanan)) }}</span>
                </div>
                <div class="flex justify-between gap-3 mb-1.5">
                    <span class="text-muted">Total Bayar</span>
                    <span class="font-semibold text-text">Rp {{ number_format($pesanan->total_bayar, 0, ',', '.') }}</span>
                </div>
                <div class="flex justify-between gap-3">
                    <span class="text-muted">Total Tiket</span>
                    <span class="font-semibold text-text">Rp {{ number_format($pesanan->total_tiket, 0, ',', '.') }}</span>
                </div>
            </div>
        </x-card>

        {{-- Rencana Pertemuan --}}
        <x-card class="p-6 lg:col-span-2">
            <div class="flex items-center justify-between gap-3 mb-3">
                <h2 class="font-inter font-semibold text-text text-xs uppercase tracking-wider">Rencana Pertemuan</h2>
                <span class="text-[11px] px-2.5 py-1 rounded-full bg-forest/10 text-forest font-semibold">
                    {{ $plan['mode'] === 'jemput_hotel' ? 'Jemput di Hotel' : 'Titik Kumpul' }}
                </span>
            </div>
            <p class="text-sm text-text leading-relaxed">{{ $plan['headline'] }}</p>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-4 text-sm">
                <div>
                    <span class="text-muted text-[11px] uppercase tracking-wider font-inter font-semibold">{{ $plan['pickup'] ? 'Lokasi Penjemputan' : 'Titik Kumpul' }}</span>
                    <p class="font-medium text-text mt-0.5">{{ $plan['pickup'] ?: ($plan['meeting_point'] ?? '-') }}</p>
                </div>
                <div>
                    <span class="text-muted text-[11px] uppercase tracking-wider font-inter font-semibold">Destinasi Pertama</span>
                    <p class="font-medium text-text mt-0.5">{{ $plan['first_destination'] ?: '-' }}</p>
                </div>
            </div>

            @if(!empty($plan['stops']))
                <div class="mt-4 pt-4 border-t border-line">
                    <span class="text-muted text-[11px] uppercase tracking-wider font-inter font-semibold">Titik Ambil Perlengkapan</span>
                    <ul class="flex flex-col gap-2 mt-2">
                        @foreach($plan['stops'] as $stop)
                            <li class="p-2.5 rounded-lg bg-sand/40 border border-line/60 text-xs">
                                <span class="font-semibold text-text">{{ $stop['nama_usaha'] }}</span>
                                <span class="block text-muted mt-0.5">{{ $stop['alamat'] }}@if(!empty($stop['kecamatan'])) · {{ $stop['kecamatan'] }}@endif</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </x-card>
    </div>

    {{-- Guide --}}
    @if($pesanan->pesananGuide?->guide)
        @php $guide = $pesanan->pesananGuide->guide; @endphp
        <x-card class="p-6">
            <h2 class="font-inter font-semibold text-text text-xs uppercase tracking-wider mb-3">Tour Guide</h2>
            <div class="flex items-center justify-between gap-4 text-sm">
                <div>
                    <p class="font-semibold text-text">{{ $guide->user->nama ?? 'Pemandu Wisata' }}</p>
                    <p class="text-xs text-muted">{{ $guide->user->email ?? '-' }} · {{ $guide->user->no_hp ?? '-' }}</p>
                    <p class="text-xs text-muted mt-0.5">
                        {{ $pesanan->pesananGuide->tanggal_mulai?->format('d M Y') }} –
                        {{ $pesanan->pesananGuide->tanggal_selesai?->format('d M Y') }}
                        · Status: {{ ucfirst(str_replace('_', ' ', (string) $pesanan->pesananGuide->status)) }}
                    </p>
                </div>
                <p class="font-semibold text-terracotta">Rp {{ number_format($pesanan->pesananGuide->tarif_snapshot, 0, ',', '.') }}/hari</p>
            </div>
        </x-card>
    @endif

    {{-- Perlengkapan --}}
    @if($pesanan->items->isNotEmpty())
        <x-card class="p-6">
            <h2 class="font-inter font-semibold text-text text-xs uppercase tracking-wider mb-3">Perlengkapan</h2>
            <div class="flex flex-col gap-3">
                @foreach($pesanan->items as $item)
                    <div class="flex items-start justify-between gap-3 text-sm pb-3 border-b border-line/40 last:border-0 last:pb-0">
                        <div>
                            <p class="font-semibold text-text">{{ $item->gear->nama_barang ?? 'Perlengkapan' }} × {{ $item->qty }}</p>
                            <p class="text-xs text-muted">
                                Mitra: {{ $item->mitra->nama_usaha ?? 'Mitra Gianyar' }} · {{ $item->jumlah_hari }} hari
                                · {{ ucfirst(str_replace('_', ' ', (string) $item->status)) }}
                            </p>
                            @if($item->mitra)
                                <p class="text-[11px] text-muted mt-0.5">Ambil di: {{ $item->mitra->alamat }}@if($item->mitra->kecamatan) · {{ $item->mitra->kecamatan }}@endif</p>
                            @endif
                        </div>
                        <div class="text-right shrink-0">
                            <p class="font-semibold text-text">Rp {{ number_format($item->subtotal, 0, ',', '.') }}</p>
                            @if($item->deposit_total > 0)
                                <p class="text-[10px] text-muted">Deposit Rp {{ number_format($item->deposit_total, 0, ',', '.') }}</p>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </x-card>
    @endif

    {{-- E-Tiket --}}
    <x-card class="p-6">
        <div class="flex items-center justify-between mb-3">
            <h2 class="font-inter font-semibold text-text text-xs uppercase tracking-wider">E-Tiket Destinasi</h2>
            <span class="text-[11px] text-muted">{{ count($tiket) }} tiket</span>
        </div>

        @if(empty($tiket))
            <p class="text-sm text-muted italic">Pesanan ini tidak memiliki tiket destinasi berbayar.</p>
        @else
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                @foreach($tiket as $t)
                    @php $gratis = (int) ($t['harga_satuan'] ?? 0) === 0; @endphp
                    <div class="rounded-lg border border-line p-3 text-xs">
                        <div class="flex items-start justify-between gap-2">
                            <p class="font-semibold text-text">{{ $t['nama_destinasi'] ?? 'Destinasi' }}</p>
                            <span class="text-[10px] px-2 py-0.5 rounded-full font-semibold {{ $gratis ? 'bg-forest/10 text-forest' : 'bg-terracotta/10 text-terracotta' }}">
                                {{ $t['label'] ?? ($gratis ? 'Gratis / Tanpa Tiket' : 'Berbayar') }}
                            </span>
                        </div>
                        <p class="text-muted mt-1">
                            Hari ke-{{ $t['hari_ke'] ?? 1 }} · {{ $t['jumlah_orang'] ?? 0 }} orang
                            @if(!empty($t['tanggal'])) · {{ $t['tanggal'] }}@endif
                        </p>
                        <p class="font-mono text-text mt-2">{{ $t['kode_referensi'] ?? '-' }}</p>
                        <p class="text-muted mt-1">
                            {{ $gratis ? 'Gratis' : 'Rp ' . number_format((int) ($t['subtotal'] ?? 0), 0, ',', '.') }}
                        </p>
                    </div>
                @endforeach
            </div>
            @unless($lunas)
                <p class="text-[11px] text-muted mt-3">E-tiket baru berlaku setelah pembayaran lunas.</p>
            @endunless
        @endif
    </x-card>

    {{-- Midtrans --}}
    <x-card class="p-6">
        <h2 class="font-inter font-semibold text-text text-xs uppercase tracking-wider mb-3">Transaksi Midtrans</h2>
        @forelse($pesanan->midtransOrders as $order)
            <div class="p-3 bg-white border border-line rounded text-xs text-muted flex flex-col gap-1 mb-2 last:mb-0">
                <div class="flex justify-between gap-3">
                    <span>Order ID</span>
                    <span class="font-mono text-text">{{ $order->order_id }}</span>
                </div>
                <div class="flex justify-between gap-3">
                    <span>Status</span>
                    <span class="font-semibold text-text">{{ $order->status ?? '-' }}</span>
                </div>
                <div class="flex justify-between gap-3">
                    <span>Dibuat</span>
                    <span class="text-text">{{ $order->created_at?->format('d M Y H:i') ?? '-' }}</span>
                </div>
            </div>
        @empty
            <p class="text-sm text-muted italic">Belum ada transaksi Midtrans.</p>
        @endforelse
    </x-card>

    {{-- Itinerary --}}
    @if($pesanan->itinerary)
        <x-card class="p-6">
            <h2 class="font-inter font-semibold text-text text-xs uppercase tracking-wider mb-3">Rencana Perjalanan</h2>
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
</div>
@endsection
