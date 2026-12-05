<?php

namespace Database\Seeders;

use App\Models\GuideAvailability;
use App\Models\Mitra;
use App\Models\TourGuide;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed data inti aplikasi untuk demo & bimbingan:
     * 1. Akun demo tiap role (Admin, Guide + profil dasar, Mitra + profil dasar, Wisatawan)
     * 2. Data master Destinasi Kabupaten Gianyar
     *
     * Tidak men-seed data transaksional/dummy (gears, gear_categories, itineraries, pesanans).
     */
    public function run(): void
    {
        $password = Hash::make('password123');

        // 1. Akun Demo Super Admin
        $admin = User::updateOrCreate(
            ['email' => 'admin@gianyarplanner.test'],
            [
                'name' => 'Super Admin Gianyar',
                'nama' => 'Super Admin Gianyar',
                'no_hp' => '081234567890',
                'password' => $password,
                'role' => 'super_admin',
                'status' => 'active',
                'email_verified_at' => now(),
            ]
        );

        // 2. Akun Demo Wisatawan
        User::updateOrCreate(
            ['email' => 'wisatawan@gianyarplanner.test'],
            [
                'name' => 'Budi Santoso (Wisatawan)',
                'nama' => 'Budi Santoso (Wisatawan)',
                'no_hp' => '081298760001',
                'password' => $password,
                'role' => 'user',
                'status' => 'active',
                'email_verified_at' => now(),
            ]
        );

        // 3. Akun Demo Tour Guide + 1 profil dasar agar dashboard guide & matching langsung siap
        $guideUser = User::updateOrCreate(
            ['email' => 'guide@gianyarplanner.test'],
            [
                'name' => 'I Wayan Sudarma, S.Par',
                'nama' => 'I Wayan Sudarma, S.Par',
                'no_hp' => '081238001001',
                'password' => $password,
                'role' => 'tour_guide',
                'status' => 'active',
                'email_verified_at' => now(),
            ]
        );

        $guide = TourGuide::updateOrCreate(
            ['user_id' => $guideUser->id],
            [
                'bio' => 'Pemandu wisata resmi HPI Kabupaten Gianyar. Berpengalaman memandu rute alam, budaya, dan pura di Ubud & sekitarnya.',
                'bahasa' => ['ID', 'EN'],
                'spesialisasi' => ['air_terjun', 'sawah', 'pura_candi', 'bukit_trekking'],
                'area_layanan' => 'Ubud',
                'tarif_per_hari' => 450000,
                'max_peserta' => 8,
                'pengalaman_tahun' => 6,
                'nomor_lisensi' => 'HPI-GY-2020-001',
                'rating_avg' => 4.90,
                'jumlah_ulasan' => 12,
                'jumlah_job_selesai' => 15,
                'acceptance_rate' => 98.00,
                'status_verifikasi' => 'approved',
                'verified_by' => $admin->id,
                'verified_at' => now(),
            ]
        );

        $today = Carbon::today();
        for ($d = 0; $d < 30; $d++) {
            GuideAvailability::updateOrCreate(
                [
                    'guide_id' => $guide->id,
                    'tanggal' => $today->copy()->addDays($d)->toDateString(),
                ],
                [
                    'status' => 'tersedia',
                    'booking_ref' => null,
                ]
            );
        }

        // 4. Akun Demo Mitra Gear + 1 profil dasar agar dashboard mitra tidak 404
        $mitraUser = User::updateOrCreate(
            ['email' => 'mitra@gianyarplanner.test'],
            [
                'name' => 'Gianyar Adventure Gear',
                'nama' => 'Gianyar Adventure Gear',
                'no_hp' => '081239001001',
                'password' => $password,
                'role' => 'mitra',
                'status' => 'active',
                'email_verified_at' => now(),
            ]
        );

        Mitra::updateOrCreate(
            ['user_id' => $mitraUser->id],
            [
                'nama_usaha' => 'Gianyar Adventure Gear',
                'alamat' => 'Jl. Raya Pengosekan No. 45, Ubud, Gianyar',
                'kecamatan' => 'Ubud',
                'lat' => -8.5192,
                'lng' => 115.2635,
                'deskripsi' => 'Penyedia perlengkapan wisata dan trekking wilayah Gianyar.',
                'jam_operasional' => '07:00 - 21:00 WITA',
                'metode_serah' => 'ambil_di_tempat',
                'status_verifikasi' => 'approved',
                'verified_by' => $admin->id,
                'verified_at' => now(),
                'rating_avg' => 4.90,
            ]
        );

        // 5. Data Master Destinasi & Kategori Gear Permanen Kabupaten Gianyar
        $this->call([
            DestinasiSeeder::class,
            GearCategorySeeder::class,
        ]);
    }
}
