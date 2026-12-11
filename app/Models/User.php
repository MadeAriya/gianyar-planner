<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $guarded = ['id'];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Mutator & Accessor untuk sinkronisasi kolom `nama` dan `name`.
     */
    protected function nama(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value ?? $this->attributes['name'] ?? null,
            set: fn (?string $value): array => [
                'nama' => $value,
                'name' => $value,
            ],
        );
    }

    /**
     * Profil Tour Guide (1:1 jika role tour_guide).
     */
    public function tourGuide(): HasOne
    {
        return $this->hasOne(TourGuide::class);
    }

    /**
     * Profil Mitra Penyedia Gear (1:1 jika role mitra).
     */
    public function mitra(): HasOne
    {
        return $this->hasOne(Mitra::class);
    }

    /**
     * Riwayat itinerary milik user.
     */
    public function itineraries(): HasMany
    {
        return $this->hasMany(Itinerary::class);
    }

    /**
     * Riwayat pesanan tiket / paket wisata.
     */
    public function pesanans(): HasMany
    {
        return $this->hasMany(Pesanan::class);
    }

    /**
     * Notifikasi in-app untuk user.
     */
    public function inAppNotifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    // Role Helper Methods
    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    public function isTourGuide(): bool
    {
        return $this->role === 'tour_guide';
    }

    public function isMitra(): bool
    {
        return $this->role === 'mitra';
    }

    public function isUser(): bool
    {
        return $this->role === 'user';
    }

    public function isWisatawan(): bool
    {
        return $this->role === 'user';
    }

    // Status Helper Methods
    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isRejected(): bool
    {
        return $this->status === 'rejected';
    }

    public function isSuspended(): bool
    {
        return $this->status === 'suspended';
    }

    /**
     * Nomor WhatsApp dalam format internasional tanpa tanda baca.
     */
    public function whatsappNumber(): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $this->no_hp) ?? '';

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        return strlen($digits) >= 10 ? $digits : null;
    }

    /**
     * Tautan deeplink WhatsApp untuk menghubungi pengguna ini.
     */
    public function whatsappUrl(): ?string
    {
        $number = $this->whatsappNumber();

        return $number === null ? null : 'https://wa.me/'.$number;
    }
}
