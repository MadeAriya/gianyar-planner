<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GearCategory extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kelompok_per_unit' => 'integer',
        ];
    }

    public function gears(): HasMany
    {
        return $this->hasMany(TravelGear::class, 'gear_category_id');
    }

    /**
     * Daftar kategori gear permanen yang mencakup seluruh jenis destinasi Gianyar.
     *
     * @return array<int, array{kode: string, nama: string, sifat: string, kelompok_per_unit: int, ikon: string, deskripsi: string}>
     */
    public static function permanentDefinitions(): array
    {
        return [
            [
                'kode' => 'alas_kaki',
                'nama' => 'Alas Kaki & Water Shoes',
                'sifat' => 'per_orang',
                'kelompok_per_unit' => 1,
                'ikon' => '👟',
                'deskripsi' => 'Sandal gunung anti-selip, sepatu trekking, sepatu air, dan alas kaki nyaman untuk air terjun, bukit, sawah, pantai, dan bersepeda.',
            ],
            [
                'kode' => 'pakaian_adat',
                'nama' => 'Pakaian Adat & Kain Pura',
                'sifat' => 'per_orang',
                'kelompok_per_unit' => 1,
                'ikon' => '🥻',
                'deskripsi' => 'Kain kamen tradisional Bali, selendang (senteng), udeng, dan kain khusus melukat untuk pura, candi, situs sejarah, dan desa adat.',
            ],
            [
                'kode' => 'pakaian_cuaca',
                'nama' => 'Pakaian Cuaca & Outdoor',
                'sifat' => 'per_orang',
                'kelompok_per_unit' => 1,
                'ikon' => '🧥',
                'deskripsi' => 'Jas hujan ponco, jaket windbreaker sunrise, pakaian renang, dan baju cepat kering untuk aktivitas air dan alam terbuka.',
            ],
            [
                'kode' => 'perlengkapan_air',
                'nama' => 'Perlengkapan Air, Pantai & Dry Bag',
                'sifat' => 'per_kelompok',
                'kelompok_per_unit' => 2,
                'ikon' => '🎒',
                'deskripsi' => 'Dry bag kedap air, casing HP waterproof, handuk microfiber, dan perlengkapan pantai/arung jeram.',
            ],
            [
                'kode' => 'trekking',
                'nama' => 'Peralatan Trekking & Petualangan',
                'sifat' => 'per_orang',
                'kelompok_per_unit' => 1,
                'ikon' => '🦯',
                'deskripsi' => 'Trekking pole, headlamp/senter goa, tumbler insulasi, dan perlengkapan jelajah bukit, sawah, bersepeda, maupun ATV.',
            ],
            [
                'kode' => 'perlindungan',
                'nama' => 'Perlindungan Pribadi & Sinar UV',
                'sifat' => 'per_orang',
                'kelompok_per_unit' => 1,
                'ikon' => '🕶️',
                'deskripsi' => 'Sunscreen reef-safe SPF 50, topi rimba/pantai/anak, kacamata hitam UV, dan lotion anti-serangga untuk area terbuka dan hutan.',
            ],
            [
                'kode' => 'foto',
                'nama' => 'Peralatan Dokumentasi & Kamera',
                'sifat' => 'per_kelompok',
                'kelompok_per_unit' => 4,
                'ikon' => '📷',
                'deskripsi' => 'Action camera waterproof, gimbal stabilizer, tripod fleksibel, dan kamera untuk dokumentasi alam, satwa, budaya, maupun galeri seni.',
            ],
            [
                'kode' => 'anak',
                'nama' => 'Perlengkapan Bayi & Anak',
                'sifat' => 'per_orang',
                'kelompok_per_unit' => 1,
                'ikon' => '👶',
                'deskripsi' => 'Stroller lipat kabin, carrier hiking bayi, dan pelampung anak untuk wisata keluarga, taman satwa, maupun pantai.',
            ],
            [
                'kode' => 'wellness_yoga',
                'nama' => 'Perlengkapan Yoga, Spiritual & Relaksasi',
                'sifat' => 'per_orang',
                'kelompok_per_unit' => 1,
                'ikon' => '🧘',
                'deskripsi' => 'Matras yoga lipat, pakaian yoga elastis, dan perlengkapan pendukung meditasi, retret wellness, serta prosesi melukat.',
            ],
            [
                'kode' => 'seni_belanja',
                'nama' => 'Perlengkapan Seni, Belanja & Kuliner',
                'sifat' => 'per_kelompok',
                'kelompok_per_unit' => 2,
                'ikon' => '🛍️',
                'deskripsi' => 'Tote bag ramah lingkungan, kipas lipat portable, dan buku saku untuk pasar seni, workshop kerajinan, galeri, museum, dan wisata kuliner.',
            ],
            [
                'kode' => 'umum',
                'nama' => 'Perlengkapan Umum Perjalanan',
                'sifat' => 'per_kelompok',
                'kelompok_per_unit' => 3,
                'ikon' => '☂️',
                'deskripsi' => 'Payung lipat tahan angin, power bank, dan tas daypack lipat serbaguna untuk seluruh jenis perjalanan di Gianyar.',
            ],
        ];
    }

    /**
     * Pastikan seluruh kategori permanen tersedia di database secara idempoten.
     */
    public static function ensurePermanentCategories(): void
    {
        foreach (self::permanentDefinitions() as $definition) {
            self::updateOrCreate(
                ['kode' => $definition['kode']],
                [
                    'nama' => $definition['nama'],
                    'sifat' => $definition['sifat'],
                    'kelompok_per_unit' => $definition['kelompok_per_unit'],
                    'ikon' => $definition['ikon'],
                    'deskripsi' => $definition['deskripsi'],
                ]
            );
        }
    }
}
