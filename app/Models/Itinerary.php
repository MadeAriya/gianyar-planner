<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Itinerary extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tgl_berangkat' => 'date',
            'tgl_pulang' => 'date',
            'kategori' => 'array',
            'seed' => 'integer',
            'seed_dasar' => 'integer',
            'versi' => 'integer',
            'jumlah_edit' => 'integer',
            'lokasi_awal_lat' => 'float',
            'lokasi_awal_lng' => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ItineraryItem::class)->orderBy('hari_ke')->orderBy('urutan');
    }

    public function pesanan(): HasOne
    {
        return $this->hasOne(Pesanan::class);
    }

    public function exclusions(): HasMany
    {
        return $this->hasMany(ItineraryExclusion::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(ItineraryRevision::class)->orderBy('versi', 'asc');
    }

    public function isLocked(): bool
    {
        return $this->status === 'terkunci';
    }

    public function hasLokasiAwal(): bool
    {
        return $this->lokasi_awal_lat !== null && $this->lokasi_awal_lng !== null;
    }

    public function lokasiAwalLabel(): string
    {
        if (! $this->lokasi_awal_nama) {
            return 'Titik awal belum diatur';
        }

        $zona = $this->lokasi_awal_zona === 'dalam_gianyar' ? 'Dalam Gianyar' : 'Luar Gianyar';

        return "{$this->lokasi_awal_nama} ({$zona})";
    }
}
