@extends('layouts.app')
@section('title', 'Profil Saya — GianyarPlanner')

@section('content')
@php
    $roleLabel = [
        'user' => 'Wisatawan',
        'tour_guide' => 'Tour Guide',
        'mitra' => 'Penyedia Travel Gear',
        'super_admin' => 'Super Admin',
        'admin' => 'Admin',
    ][$user->role] ?? ucfirst(str_replace('_', ' ', (string) $user->role));

    $statusLabel = [
        'active' => 'Aktif',
        'pending' => 'Menunggu Verifikasi',
        'rejected' => 'Ditolak',
        'suspended' => 'Ditangguhkan',
    ][$user->status] ?? ucfirst((string) $user->status);

    $waUrl = $user->whatsappUrl();
@endphp

<div class="max-w-3xl mx-auto">
    <div class="mb-8">
        <h1 class="font-playfair text-4xl text-text tracking-tight">Profil Saya</h1>
        <p class="text-muted text-[15px] mt-2">
            Kelola data diri dan nomor kontak. Guide dan mitra hanya dapat melihat nomor Anda setelah pesanan diproses sesuai aturan privasi.
        </p>
    </div>

    @if(session('success'))
        <x-alert type="success" class="mb-6">{{ session('success') }}</x-alert>
    @endif
    @if(session('error'))
        <x-alert type="error" class="mb-6">{{ session('error') }}</x-alert>
    @endif
    @if($errors->any())
        <x-alert type="error" class="mb-6">
            <ul class="list-disc list-inside">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </x-alert>
    @endif

    <x-card class="p-6 mb-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-center gap-4">
                <span class="w-14 h-14 rounded-full bg-forest text-white flex items-center justify-center font-inter font-semibold text-lg">
                    {{ strtoupper(substr((string) $user->nama, 0, 2)) }}
                </span>
                <div>
                    <p class="font-playfair text-xl font-bold text-text">{{ $user->nama }}</p>
                    <p class="text-muted text-xs mt-0.5">{{ $user->email }}</p>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <span class="px-3 py-1 rounded-full text-[11px] font-semibold bg-sand text-text">{{ $roleLabel }}</span>
                <span class="px-3 py-1 rounded-full text-[11px] font-semibold {{ $user->isActive() ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800' }}">
                    {{ $statusLabel }}
                </span>
            </div>
        </div>
    </x-card>

    <x-card class="p-6 mb-6">
        <h2 class="font-inter font-semibold text-text text-sm uppercase tracking-wider mb-1">Data Diri & Kontak</h2>
        <p class="text-muted text-xs mb-5">Nomor WhatsApp dipakai untuk koordinasi penjemputan dan pengambilan perlengkapan.</p>

        <form method="POST" action="{{ route('profile.update') }}" class="flex flex-col gap-5">
            @csrf
            @method('PUT')

            <x-input label="Nama Lengkap" name="nama" :value="$user->nama" :required="true" />

            <div class="flex flex-col gap-2">
                <label for="email" class="text-xs font-inter font-semibold uppercase tracking-wider text-muted">Email</label>
                <input type="email" id="email" value="{{ $user->email }}" disabled
                    class="w-full h-12 px-4 border border-line rounded bg-sand/50 font-inter text-[15px] text-muted cursor-not-allowed" />
                <p class="text-[11px] text-muted">Email tidak dapat diubah dari halaman ini.</p>
            </div>

            <x-input label="Nomor WhatsApp / HP" name="no_hp" placeholder="081234567890" :value="$user->no_hp" :required="true" />

            @if($waUrl)
                <p class="text-[12px] text-muted">
                    Pratinjau tautan WhatsApp:
                    <a href="{{ $waUrl }}" target="_blank" rel="noopener" class="text-forest font-medium hover:underline">{{ $waUrl }}</a>
                </p>
            @endif

            <div class="pt-2">
                <x-button type="submit">Simpan Profil</x-button>
            </div>
        </form>
    </x-card>

    <x-card class="p-6">
        <h2 class="font-inter font-semibold text-text text-sm uppercase tracking-wider mb-1">Keamanan Akun</h2>
        <p class="text-muted text-xs mb-5">Ganti kata sandi secara berkala untuk menjaga keamanan akun.</p>

        <form method="POST" action="{{ route('profile.password') }}" class="flex flex-col gap-5">
            @csrf
            @method('PUT')

            <x-input label="Kata Sandi Saat Ini" name="current_password" type="password" :required="true" />
            <x-input label="Kata Sandi Baru" name="password" type="password" :required="true" />
            <x-input label="Konfirmasi Kata Sandi Baru" name="password_confirmation" type="password" :required="true" />

            <div class="pt-2">
                <x-button type="submit">Perbarui Kata Sandi</x-button>
            </div>
        </form>
    </x-card>

    <p class="text-[11px] text-muted mt-6">
        Privasi: nomor WhatsApp Anda hanya dibuka kepada guide setelah guide menerima pesanan, dan kepada mitra gear setelah pembayaran lunas.
    </p>
</div>
@endsection
