<?php

namespace Tests\Feature;

use App\Models\Notification as NotificationModel;
use App\Models\Pesanan;
use App\Models\PesananGuide;
use App\Models\TourGuide;
use App\Models\User;
use App\Notifications\PemberitahuanMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Tests\TestCase;

class EmailNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_notification_sends_email_to_its_owner(): void
    {
        NotificationFacade::fake();

        $guideUser = User::factory()->create([
            'role' => 'tour_guide',
            'status' => 'active',
            'nama' => 'Guide Wayan',
        ]);

        NotificationModel::create([
            'user_id' => $guideUser->id,
            'tipe' => 'booking_guide',
            'judul' => 'Pesanan Baru Masuk',
            'isi' => 'Ada wisatawan yang memesan jasa tour guide Anda.',
        ]);

        NotificationFacade::assertSentTo(
            $guideUser,
            PemberitahuanMail::class,
            function (PemberitahuanMail $mail) use ($guideUser) {
                return $mail->judul === 'Pesanan Baru Masuk'
                    && $mail->url === route('guide.dashboard')
                    && $mail->toMail($guideUser)->subject === 'Pesanan Baru Masuk — Gianyar Planner';
            },
        );
    }

    public function test_inactive_account_is_directed_to_application_status_page(): void
    {
        NotificationFacade::fake();

        $pendingUser = User::factory()->create([
            'role' => 'tour_guide',
            'status' => 'pending',
        ]);

        NotificationModel::create([
            'user_id' => $pendingUser->id,
            'tipe' => 'verifikasi_akun',
            'judul' => 'Pengajuan Diterima',
            'isi' => 'Pengajuan Anda sedang ditinjau admin.',
        ]);

        NotificationFacade::assertSentTo(
            $pendingUser,
            PemberitahuanMail::class,
            fn (PemberitahuanMail $mail) => $mail->url === route('status.pengajuan'),
        );
    }

    public function test_admin_approving_a_guide_sends_an_email(): void
    {
        NotificationFacade::fake();

        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        $guideUser = User::factory()->create(['role' => 'tour_guide', 'status' => 'pending']);
        $guide = TourGuide::create([
            'user_id' => $guideUser->id,
            'bahasa' => ['ID'],
            'spesialisasi' => ['alam'],
            'area_layanan' => 'Ubud',
            'tarif_per_hari' => 300000,
            'status_verifikasi' => 'pending',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.guides.verify', $guide->id), ['action' => 'approve'])
            ->assertRedirect();

        NotificationFacade::assertSentTo(
            $guideUser,
            PemberitahuanMail::class,
            fn (PemberitahuanMail $mail) => $mail->judul === 'Pengajuan Tour Guide Disetujui!'
                && $mail->url === route('guide.dashboard'),
        );
    }

    public function test_guide_accepting_a_booking_sends_an_email_to_the_tourist(): void
    {
        NotificationFacade::fake();

        $guideUser = User::factory()->create([
            'role' => 'tour_guide',
            'status' => 'active',
            'nama' => 'Guide Wayan',
        ]);
        $guide = TourGuide::create([
            'user_id' => $guideUser->id,
            'bahasa' => ['ID'],
            'spesialisasi' => ['alam'],
            'area_layanan' => 'Ubud',
            'tarif_per_hari' => 300000,
            'status_verifikasi' => 'approved',
        ]);

        $tourist = User::factory()->create(['role' => 'user', 'status' => 'active']);

        $pesanan = Pesanan::create([
            'user_id' => $tourist->id,
            'tgl_pesan' => Carbon::today(),
            'total_bayar' => 300000,
            'status_pembayaran' => 'belum_bayar',
            'status_pesanan' => 'menunggu_konfirmasi',
        ]);

        $booking = PesananGuide::create([
            'pesanan_id' => $pesanan->id,
            'guide_id' => $guide->id,
            'tanggal_mulai' => Carbon::tomorrow()->toDateString(),
            'tanggal_selesai' => Carbon::tomorrow()->toDateString(),
            'tarif_snapshot' => 300000,
            'status' => 'menunggu_konfirmasi_guide',
        ]);

        $this->actingAs($guideUser)
            ->post(route('guide.bookings.respond', $booking->id), ['action' => 'terima'])
            ->assertRedirect();

        NotificationFacade::assertSentTo(
            $tourist,
            PemberitahuanMail::class,
            fn (PemberitahuanMail $mail) => $mail->judul === 'Tour Guide Menerima Pesanan Anda!'
                && $mail->url === route('pesanan.index'),
        );
    }

    public function test_email_body_contains_notification_text_and_action(): void
    {
        $user = User::factory()->create(['nama' => 'Wayan Wisatawan']);

        $mail = (new PemberitahuanMail(
            judul: 'Pembayaran Berhasil',
            isi: 'Pesanan Anda sudah lunas.',
            url: route('pesanan.index'),
        ))->toMail($user);

        $this->assertSame('Pembayaran Berhasil — Gianyar Planner', $mail->subject);
        $this->assertSame('Halo, Wayan Wisatawan!', $mail->greeting);
        $this->assertContains('Pembayaran Berhasil', $mail->introLines);
        $this->assertContains('Pesanan Anda sudah lunas.', $mail->introLines);
        $this->assertSame('Buka Gianyar Planner', $mail->actionText);
        $this->assertSame(route('pesanan.index'), $mail->actionUrl);
    }
}
