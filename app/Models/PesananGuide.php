<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PesananGuide extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tanggal_mulai' => 'date',
            'tanggal_selesai' => 'date',
            'tarif_snapshot' => 'integer',
            'responded_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(Pesanan::class);
    }

    public function guide(): BelongsTo
    {
        return $this->belongsTo(TourGuide::class, 'guide_id');
    }

    /**
     * Kontak wisatawan baru dibuka setelah guide menerima pesanan
     * atau pembayaran sudah lunas.
     */
    public function contactUnlocked(): bool
    {
        if (in_array($this->status, ['ditolak', 'dibatalkan_guide', 'dibatalkan_user', 'kedaluwarsa'], true)) {
            return false;
        }

        if ($this->pesanan?->isLunas()) {
            return true;
        }

        return in_array($this->status, ['dikonfirmasi_guide', 'terkonfirmasi', 'berlangsung', 'selesai'], true);
    }
}
