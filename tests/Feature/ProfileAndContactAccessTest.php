<?php

namespace Tests\Feature;

use App\Models\GearCategory;
use App\Models\Mitra;
use App\Models\Pesanan;
use App\Models\PesananGuide;
use App\Models\PesananItem;
use App\Models\TourGuide;
use App\Models\TravelGear;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileAndContactAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_open_profile_page(): void
    {
        $this->get(route('profile.edit'))->assertRedirect(route('login'));
    }

    public function test_user_can_update_profile_and_phone_is_normalized(): void
    {
        $user = User::factory()->create([
            'role' => 'user',
            'status' => 'active',
            'no_hp' => '081200000000',
        ]);

        $response = $this->actingAs($user)->put(route('profile.update'), [
            'nama' => '  Wayan Tester  ',
            'no_hp' => '0812-3456-7890',
        ]);

        $response->assertRedirect(route('profile.edit'));
        $response->assertSessionHas('success');

        $user->refresh();

        $this->assertSame('Wayan Tester', $user->nama);
        $this->assertSame('081234567890', $user->no_hp);
        $this->assertSame('6281234567890', $user->whatsappNumber());
        $this->assertSame('https://wa.me/6281234567890', $user->whatsappUrl());
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $user->id,
            'aksi' => 'update_profile',
            'target_type' => 'User',
            'target_id' => $user->id,
        ]);
    }

    public function test_profile_rejects_invalid_phone_number(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->put(route('profile.update'), [
                'nama' => 'Wayan Tester',
                'no_hp' => 'bukan-nomor',
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrors('no_hp');
    }

    public function test_user_can_change_password_with_current_password(): void
    {
        $user = User::factory()->create([
            'role' => 'user',
            'status' => 'active',
            'password' => Hash::make('password-lama'),
        ]);

        $this->actingAs($user)
            ->put(route('profile.password'), [
                'current_password' => 'password-lama',
                'password' => 'password-baru-123',
                'password_confirmation' => 'password-baru-123',
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('success');

        $this->assertTrue(Hash::check('password-baru-123', $user->fresh()->password));
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $user->id,
            'aksi' => 'update_password',
        ]);
    }

    public function test_password_change_rejects_wrong_current_password(): void
    {
        $user = User::factory()->create([
            'role' => 'user',
            'status' => 'active',
            'password' => Hash::make('password-lama'),
        ]);

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->put(route('profile.password'), [
                'current_password' => 'salah',
                'password' => 'password-baru-123',
                'password_confirmation' => 'password-baru-123',
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('password-lama', $user->fresh()->password));
    }

    public function test_tourist_cannot_see_guide_contact_before_guide_accepts(): void
    {
        [$guideUser, $guide] = $this->makeGuide('081111111111');
        $tourist = $this->makeTourist('082222222222');
        $pesanan = $this->makePesanan($tourist, 'belum_bayar');

        PesananGuide::create([
            'pesanan_id' => $pesanan->id,
            'guide_id' => $guide->id,
            'tanggal_mulai' => Carbon::tomorrow()->toDateString(),
            'tanggal_selesai' => Carbon::tomorrow()->toDateString(),
            'tarif_snapshot' => 300000,
            'status' => 'menunggu_konfirmasi_guide',
        ]);

        $this->actingAs($tourist)
            ->get(route('pesanan.show', $pesanan))
            ->assertOk()
            ->assertDontSee('081111111111')
            ->assertDontSee('wa.me/6281111111111')
            ->assertSee('Kontak guide dibuka setelah guide menerima pesanan Anda.');
    }

    public function test_tourist_sees_guide_contact_after_guide_accepts(): void
    {
        [$guideUser, $guide] = $this->makeGuide('081111111111');
        $tourist = $this->makeTourist('082222222222');
        $pesanan = $this->makePesanan($tourist, 'belum_bayar');

        PesananGuide::create([
            'pesanan_id' => $pesanan->id,
            'guide_id' => $guide->id,
            'tanggal_mulai' => Carbon::tomorrow()->toDateString(),
            'tanggal_selesai' => Carbon::tomorrow()->toDateString(),
            'tarif_snapshot' => 300000,
            'status' => 'dikonfirmasi_guide',
        ]);

        $this->actingAs($tourist)
            ->get(route('pesanan.show', $pesanan))
            ->assertOk()
            ->assertSee('081111111111')
            ->assertSee('https://wa.me/6281111111111');
    }

    public function test_rejected_guide_contact_stays_hidden_even_when_order_is_lunas(): void
    {
        [, $guide] = $this->makeGuide('081111111111');
        $tourist = $this->makeTourist('082222222222');
        $pesanan = $this->makePesanan($tourist, 'lunas');

        PesananGuide::create([
            'pesanan_id' => $pesanan->id,
            'guide_id' => $guide->id,
            'tanggal_mulai' => Carbon::tomorrow()->toDateString(),
            'tanggal_selesai' => Carbon::tomorrow()->toDateString(),
            'tarif_snapshot' => 300000,
            'status' => 'ditolak',
        ]);

        $this->actingAs($tourist)
            ->get(route('pesanan.show', $pesanan))
            ->assertOk()
            ->assertDontSee('081111111111');
    }

    public function test_tourist_sees_mitra_contact_only_after_payment_is_lunas(): void
    {
        [$mitraUser, $mitra] = $this->makeMitra('083333333333');
        $tourist = $this->makeTourist('082222222222');
        $pesanan = $this->makePesanan($tourist, 'belum_bayar');
        $this->makeGearOrder($pesanan, $mitra);

        $this->actingAs($tourist)
            ->get(route('pesanan.show', $pesanan))
            ->assertOk()
            ->assertDontSee('083333333333');

        $pesanan->update([
            'status_pembayaran' => 'lunas',
            'status_pesanan' => 'terkonfirmasi',
            'paid_at' => now(),
        ]);

        $this->actingAs($tourist)
            ->get(route('pesanan.show', $pesanan->fresh()))
            ->assertOk()
            ->assertSee('083333333333')
            ->assertSee('https://wa.me/6283333333333');
    }

    public function test_guide_booking_hides_tourist_phone_until_accepted(): void
    {
        [$guideUser, $guide] = $this->makeGuide('081111111111');
        $tourist = $this->makeTourist('082222222222');
        $pesanan = $this->makePesanan($tourist, 'belum_bayar');

        $booking = PesananGuide::create([
            'pesanan_id' => $pesanan->id,
            'guide_id' => $guide->id,
            'tanggal_mulai' => Carbon::tomorrow()->toDateString(),
            'tanggal_selesai' => Carbon::tomorrow()->toDateString(),
            'tarif_snapshot' => 300000,
            'status' => 'menunggu_konfirmasi_guide',
        ]);

        $this->actingAs($guideUser)
            ->get(route('guide.bookings'))
            ->assertOk()
            ->assertDontSee('082222222222')
            ->assertSee('Kontak dibuka setelah Anda menerima pesanan.');

        $booking->update(['status' => 'dikonfirmasi_guide', 'responded_at' => now()]);

        $this->actingAs($guideUser)
            ->get(route('guide.bookings'))
            ->assertOk()
            ->assertSee('082222222222')
            ->assertSee('https://wa.me/6282222222222');
    }

    public function test_mitra_order_hides_tourist_phone_until_paid(): void
    {
        [$mitraUser, $mitra] = $this->makeMitra('083333333333');
        $tourist = $this->makeTourist('082222222222');
        $pesanan = $this->makePesanan($tourist, 'belum_bayar');
        $item = $this->makeGearOrder($pesanan, $mitra);

        $this->actingAs($mitraUser)
            ->get(route('mitra.orders'))
            ->assertOk()
            ->assertDontSee('082222222222')
            ->assertSee('Kontak dibuka setelah pembayaran lunas.');

        $pesanan->update([
            'status_pembayaran' => 'lunas',
            'status_pesanan' => 'terkonfirmasi',
            'paid_at' => now(),
        ]);
        $item->update(['status' => 'dikonfirmasi_mitra']);

        $this->actingAs($mitraUser)
            ->get(route('mitra.orders'))
            ->assertOk()
            ->assertSee('082222222222')
            ->assertSee('https://wa.me/6282222222222');
    }

    /**
     * @return array{0: User, 1: TourGuide}
     */
    private function makeGuide(string $phone): array
    {
        $user = User::factory()->create([
            'role' => 'tour_guide',
            'status' => 'active',
            'no_hp' => $phone,
        ]);

        $guide = TourGuide::create([
            'user_id' => $user->id,
            'bahasa' => ['ID'],
            'spesialisasi' => ['alam'],
            'area_layanan' => 'Ubud',
            'tarif_per_hari' => 300000,
            'status_verifikasi' => 'approved',
        ]);

        return [$user, $guide];
    }

    /**
     * @return array{0: User, 1: Mitra}
     */
    private function makeMitra(string $phone): array
    {
        $user = User::factory()->create([
            'role' => 'mitra',
            'status' => 'active',
            'no_hp' => $phone,
        ]);

        $mitra = Mitra::create([
            'user_id' => $user->id,
            'nama_usaha' => 'Gianyar Gear Rental',
            'alamat' => 'Jl. Raya Ubud No. 10',
            'kecamatan' => 'Ubud',
            'metode_serah' => 'ambil_di_tempat',
            'status_verifikasi' => 'approved',
        ]);

        return [$user, $mitra];
    }

    private function makeTourist(string $phone): User
    {
        return User::factory()->create([
            'role' => 'user',
            'status' => 'active',
            'no_hp' => $phone,
        ]);
    }

    private function makePesanan(User $tourist, string $statusPembayaran): Pesanan
    {
        return Pesanan::create([
            'user_id' => $tourist->id,
            'tgl_pesan' => Carbon::today(),
            'total_bayar' => 100000,
            'status_pembayaran' => $statusPembayaran,
            'status_pesanan' => $statusPembayaran === 'lunas' ? 'terkonfirmasi' : 'menunggu_pembayaran',
        ]);
    }

    private function makeGearOrder(Pesanan $pesanan, Mitra $mitra): PesananItem
    {
        $category = GearCategory::create([
            'kode' => 'tas-punggung',
            'nama' => 'Tas Punggung',
            'sifat' => 'per_orang',
            'kelompok_per_unit' => 1,
        ]);

        $gear = TravelGear::create([
            'mitra_id' => $mitra->id,
            'gear_category_id' => $category->id,
            'nama_barang' => 'Tas Trekking',
            'tipe' => 'sewa',
            'harga' => 50000,
            'deposit' => 0,
            'stok_total' => 10,
            'tags_aktivitas' => ['trekking'],
            'is_active' => true,
        ]);

        return PesananItem::create([
            'pesanan_id' => $pesanan->id,
            'gear_id' => $gear->id,
            'mitra_id' => $mitra->id,
            'qty' => 1,
            'harga_snapshot' => 50000,
            'deposit_snapshot' => 0,
            'subtotal' => 50000,
            'deposit_total' => 0,
            'jumlah_hari' => 1,
            'durasi_hari' => 1,
            'metode_serah' => 'ambil_di_tempat',
            'status' => 'menunggu_konfirmasi_mitra',
        ]);
    }
}
