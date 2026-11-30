<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Pesanan extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tgl_pesan' => 'date',
            'total_bayar' => 'integer',
            'total_tiket' => 'integer',
            'rincian_tiket' => 'array',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function itinerary(): BelongsTo
    {
        return $this->belongsTo(Itinerary::class);
    }

    public function pesananGuide(): HasOne
    {
        return $this->hasOne(PesananGuide::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PesananItem::class);
    }

    public function midtransOrders(): HasMany
    {
        return $this->hasMany(MidtransOrder::class);
    }

    public function latestMidtransOrder(): HasOne
    {
        return $this->hasOne(MidtransOrder::class)->latestOfMany();
    }

    public function isLunas(): bool
    {
        return $this->status_pembayaran === 'lunas';
    }

    public function isMenungguVerifikasi(): bool
    {
        return $this->status_pembayaran === 'menunggu_verifikasi';
    }

    public function hasGear(): bool
    {
        return $this->items->isNotEmpty();
    }

    public function isJemputHotel(): bool
    {
        return $this->metode_pertemuan === 'jemput_hotel';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function rincianTiket(): array
    {
        return is_array($this->rincian_tiket) ? $this->rincian_tiket : [];
    }

    public function firstDestinationName(): ?string
    {
        $item = $this->itinerary?->items()
            ->with('destinasi')
            ->orderBy('hari_ke')
            ->orderBy('urutan')
            ->first();

        return $item?->destinasi?->nama;
    }

    /**
     * Titik ambil gear unik berdasarkan mitra pemilik gear.
     *
     * @return array<int, array{nama_usaha: string, alamat: string, kecamatan: string, lat: float|null, lng: float|null}>
     */
    public function gearPickupPoints(): array
    {
        $points = [];

        foreach ($this->items as $item) {
            $mitra = $item->mitra;

            if (! $mitra || isset($points[$mitra->id])) {
                continue;
            }

            $points[$mitra->id] = [
                'nama_usaha' => $mitra->nama_usaha,
                'alamat' => $mitra->alamat,
                'kecamatan' => $mitra->kecamatan,
                'lat' => $mitra->lat,
                'lng' => $mitra->lng,
            ];
        }

        return array_values($points);
    }

    /**
     * Rencana pertemuan yang dipakai bersama oleh tampilan wisatawan,
     * guide, dan admin. Tidak memuat rincian alat agar aman ditampilkan
     * pada halaman guide.
     *
     * @return array{mode: string, headline: string, pickup: string|null, meeting_point: string|null, stops: array<int, array<string, mixed>>, first_destination: string|null, has_gear: bool}
     */
    public function meetingPlan(): array
    {
        $isJemputHotel = $this->isJemputHotel();
        $firstDestination = $this->firstDestinationName();
        $hasGear = $this->hasGear();
        $stops = $hasGear ? $this->gearPickupPoints() : [];

        // Lokasi menginap hanya dipakai sebagai titik jemput saat mode jemput_hotel.
        // Pada mode titik_kumpul, titik pertemuan adalah gerai penyedia gear
        // (jika menyewa) atau destinasi pertama.
        $pickup = $isJemputHotel
            ? ($this->lokasi_penjemputan ?: $this->itinerary?->lokasi_awal_nama)
            : null;
        $meetingPoint = $isJemputHotel
            ? null
            : ($stops[0]['nama_usaha'] ?? $firstDestination);

        if ($isJemputHotel) {
            $headline = $hasGear
                ? 'Guide menjemput wisatawan di hotel, lalu singgah ke gerai penyedia gear sebelum menuju destinasi pertama.'
                : 'Guide menjemput wisatawan di hotel, lalu langsung menuju destinasi pertama.';
        } else {
            $headline = $hasGear
                ? 'Wisatawan dan guide bertemu di gerai penyedia travel gear, mengambil perlengkapan, lalu berangkat bersama.'
                : 'Wisatawan dan guide bertemu langsung di destinasi pertama.';
        }

        return [
            'mode' => $this->metode_pertemuan ?: 'titik_kumpul',
            'headline' => $headline,
            'pickup' => $pickup,
            'meeting_point' => $meetingPoint,
            'stops' => $stops,
            'first_destination' => $firstDestination,
            'has_gear' => $hasGear,
        ];
    }
}
