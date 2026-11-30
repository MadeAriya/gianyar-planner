@extends('layouts.app')
@section('title', 'Pembayaran — GianyarPlanner')

@section('content')
<div class="max-w-2xl mx-auto">
    <h1 class="font-playfair text-4xl text-text tracking-tight mb-2">Selesaikan Pembayaran</h1>
    <p class="text-muted text-[15px] mb-8">Pesanan #{{ $pesanan->id }}</p>

    @if(session('success'))
        <x-alert type="success" class="mb-6">{{ session('success') }}</x-alert>
    @endif

    @if(session('info'))
        <x-alert type="info" class="mb-6">{{ session('info') }}</x-alert>
    @endif

    <x-card class="p-6 mb-6">
        <div class="flex items-center justify-between">
            <span class="text-muted text-sm">Total Bayar</span>
            <span class="font-playfair font-bold text-2xl text-text">
                Rp {{ number_format($pesanan->total_bayar, 0, ',', '.') }}
            </span>
        </div>

        @if($pesanan->expires_at)
            <p class="text-xs text-muted mt-3">
                Batas waktu pembayaran: {{ $pesanan->expires_at->format('d M Y H:i') }}
            </p>
        @endif
    </x-card>

    @if($midtransReady)
        <x-button type="button" id="pay-button" class="w-full">
            Bayar Sekarang
        </x-button>
    @else
        <x-alert type="error">
            Pembayaran Midtrans belum dikonfigurasi. Silakan hubungi admin.
            @if(app()->environment('local'))
                <span class="block mt-2 text-xs">
                    Lokal: isi <code>MIDTRANS_CLIENT_KEY</code> dan <code>MIDTRANS_SERVER_KEY</code>
                    (mode Sandbox, berprefix <code>SB-Mid-</code>) di <code>.env</code>,
                    lalu jalankan <code>php artisan config:clear</code>.
                </span>
            @endif
        </x-alert>
    @endif

    <a href="{{ route('pesanan.index') }}" class="inline-flex items-center gap-2 text-muted text-sm hover:text-text mt-6">
        ← Kembali ke Pesanan Saya
    </a>
</div>

@if($midtransReady)
    <script src="{{ config('midtrans.snap_js_url') }}"
            data-client-key="{{ config('midtrans.client_key') }}"></script>
    <script>
        document.getElementById('pay-button').addEventListener('click', async function () {
            const button = this;
            button.disabled = true;
            button.textContent = 'Menyiapkan pembayaran...';

            try {
                const response = await fetch(@json(route('pesanan.snap', $pesanan)), {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': @json(csrf_token()),
                        'Accept': 'application/json',
                    },
                });

                if (!response.ok) {
                    const body = await response.json().catch(() => ({}));
                    throw new Error(body.message || 'Gagal membuat transaksi pembayaran.');
                }

                const data = await response.json();

                window.snap.pay(data.token, {
                    onSuccess: () => {
                        const finishUrl = @json(route('pesanan.finish'));
                        const orderId = data.order_id;
                        window.location.href = orderId
                            ? finishUrl + '?order_id=' + encodeURIComponent(orderId)
                            : finishUrl;
                    },
                    onPending: () => window.location.href = @json(route('pesanan.show', $pesanan)),
                    onError: () => {
                        button.disabled = false;
                        button.textContent = 'Bayar Sekarang';
                        alert('Pembayaran gagal. Silakan coba lagi.');
                    },
                    onClose: () => {
                        button.disabled = false;
                        button.textContent = 'Bayar Sekarang';
                    },
                });
            } catch (error) {
                button.disabled = false;
                button.textContent = 'Bayar Sekarang';
                alert(error.message);
            }
        });
    </script>
@endif
@endsection
