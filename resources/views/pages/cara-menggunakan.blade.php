@extends('layouts.app')
@section('title', 'Cara Menggunakan Gianyar Planner — Panduan Lengkap')

@section('content')
@php
    $authUser = Auth::user();
    $dashboardUrl = $authUser ? match ($authUser->role) {
        'super_admin', 'admin' => route('admin.dashboard'),
        'tour_guide' => route('guide.dashboard'),
        'mitra', 'penyedia_gear' => route('mitra.dashboard'),
        default => route('preferensi.create'),
    } : route('preferensi.create');
@endphp

<div class="max-w-5xl mx-auto">
    <div class="mb-10">
        <a href="{{ route('home') }}" class="text-xs text-muted hover:text-text inline-block mb-4">&larr; Kembali ke Beranda</a>
        <p class="font-inter font-semibold text-terracotta text-xs tracking-[2.20px] uppercase mb-3">PANDUAN PENGGUNAAN</p>
        <h1 class="font-playfair text-4xl sm:text-5xl text-text tracking-tight leading-tight">Cara Menggunakan Gianyar Planner</h1>
        <p class="text-muted text-[17px] mt-3 max-w-3xl">
            Panduan langkah demi langkah dari membuat akun sampai e-tiket diterbitkan. Pilih peran Anda di bawah:
            wisatawan, tour guide, atau penyedia travel gear.
        </p>
    </div>

    {{-- Pintasan peran --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-10">
        <button type="button" data-guide-jump="wisatawan"
            class="text-left bg-white border border-line rounded-md p-5 hover:border-forest transition-colors cursor-pointer">
            <span class="text-terracotta font-inter font-bold text-lg">01</span>
            <p class="font-playfair text-lg font-bold text-text mt-1">Saya Wisatawan</p>
            <p class="text-muted text-xs mt-1">Rancang itinerary, pilih guide &amp; gear, bayar, lalu terima e-tiket.</p>
        </button>
        <button type="button" data-guide-jump="guide"
            class="text-left bg-white border border-line rounded-md p-5 hover:border-forest transition-colors cursor-pointer">
            <span class="text-terracotta font-inter font-bold text-lg">02</span>
            <p class="font-playfair text-lg font-bold text-text mt-1">Saya Tour Guide</p>
            <p class="text-muted text-xs mt-1">Atur ketersediaan, terima permintaan, dan dampingi wisatawan.</p>
        </button>
        <button type="button" data-guide-jump="mitra"
            class="text-left bg-white border border-line rounded-md p-5 hover:border-forest transition-colors cursor-pointer">
            <span class="text-terracotta font-inter font-bold text-lg">03</span>
            <p class="font-playfair text-lg font-bold text-text mt-1">Saya Penyedia Gear</p>
            <p class="text-muted text-xs mt-1">Kelola katalog, stok, pesanan masuk, dan serah terima perlengkapan.</p>
        </button>
    </div>

    {{-- Tab bar --}}
    <div id="panduan-tabs" class="flex flex-wrap gap-2 border-b border-line mb-8" role="tablist" aria-label="Panduan berdasarkan peran">
        <button type="button" id="tab-wisatawan" role="tab" aria-selected="true" aria-controls="panel-wisatawan" tabindex="0"
            data-guide-tab="wisatawan"
            class="px-4 py-3 -mb-px border-b-2 border-forest text-forest font-semibold text-sm cursor-pointer">
            Wisatawan
        </button>
        <button type="button" id="tab-guide" role="tab" aria-selected="false" aria-controls="panel-guide" tabindex="-1"
            data-guide-tab="guide"
            class="px-4 py-3 -mb-px border-b-2 border-transparent text-muted text-sm cursor-pointer">
            Tour Guide
        </button>
        <button type="button" id="tab-mitra" role="tab" aria-selected="false" aria-controls="panel-mitra" tabindex="-1"
            data-guide-tab="mitra"
            class="px-4 py-3 -mb-px border-b-2 border-transparent text-muted text-sm cursor-pointer">
            Penyedia Gear
        </button>
    </div>

    {{-- ================= WISATAWAN ================= --}}
    <section id="panel-wisatawan" role="tabpanel" aria-labelledby="tab-wisatawan" data-guide-panel="wisatawan" tabindex="0">
        <div class="flex flex-col gap-5">
            <x-card class="p-6">
                <div class="flex items-start gap-4">
                    <span class="w-9 h-9 rounded-full bg-forest text-white flex items-center justify-center font-inter font-semibold text-sm shrink-0">1</span>
                    <div>
                        <h2 class="font-playfair text-xl font-bold text-text">Buat akun dan lengkapi profil</h2>
                        <p class="text-muted text-sm mt-1">Akun wisatawan langsung aktif setelah registrasi, tanpa menunggu verifikasi admin.</p>
                        <ul class="mt-3 flex flex-col gap-1 text-sm text-text list-disc pl-5">
                            <li>Buka <strong>Masuk / Daftar</strong> lalu pilih peran <strong>Wisatawan</strong>.</li>
                            <li>Isi nama, email, nomor WhatsApp/HP, dan kata sandi minimal 8 karakter.</li>
                            <li>Setelah masuk, buka menu avatar &rarr; <strong>Profil Saya</strong> untuk memperbarui nama, nomor WhatsApp, atau kata sandi.</li>
                            <li>Nomor WhatsApp dipakai guide dan mitra untuk koordinasi, tetapi hanya dibuka sesuai aturan privasi.</li>
                        </ul>
                        <x-alert type="info" class="mt-4">
                            Pastikan nomor WhatsApp aktif. Guide melihat kontak Anda setelah menerima pesanan, dan mitra gear melihatnya setelah pembayaran lunas.
                        </x-alert>
                    </div>
                </div>
            </x-card>

            <x-card class="p-6">
                <div class="flex items-start gap-4">
                    <span class="w-9 h-9 rounded-full bg-forest text-white flex items-center justify-center font-inter font-semibold text-sm shrink-0">2</span>
                    <div>
                        <h2 class="font-playfair text-xl font-bold text-text">Isi preferensi perjalanan</h2>
                        <p class="text-muted text-sm mt-1">Semua input ini menjadi dasar mesin itinerary. Halaman ada di menu <strong>Planner</strong>.</p>
                        <div class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
                            <div class="rounded border border-line bg-sand/30 p-3">
                                <p class="font-semibold text-text">Tanggal &amp; durasi</p>
                                <p class="text-muted text-xs mt-1">Tanggal berangkat minimal hari ini, tanggal pulang harus setelahnya, durasi 1&ndash;7 hari.</p>
                            </div>
                            <div class="rounded border border-line bg-sand/30 p-3">
                                <p class="font-semibold text-text">Jumlah orang</p>
                                <p class="text-muted text-xs mt-1">1&ndash;50 orang. Jumlah ini dipakai untuk menghitung tiket per destinasi.</p>
                            </div>
                            <div class="rounded border border-line bg-sand/30 p-3">
                                <p class="font-semibold text-text">Kategori wisata</p>
                                <p class="text-muted text-xs mt-1">Pilih minimal satu kategori atau subkategori. Tidak ada pilihan yang otomatis tercentang.</p>
                            </div>
                            <div class="rounded border border-line bg-sand/30 p-3">
                                <p class="font-semibold text-text">Tipe traveler &amp; fisik</p>
                                <p class="text-muted text-xs mt-1">Solo, couple, family, atau group; intensitas santai, sedang, atau aktif.</p>
                            </div>
                            <div class="rounded border border-line bg-sand/30 p-3 sm:col-span-2">
                                <p class="font-semibold text-text">Lokasi awal / penginapan</p>
                                <p class="text-muted text-xs mt-1">
                                    Isi nama hotel atau titik awal, pilih zona <strong>Dalam Gianyar</strong> atau <strong>Luar Gianyar</strong>,
                                    lalu tandai titik di peta, klik <strong>Gunakan Lokasi Saya</strong>, atau isi latitude/longitude manual.
                                </p>
                            </div>
                        </div>
                        <x-alert type="warning" class="mt-4">
                            Zona lokasi menentukan opsi penjemputan. Jika menginap di luar Gianyar, opsi <strong>jemput hotel</strong> tidak tersedia dan Anda harus memilih titik kumpul.
                        </x-alert>
                    </div>
                </div>
            </x-card>

            <x-card class="p-6">
                <div class="flex items-start gap-4">
                    <span class="w-9 h-9 rounded-full bg-forest text-white flex items-center justify-center font-inter font-semibold text-sm shrink-0">3</span>
                    <div>
                        <h2 class="font-playfair text-xl font-bold text-text">Generate, sunting, dan simpan itinerary</h2>
                        <p class="text-muted text-sm mt-1">Sistem menyusun otomatis 3 kegiatan per hari: pagi, siang, dan sore.</p>
                        <ul class="mt-3 flex flex-col gap-1 text-sm text-text list-disc pl-5">
                            <li><strong>Generate otomatis</strong> mempertimbangkan jarak antar destinasi (Haversine), kecocokan kategori, keragaman jenis wisata, dan faktor acak terkontrol. Hasil bisa berbeda setiap kali diacak.</li>
                            <li><strong>Acak ulang</strong> membuat alternatif rute baru tanpa menghapus destinasi yang Anda kecualikan.</li>
                            <li><strong>Ganti destinasi</strong> lewat saran pengganti, <strong>tambah</strong> dari katalog, <strong>hapus</strong>, atau <strong>urutkan ulang</strong> kegiatan.</li>
                            <li><strong>Kunci</strong> kegiatan tertentu agar tidak ikut berubah saat regenerate, dan atur ulang durasi kunjungan.</li>
                            <li>Tersedia <strong>undo</strong>, <strong>redo</strong>, dan <strong>reset</strong>. Setiap perubahan penting disimpan sebagai revisi itinerary.</li>
                            <li>Klik <strong>Simpan Itinerary</strong> untuk menyimpannya ke <strong>Koleksi Itinerary</strong> di menu avatar.</li>
                        </ul>
                        <x-alert type="info" class="mt-4">
                            Itinerary yang sudah terhubung dengan pesanan aktif akan terkunci dan tidak bisa diacak ulang, agar jadwal yang sudah dibayar tidak berubah.
                        </x-alert>
                    </div>
                </div>
            </x-card>

            <x-card class="p-6">
                <div class="flex items-start gap-4">
                    <span class="w-9 h-9 rounded-full bg-forest text-white flex items-center justify-center font-inter font-semibold text-sm shrink-0">4</span>
                    <div>
                        <h2 class="font-playfair text-xl font-bold text-text">Pilih tour guide dan travel gear</h2>
                        <p class="text-muted text-sm mt-1">Rekomendasi muncul di bawah itinerary dan menyesuaikan rute serta tanggal Anda.</p>
                        <ul class="mt-3 flex flex-col gap-1 text-sm text-text list-disc pl-5">
                            <li><strong>Guide</strong>: rekomendasi mempertimbangkan spesialisasi, area layanan, rating, tarif, dan ketersediaan tanggal. Klik seluruh kartu untuk memilih, klik lagi untuk membatalkan.</li>
                            <li><strong>Gear</strong>: rekomendasi menyesuaikan jenis destinasi (mis. dry bag untuk air terjun) dan stok pada rentang tanggal sewa.</li>
                            <li>Paket <strong>Planner + Guide + Gear</strong> memberi diskon bundle 10% dari subtotal guide dan gear.</li>
                            <li>Anda juga bisa memesan tanpa guide, tanpa gear, atau keduanya.</li>
                        </ul>
                    </div>
                </div>
            </x-card>

            <x-card class="p-6">
                <div class="flex items-start gap-4">
                    <span class="w-9 h-9 rounded-full bg-forest text-white flex items-center justify-center font-inter font-semibold text-sm shrink-0">5</span>
                    <div class="w-full">
                        <h2 class="font-playfair text-xl font-bold text-text">Tentukan skenario pertemuan</h2>
                        <p class="text-muted text-sm mt-1">Ada tiga skenario hybrid yang didukung sistem.</p>
                        <div class="mt-4 overflow-x-auto">
                            <table class="w-full text-left text-sm border border-line">
                                <thead class="bg-sand/60">
                                    <tr class="border-b border-line">
                                        <th class="p-3 font-semibold text-text">Skenario</th>
                                        <th class="p-3 font-semibold text-text">Syarat</th>
                                        <th class="p-3 font-semibold text-text">Titik pertemuan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr class="border-b border-line">
                                        <td class="p-3">Tanpa gear &middot; titik kumpul</td>
                                        <td class="p-3 text-muted">Zona dalam atau luar Gianyar</td>
                                        <td class="p-3 text-muted">Destinasi pertama</td>
                                    </tr>
                                    <tr class="border-b border-line">
                                        <td class="p-3">Sewa gear &middot; titik kumpul</td>
                                        <td class="p-3 text-muted">Zona dalam atau luar Gianyar</td>
                                        <td class="p-3 text-muted">Gerai penyedia gear, lalu berangkat bersama</td>
                                    </tr>
                                    <tr>
                                        <td class="p-3">Sewa gear &middot; jemput hotel</td>
                                        <td class="p-3 text-muted">Hanya jika menginap di dalam Gianyar</td>
                                        <td class="p-3 text-muted">Hotel &rarr; singgah ke gerai gear &rarr; destinasi pertama</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <x-alert type="warning" class="mt-4">
                            Gear tidak diantar ke hotel. Pada skenario jemput hotel, guide tetap mengantar Anda singgah ke gerai mitra untuk mengambil perlengkapan.
                        </x-alert>
                    </div>
                </div>
            </x-card>

            <x-card class="p-6">
                <div class="flex items-start gap-4">
                    <span class="w-9 h-9 rounded-full bg-forest text-white flex items-center justify-center font-inter font-semibold text-sm shrink-0">6</span>
                    <div>
                        <h2 class="font-playfair text-xl font-bold text-text">Periksa ringkasan dan bayar</h2>
                        <p class="text-muted text-sm mt-1">Halaman ringkasan menghitung ulang semua harga dari database, bukan dari input browser.</p>
                        <ul class="mt-3 flex flex-col gap-1 text-sm text-text list-disc pl-5">
                            <li><strong>Jasa guide</strong>: tarif per hari &times; durasi perjalanan.</li>
                            <li><strong>Sewa gear</strong>: harga &times; durasi &times; jumlah unit, ditambah deposit yang dikembalikan setelah gear kembali lengkap.</li>
                            <li><strong>Tiket destinasi</strong>: harga tiket &times; jumlah orang, dihitung sekali per destinasi unik.</li>
                            <li><strong>Diskon bundle</strong> 10% bila memilih guide dan gear sekaligus.</li>
                            <li>Pembayaran memakai <strong>Midtrans Snap</strong> (Sandbox saat pengembangan): QRIS, virtual account, e-wallet, atau kartu sesuai yang tersedia.</li>
                            <li>Batas pembayaran 24 jam. Pesanan yang kedaluwarsa akan dibatalkan dan slot guide/gear dilepas kembali.</li>
                        </ul>
                        <x-alert type="info" class="mt-4">
                            Jika status belum berubah setelah membayar, buka detail pesanan dan klik <strong>Cek Status Pembayaran</strong>. Sistem akan mengambil status terbaru langsung dari Midtrans.
                        </x-alert>
                    </div>
                </div>
            </x-card>

            <x-card class="p-6">
                <div class="flex items-start gap-4">
                    <span class="w-9 h-9 rounded-full bg-forest text-white flex items-center justify-center font-inter font-semibold text-sm shrink-0">7</span>
                    <div>
                        <h2 class="font-playfair text-xl font-bold text-text">Gunakan e-tiket dan hubungi penyedia</h2>
                        <ul class="mt-3 flex flex-col gap-1 text-sm text-text list-disc pl-5">
                            <li>Setelah status <strong>Lunas</strong>, e-tiket per destinasi muncul di detail pesanan.</li>
                            <li>Setiap tiket memuat nama destinasi, hari/tanggal, jumlah orang, dan <strong>kode referensi unik</strong>.</li>
                            <li>Destinasi gratis tetap mendapat kartu tiket dengan label <strong>Gratis / Tanpa Tiket</strong>.</li>
                            <li>Alamat pengambilan gear dan rincian perlengkapan baru terbuka setelah lunas.</li>
                            <li>Kontak guide muncul setelah guide menerima pesanan; kontak mitra gear muncul setelah lunas. Gunakan tombol <strong>Chat WhatsApp</strong> untuk koordinasi.</li>
                            <li>Tunjukkan e-tiket di pintu masuk destinasi dan tunjukkan detail pesanan saat mengambil gear.</li>
                        </ul>
                    </div>
                </div>
            </x-card>

            <x-card class="p-6">
                <div class="flex items-start gap-4">
                    <span class="w-9 h-9 rounded-full bg-forest text-white flex items-center justify-center font-inter font-semibold text-sm shrink-0">8</span>
                    <div>
                        <h2 class="font-playfair text-xl font-bold text-text">Kelola riwayat dan koleksi</h2>
                        <ul class="mt-3 flex flex-col gap-1 text-sm text-text list-disc pl-5">
                            <li><strong>Pesanan Saya</strong> menampilkan seluruh pesanan beserta status pembayaran dan tombol aksi.</li>
                            <li><strong>Koleksi Itinerary</strong> menyimpan itinerary yang pernah Anda simpan dan bisa dibuka kembali kapan saja.</li>
                            <li>Detail pesanan menampilkan rencana pertemuan, jadwal perjalanan, e-tiket, dan kontak yang sudah dibuka.</li>
                        </ul>
                    </div>
                </div>
            </x-card>
        </div>
    </section>

    {{-- ================= GUIDE ================= --}}
    <section id="panel-guide" role="tabpanel" aria-labelledby="tab-guide" data-guide-panel="guide" tabindex="0" class="hidden">
        <div class="flex flex-col gap-5">
            <x-card class="p-6">
                <div class="flex items-start gap-4">
                    <span class="w-9 h-9 rounded-full bg-forest text-white flex items-center justify-center font-inter font-semibold text-sm shrink-0">1</span>
                    <div>
                        <h2 class="font-playfair text-xl font-bold text-text">Daftar sebagai tour guide</h2>
                        <p class="text-muted text-sm mt-1">Akun guide harus diverifikasi admin sebelum bisa menerima pesanan.</p>
                        <ul class="mt-3 flex flex-col gap-1 text-sm text-text list-disc pl-5">
                            <li>Buka halaman <strong>Daftar</strong> dan pilih peran <strong>Tour Guide</strong>.</li>
                            <li>Lengkapi bahasa yang dikuasai, spesialisasi, area layanan, tarif per hari, dan pengalaman.</li>
                            <li>Unggah foto KTP (wajib) dan sertifikat/lisensi bila ada.</li>
                            <li>Setelah submit, akun berstatus <strong>Menunggu Verifikasi</strong> dan Anda diarahkan ke halaman status pengajuan.</li>
                        </ul>
                    </div>
                </div>
            </x-card>

            <x-card class="p-6">
                <div class="flex items-start gap-4">
                    <span class="w-9 h-9 rounded-full bg-forest text-white flex items-center justify-center font-inter font-semibold text-sm shrink-0">2</span>
                    <div>
                        <h2 class="font-playfair text-xl font-bold text-text">Tunggu verifikasi admin</h2>
                        <ul class="mt-3 flex flex-col gap-1 text-sm text-text list-disc pl-5">
                            <li>Admin memeriksa kelengkapan dokumen dan data profil.</li>
                            <li>Jika disetujui, akun aktif dan Anda bisa masuk ke dashboard guide.</li>
                            <li>Jika ditolak, halaman status pengajuan menampilkan catatan admin. Anda dapat mengunggah ulang dokumen perbaikan lewat tombol <strong>Ajukan Ulang</strong>.</li>
                        </ul>
                    </div>
                </div>
            </x-card>

            <x-card class="p-6">
                <div class="flex items-start gap-4">
                    <span class="w-9 h-9 rounded-full bg-forest text-white flex items-center justify-center font-inter font-semibold text-sm shrink-0">3</span>
                    <div>
                        <h2 class="font-playfair text-xl font-bold text-text">Kenali dashboard guide</h2>
                        <ul class="mt-3 flex flex-col gap-1 text-sm text-text list-disc pl-5">
                            <li><strong>Dashboard</strong> menampilkan rating, jumlah ulasan, job selesai, acceptance rate, permintaan menunggu, dan jadwal mendatang.</li>
                            <li><strong>Kalender Ketersediaan</strong> dipakai menandai tanggal tersedia atau diblokir.</li>
                            <li><strong>Permintaan Booking</strong> berisi semua permintaan pemanduan beserta statusnya.</li>
                        </ul>
                    </div>
                </div>
            </x-card>

            <x-card class="p-6">
                <div class="flex items-start gap-4">
                    <span class="w-9 h-9 rounded-full bg-forest text-white flex items-center justify-center font-inter font-semibold text-sm shrink-0">4</span>
                    <div>
                        <h2 class="font-playfair text-xl font-bold text-text">Atur kalender ketersediaan</h2>
                        <ul class="mt-3 flex flex-col gap-1 text-sm text-text list-disc pl-5">
                            <li>Buka tanggal yang ingin diatur, lalu pilih <strong>Blokir</strong> atau <strong>Buka</strong> kembali.</li>
                            <li>Tanggal yang sedang terikat pesanan aktif (<em>ditahan</em> atau <em>terpesan</em>) tidak bisa diblokir manual.</li>
                            <li>Saat wisatawan memesan, sistem mengunci tanggal dengan row lock agar tidak terjadi double booking.</li>
                            <li>Jika Anda menolak pesanan, tanggal otomatis dikembalikan menjadi tersedia.</li>
                        </ul>
                    </div>
                </div>
            </x-card>

            <x-card class="p-6">
                <div class="flex items-start gap-4">
                    <span class="w-9 h-9 rounded-full bg-forest text-white flex items-center justify-center font-inter font-semibold text-sm shrink-0">5</span>
                    <div>
                        <h2 class="font-playfair text-xl font-bold text-text">Tangani permintaan booking</h2>
                        <ul class="mt-3 flex flex-col gap-1 text-sm text-text list-disc pl-5">
                            <li>Buka <strong>Permintaan Booking</strong>, lalu periksa tanggal, tarif snapshot, rencana pertemuan, dan titik jemput/titik kumpul.</li>
                            <li>Jika pesanan menyewa gear, halaman guide menampilkan lokasi gerai yang akan disinggahi, tetapi <strong>rincian alat disembunyikan</strong>.</li>
                            <li>Klik <strong>Terima Pesanan</strong> untuk menyetujui. Acceptance rate ikut diperbarui dan wisatawan mendapat notifikasi.</li>
                            <li>Klik <strong>Tolak</strong> hanya dengan alasan yang jelas; alasan wajib diisi dan diteruskan ke wisatawan.</li>
                            <li>Menerima pesanan membuka akses kontak wisatawan (email, nomor HP, dan tombol WhatsApp).</li>
                        </ul>
                        <x-alert type="warning" class="mt-4">
                            Jangan membagikan rincian perlengkapan atau data pribadi wisatawan ke pihak lain. Kontak wisatawan hanya untuk keperluan koordinasi pesanan ini.
                        </x-alert>
                    </div>
                </div>
            </x-card>

            <x-card class="p-6">
                <div class="flex items-start gap-4">
                    <span class="w-9 h-9 rounded-full bg-forest text-white flex items-center justify-center font-inter font-semibold text-sm shrink-0">6</span>
                    <div>
                        <h2 class="font-playfair text-xl font-bold text-text">Dampingi wisatawan di hari-H</h2>
                        <ul class="mt-3 flex flex-col gap-1 text-sm text-text list-disc pl-5">
                            <li>Konfirmasi ulang titik jemput melalui WhatsApp setelah pesanan diterima.</li>
                            <li>Jika wisatawan menyewa gear dan memilih jemput hotel, antar mereka singgah ke gerai mitra sebelum destinasi pertama.</li>
                            <li>Untuk skenario titik kumpul tanpa gear, pertemuan langsung di destinasi pertama.</li>
                            <li>Gunakan halaman booking untuk melihat status pesanan dan rencana pertemuan terbaru.</li>
                        </ul>
                    </div>
                </div>
            </x-card>

            <x-card class="p-6">
                <h2 class="font-playfair text-xl font-bold text-text mb-1">Arti status booking</h2>
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full text-left text-sm border border-line">
                        <thead class="bg-sand/60">
                            <tr class="border-b border-line">
                                <th class="p-3 font-semibold text-text">Status</th>
                                <th class="p-3 font-semibold text-text">Artinya</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr class="border-b border-line"><td class="p-3 font-medium">Menunggu konfirmasi guide</td><td class="p-3 text-muted">Wisatawan sudah memesan, Anda perlu menerima atau menolak.</td></tr>
                            <tr class="border-b border-line"><td class="p-3 font-medium">Dikonfirmasi guide</td><td class="p-3 text-muted">Anda sudah menerima; wisatawan melanjutkan pembayaran.</td></tr>
                            <tr class="border-b border-line"><td class="p-3 font-medium">Terkonfirmasi</td><td class="p-3 text-muted">Pembayaran lunas dan pesanan aktif.</td></tr>
                            <tr><td class="p-3 font-medium">Ditolak</td><td class="p-3 text-muted">Anda menolak dengan alasan; tanggal dilepas kembali.</td></tr>
                        </tbody>
                    </table>
                </div>
            </x-card>
        </div>
    </section>

    {{-- ================= MITRA ================= --}}
    <section id="panel-mitra" role="tabpanel" aria-labelledby="tab-mitra" data-guide-panel="mitra" tabindex="0" class="hidden">
        <div class="flex flex-col gap-5">
            <x-card class="p-6">
                <div class="flex items-start gap-4">
                    <span class="w-9 h-9 rounded-full bg-forest text-white flex items-center justify-center font-inter font-semibold text-sm shrink-0">1</span>
                    <div>
                        <h2 class="font-playfair text-xl font-bold text-text">Daftar sebagai penyedia travel gear</h2>
                        <p class="text-muted text-sm mt-1">Akun mitra harus diverifikasi admin sebelum katalog tampil ke wisatawan.</p>
                        <ul class="mt-3 flex flex-col gap-1 text-sm text-text list-disc pl-5">
                            <li>Buka halaman <strong>Daftar</strong> dan pilih peran <strong>Penyedia Gear</strong>.</li>
                            <li>Isi nama usaha, alamat, kecamatan, dan metode serah terima.</li>
                            <li>Unggah foto KTP dan bukti usaha (NIB, foto toko, atau surat izin).</li>
                            <li>Setelah submit, akun berstatus <strong>Menunggu Verifikasi</strong>.</li>
                        </ul>
                    </div>
                </div>
            </x-card>

            <x-card class="p-6">
                <div class="flex items-start gap-4">
                    <span class="w-9 h-9 rounded-full bg-forest text-white flex items-center justify-center font-inter font-semibold text-sm shrink-0">2</span>
                    <div>
                        <h2 class="font-playfair text-xl font-bold text-text">Tunggu verifikasi admin</h2>
                        <ul class="mt-3 flex flex-col gap-1 text-sm text-text list-disc pl-5">
                            <li>Admin memeriksa legalitas usaha dan kelengkapan dokumen.</li>
                            <li>Jika disetujui, dashboard mitra aktif dan gear Anda bisa muncul di rekomendasi.</li>
                            <li>Jika ditolak, perbaiki dokumen lewat halaman status pengajuan lalu ajukan ulang.</li>
                        </ul>
                    </div>
                </div>
            </x-card>

            <x-card class="p-6">
                <div class="flex items-start gap-4">
                    <span class="w-9 h-9 rounded-full bg-forest text-white flex items-center justify-center font-inter font-semibold text-sm shrink-0">3</span>
                    <div>
                        <h2 class="font-playfair text-xl font-bold text-text">Kelola katalog gear</h2>
                        <p class="text-muted text-sm mt-1">Menu <strong>Katalog Gear</strong> mendukung tambah, ubah, dan hapus barang.</p>
                        <ul class="mt-3 flex flex-col gap-1 text-sm text-text list-disc pl-5">
                            <li>Pilih kategori gear, nama barang, deskripsi, dan foto.</li>
                            <li>Tentukan tipe <strong>sewa</strong> atau <strong>beli</strong>, harga, deposit, dan total stok.</li>
                            <li>Isi varian ukuran dan tag aktivitas agar rekomendasi lebih tepat (mis. air terjun, trekking, pura).</li>
                            <li>Nonaktifkan barang yang sedang tidak tersedia tanpa menghapus riwayatnya.</li>
                        </ul>
                        <x-alert type="info" class="mt-4">
                            Stok yang bisa dipesan dihitung dari total stok dikurangi reservasi aktif pada rentang tanggal yang sama. Sistem menolak pesanan jika stok tidak mencukupi.
                        </x-alert>
                    </div>
                </div>
            </x-card>

            <x-card class="p-6">
                <div class="flex items-start gap-4">
                    <span class="w-9 h-9 rounded-full bg-forest text-white flex items-center justify-center font-inter font-semibold text-sm shrink-0">4</span>
                    <div>
                        <h2 class="font-playfair text-xl font-bold text-text">Tangani pesanan masuk</h2>
                        <ul class="mt-3 flex flex-col gap-1 text-sm text-text list-disc pl-5">
                            <li>Menu <strong>Pesanan Masuk</strong> menampilkan barang, jumlah, tanggal sewa, subtotal, deposit, dan metode serah terima.</li>
                            <li>Kontak wisatawan hanya muncul setelah pembayaran <strong>lunas</strong>; sebelum itu tampil sebagai terkunci.</li>
                            <li>Konfirmasi pesanan, tandai <strong>siap diambil</strong>, <strong>dipakai</strong>, lalu <strong>dikembalikan</strong> sesuai alur status.</li>
                            <li>Jika menolak, isi alasan penolakan agar wisatawan mendapat informasi yang jelas.</li>
                        </ul>
                    </div>
                </div>
            </x-card>

            <x-card class="p-6">
                <div class="flex items-start gap-4">
                    <span class="w-9 h-9 rounded-full bg-forest text-white flex items-center justify-center font-inter font-semibold text-sm shrink-0">5</span>
                    <div>
                        <h2 class="font-playfair text-xl font-bold text-text">Serah terima dan deposit</h2>
                        <ul class="mt-3 flex flex-col gap-1 text-sm text-text list-disc pl-5">
                            <li>Dalam alur checkout saat ini, gear selalu diambil di gerai mitra. Bahkan pada skenario jemput hotel, guide mengantar wisatawan singgah ke gerai.</li>
                            <li>Periksa kondisi barang saat diserahkan dan saat dikembalikan.</li>
                            <li>Deposit dikembalikan setelah gear kembali lengkap; catat kerusakan atau kekurangan bila ada.</li>
                            <li>Gunakan tombol WhatsApp di pesanan untuk koordinasi setelah pembayaran lunas.</li>
                        </ul>
                        <x-alert type="warning" class="mt-4">
                            Jangan meminta pembayaran di luar platform. Seluruh transaksi harus tercatat agar perlindungan dan audit trail tetap berjalan.
                        </x-alert>
                    </div>
                </div>
            </x-card>

            <x-card class="p-6">
                <div class="flex items-start gap-4">
                    <span class="w-9 h-9 rounded-full bg-forest text-white flex items-center justify-center font-inter font-semibold text-sm shrink-0">6</span>
                    <div>
                        <h2 class="font-playfair text-xl font-bold text-text">Pantau performa usaha</h2>
                        <ul class="mt-3 flex flex-col gap-1 text-sm text-text list-disc pl-5">
                            <li>Dashboard menampilkan jumlah gear, pesanan aktif, dan ringkasan pendapatan.</li>
                            <li>Gunakan data ini untuk mengatur stok dan harga pada tanggal ramai.</li>
                            <li>Respons cepat terhadap pesanan masuk meningkatkan pengalaman wisatawan.</li>
                        </ul>
                    </div>
                </div>
            </x-card>

            <x-card class="p-6">
                <h2 class="font-playfair text-xl font-bold text-text mb-1">Arti status pesanan gear</h2>
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full text-left text-sm border border-line">
                        <thead class="bg-sand/60">
                            <tr class="border-b border-line">
                                <th class="p-3 font-semibold text-text">Status</th>
                                <th class="p-3 font-semibold text-text">Artinya</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr class="border-b border-line"><td class="p-3 font-medium">Menunggu konfirmasi mitra</td><td class="p-3 text-muted">Pesanan baru masuk dan menunggu respons Anda.</td></tr>
                            <tr class="border-b border-line"><td class="p-3 font-medium">Dikonfirmasi mitra</td><td class="p-3 text-muted">Pesanan diterima dan stok ditahan untuk tanggal tersebut.</td></tr>
                            <tr class="border-b border-line"><td class="p-3 font-medium">Siap diambil</td><td class="p-3 text-muted">Barang sudah disiapkan di gerai.</td></tr>
                            <tr class="border-b border-line"><td class="p-3 font-medium">Dipakai</td><td class="p-3 text-muted">Barang sudah diserahkan ke wisatawan.</td></tr>
                            <tr class="border-b border-line"><td class="p-3 font-medium">Dikembalikan / Selesai</td><td class="p-3 text-muted">Barang kembali dan transaksi sewa tuntas.</td></tr>
                            <tr><td class="p-3 font-medium">Ditolak / Dibatalkan</td><td class="p-3 text-muted">Pesanan tidak dilanjutkan dan stok dilepas.</td></tr>
                        </tbody>
                    </table>
                </div>
            </x-card>
        </div>
    </section>

    {{-- FAQ --}}
    <div class="mt-12">
        <h2 class="font-playfair text-2xl font-bold text-text mb-2">Pertanyaan yang sering muncul</h2>
        <p class="text-muted text-sm mb-5">Ringkasan hal yang paling sering ditanyakan wisatawan, guide, dan mitra.</p>
        <div class="flex flex-col gap-3">
            <details class="border border-line rounded-md bg-white p-4">
                <summary class="font-inter font-semibold text-text text-sm cursor-pointer">Apakah saya harus memesan guide dan gear?</summary>
                <p class="text-muted text-sm mt-2">Tidak. Anda bisa memesan itinerary saja, menambah guide, menambah gear, atau memilih paket lengkap dengan diskon bundle 10%.</p>
            </details>
            <details class="border border-line rounded-md bg-white p-4">
                <summary class="font-inter font-semibold text-text text-sm cursor-pointer">Mengapa hasil itinerary berubah saat diacak ulang?</summary>
                <p class="text-muted text-sm mt-2">Generator memakai kombinasi skor preferensi, jarak, keragaman, dan faktor acak terkontrol. Tujuannya memberi alternatif rute yang tetap relevan. Destinasi yang Anda kecualikan tidak akan muncul kembali.</p>
            </details>
            <details class="border border-line rounded-md bg-white p-4">
                <summary class="font-inter font-semibold text-text text-sm cursor-pointer">Kapan e-tiket diterbitkan?</summary>
                <p class="text-muted text-sm mt-2">E-tiket per destinasi muncul di detail pesanan setelah status pembayaran berubah menjadi <strong>Lunas</strong>. Setiap tiket memiliki kode referensi unik dan jumlah orang sesuai pesanan.</p>
            </details>
            <details class="border border-line rounded-md bg-white p-4">
                <summary class="font-inter font-semibold text-text text-sm cursor-pointer">Bagaimana jika pembayaran sudah berhasil tetapi status belum berubah?</summary>
                <p class="text-muted text-sm mt-2">Buka detail pesanan dan klik <strong>Cek Status Pembayaran</strong>. Sistem akan memeriksa status terbaru langsung ke Midtrans. Pada lingkungan produksi, webhook Midtrans juga memperbarui status secara otomatis.</p>
            </details>
            <details class="border border-line rounded-md bg-white p-4">
                <summary class="font-inter font-semibold text-text text-sm cursor-pointer">Bagaimana cara menghubungi guide atau penyedia gear?</summary>
                <p class="text-muted text-sm mt-2">Kontak guide terbuka setelah guide menerima pesanan. Kontak mitra gear terbuka setelah pembayaran lunas. Tombol <strong>Chat WhatsApp</strong> tersedia di detail pesanan. Sebelum syarat itu terpenuhi, nomor tidak ditampilkan demi privasi.</p>
            </details>
            <details class="border border-line rounded-md bg-white p-4">
                <summary class="font-inter font-semibold text-text text-sm cursor-pointer">Apakah gear bisa diantar ke hotel?</summary>
                <p class="text-muted text-sm mt-2">Belum. Gear selalu diambil di gerai mitra. Pada skenario jemput hotel, guide mengantar Anda singgah ke gerai terlebih dahulu sebelum menuju destinasi pertama.</p>
            </details>
        </div>
    </div>

    {{-- CTA --}}
    <x-card class="p-6 mt-10">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h2 class="font-playfair text-xl font-bold text-text">Siap mencoba?</h2>
                <p class="text-muted text-sm mt-1">Mulai dari preferensi perjalanan atau kelola akun Anda.</p>
            </div>
            <div class="flex flex-wrap gap-3">
                @auth
                    <a href="{{ $dashboardUrl }}" class="inline-flex h-12 items-center px-6 bg-forest text-white rounded text-sm font-semibold hover:bg-forest-dark">Buka Dashboard</a>
                @else
                    <a href="{{ route('register') }}" class="inline-flex h-12 items-center px-6 bg-forest text-white rounded text-sm font-semibold hover:bg-forest-dark">Buat Akun</a>
                    <a href="{{ route('login') }}" class="inline-flex h-12 items-center px-6 border border-line text-text rounded text-sm font-semibold hover:border-forest">Masuk</a>
                @endauth
                <a href="{{ route('preferensi.create') }}" class="inline-flex h-12 items-center px-6 border border-line text-text rounded text-sm font-semibold hover:border-forest">Buat Itinerary</a>
            </div>
        </div>
    </x-card>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const tablist = document.getElementById('panduan-tabs');
    if (!tablist) return;

    const tabs = Array.from(tablist.querySelectorAll('[data-guide-tab]'));
    const panels = Array.from(document.querySelectorAll('[data-guide-panel]'));
    const validKeys = tabs.map((tab) => tab.dataset.guideTab);

    const activeClasses = ['border-forest', 'text-forest', 'font-semibold'];
    const inactiveClasses = ['border-transparent', 'text-muted'];

    function activate(key, options) {
        const opts = options || {};
        if (!validKeys.includes(key)) {
            key = validKeys[0];
        }

        tabs.forEach((tab) => {
            const isActive = tab.dataset.guideTab === key;
            tab.setAttribute('aria-selected', isActive ? 'true' : 'false');
            tab.setAttribute('tabindex', isActive ? '0' : '-1');
            activeClasses.forEach((className) => tab.classList.toggle(className, isActive));
            inactiveClasses.forEach((className) => tab.classList.toggle(className, !isActive));
            if (isActive && opts.focusTab) {
                tab.focus();
            }
        });

        panels.forEach((panel) => {
            panel.classList.toggle('hidden', panel.dataset.guidePanel !== key);
        });

        if (opts.updateHash !== false) {
            history.replaceState(null, '', '#' + key);
        }
    }

    tabs.forEach((tab, index) => {
        tab.addEventListener('click', function () {
            activate(tab.dataset.guideTab);
        });

        tab.addEventListener('keydown', function (event) {
            if (!['ArrowRight', 'ArrowLeft', 'Home', 'End'].includes(event.key)) return;
            event.preventDefault();

            let nextIndex = index;
            if (event.key === 'ArrowRight') nextIndex = (index + 1) % tabs.length;
            if (event.key === 'ArrowLeft') nextIndex = (index - 1 + tabs.length) % tabs.length;
            if (event.key === 'Home') nextIndex = 0;
            if (event.key === 'End') nextIndex = tabs.length - 1;

            activate(tabs[nextIndex].dataset.guideTab, { focusTab: true });
        });
    });

    document.querySelectorAll('[data-guide-jump]').forEach((button) => {
        button.addEventListener('click', function () {
            activate(button.dataset.guideJump);
            tablist.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    });

    const hash = window.location.hash.replace('#', '');
    const queryTab = new URLSearchParams(window.location.search).get('tab');
    const initial = validKeys.includes(queryTab) ? queryTab : (validKeys.includes(hash) ? hash : validKeys[0]);

    activate(initial, { updateHash: false });
});
</script>
@endpush
