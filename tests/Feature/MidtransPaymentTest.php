<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\GuideAvailability;
use App\Models\MidtransNotification;
use App\Models\MidtransOrder;
use App\Models\Notification;
use App\Models\Pesanan;
use App\Models\TourGuide;
use App\Models\User;
use App\Services\Payment\PesananPricingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MidtransPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'midtrans.enabled' => true,
            'midtrans.client_key' => 'SB-Mid-client-test',
            'midtrans.server_key' => 'test-server-key',
            'midtrans.is_production' => false,
            'midtrans.snap_api_url' => 'https://app.sandbox.midtrans.com/snap/v1/transactions',
            'midtrans.snap_js_url' => 'https://app.sandbox.midtrans.com/snap/snap.js',
            'midtrans.status_api_url' => 'https://api.sandbox.midtrans.com/v2',
            'midtrans.expiry_hours' => 24,
            'midtrans.log_channel' => 'stack',
        ]);
    }

    public function test_checkout_recalculates_total_from_database(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        $guide = $this->makeGuide(300000);

        $start = Carbon::today();
        foreach ([0, 1] as $offset) {
            GuideAvailability::create([
                'guide_id' => $guide->id,
                'tanggal' => $start->copy()->addDays($offset)->toDateString(),
                'status' => 'tersedia',
            ]);
        }

        $itinerary = [
            'durasi' => 2,
            'jumlah_orang' => 2,
            'kategori' => ['alam'],
            'tipe_traveler' => 'couple',
            'tingkat_fisik' => 'sedang',
            'jadwal' => [],
        ];

        $response = $this->actingAs($user)
            ->withSession([
                'itinerary' => $itinerary,
                'preferensi' => ['tgl_berangkat' => $start->toDateString()],
                'selected_guide' => $guide->id,
                'selected_gears' => [],
                'is_bundle' => false,
            ])
            ->post(route('pesanan.store'), ['total_bayar' => 1]);

        $response->assertRedirect();

        $pesanan = Pesanan::latest('id')->firstOrFail();

        $this->assertSame(600000, $pesanan->total_bayar);
        $this->assertSame('belum_bayar', $pesanan->status_pembayaran);
        $this->assertSame('menunggu_pembayaran', $pesanan->status_pesanan);
    }

    public function test_pricing_service_uses_server_side_rates(): void
    {
        $guide = $this->makeGuide(250000);

        $pricing = app(PesananPricingService::class)->calculate(
            ['durasi' => 3],
            $guide->id,
            [],
            false,
        );

        $this->assertSame(750000, $pricing['total']);
        $this->assertSame(750000, $pricing['guide_cost']);
    }

    public function test_snap_endpoint_rejects_another_users_order(): void
    {
        $owner = User::factory()->create(['role' => 'user', 'status' => 'active']);
        $other = User::factory()->create(['role' => 'user', 'status' => 'active']);
        [$pesanan] = $this->makePesanan($owner);

        $this->actingAs($other)
            ->postJson(route('pesanan.snap', $pesanan))
            ->assertForbidden();
    }

    public function test_snap_endpoint_creates_token_with_http_fake(): void
    {
        Http::fake([
            'https://app.sandbox.midtrans.com/*' => Http::response([
                'token' => 'snap-token-test',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-test',
            ], 201),
        ]);

        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        [$pesanan] = $this->makePesanan($user, withMidtransOrder: false);

        $response = $this->actingAs($user)->postJson(route('pesanan.snap', $pesanan));

        $response->assertOk()
            ->assertJson(['token' => 'snap-token-test'])
            ->assertJsonStructure(['token', 'order_id']);

        $this->assertDatabaseHas('midtrans_orders', [
            'pesanan_id' => $pesanan->id,
            'snap_token' => 'snap-token-test',
        ]);

        $this->assertSame('snap-token-test', $pesanan->fresh()->snap_token);
    }

    public function test_finish_route_syncs_status_when_webhook_is_missing(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        [$pesanan, $order] = $this->makePesanan($user);

        Http::fake([
            'https://api.sandbox.midtrans.com/*' => Http::response($this->statusPayload($order), 200),
        ]);

        $response = $this->actingAs($user)->get(route('pesanan.finish', [
            'order_id' => $order->order_id,
        ]));

        $response->assertRedirect(route('pesanan.show', $pesanan).'#e-tiket');

        $pesanan->refresh();

        $this->assertSame('lunas', $pesanan->status_pembayaran);
        $this->assertNotNull($pesanan->kode_tiket);
        $this->assertSame(1, MidtransNotification::count());
        Http::assertSent(fn ($request): bool => str_contains($request->url(), '/'.$order->order_id.'/status'));
    }

    public function test_order_list_syncs_pending_midtrans_status(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        [$pesanan, $order] = $this->makePesanan($user);

        Http::fake([
            'https://api.sandbox.midtrans.com/*' => Http::response($this->statusPayload($order), 200),
        ]);

        $this->actingAs($user)->get(route('pesanan.index'))->assertOk();

        $this->assertSame('lunas', $pesanan->fresh()->status_pembayaran);
    }

    public function test_order_detail_syncs_pending_midtrans_status(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        [$pesanan, $order] = $this->makePesanan($user);

        Http::fake([
            'https://api.sandbox.midtrans.com/*' => Http::response($this->statusPayload($order), 200),
        ]);

        $this->actingAs($user)->get(route('pesanan.show', $pesanan))->assertOk();

        $this->assertSame('lunas', $pesanan->fresh()->status_pembayaran);
    }

    public function test_manual_status_check_settles_pending_order(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        [$pesanan, $order] = $this->makePesanan($user);

        Http::fake([
            'https://api.sandbox.midtrans.com/*' => Http::response($this->statusPayload($order), 200),
        ]);

        $response = $this->actingAs($user)->post(route('pesanan.sync', $pesanan));

        $response->assertRedirect(route('pesanan.show', $pesanan).'#e-tiket');
        $this->assertSame('lunas', $pesanan->fresh()->status_pembayaran);
    }

    public function test_finish_route_rejects_another_users_order(): void
    {
        $owner = User::factory()->create(['role' => 'user', 'status' => 'active']);
        $other = User::factory()->create(['role' => 'user', 'status' => 'active']);
        [, $order] = $this->makePesanan($owner);

        Http::fake();

        $this->actingAs($other)
            ->get(route('pesanan.finish', ['order_id' => $order->order_id]))
            ->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_bayar_page_renders_snap_url_from_config(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        [$pesanan] = $this->makePesanan($user);

        $response = $this->actingAs($user)->get(route('pesanan.bayar', $pesanan));

        $response->assertOk();
        $response->assertSee('https://app.sandbox.midtrans.com/snap/snap.js', false);
        $response->assertSee('SB-Mid-client-test', false);
    }

    public function test_webhook_rejects_invalid_signature(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        [$pesanan, $order] = $this->makePesanan($user);

        $payload = $this->settlementPayload($order);
        $payload['signature_key'] = str_repeat('0', 128);

        $this->postJson(route('midtrans.notification'), $payload)->assertForbidden();

        $this->assertSame('belum_bayar', $pesanan->fresh()->status_pembayaran);
        $this->assertSame(0, MidtransNotification::count());
    }

    public function test_webhook_ignores_amount_mismatch(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        [$pesanan, $order] = $this->makePesanan($user);

        $payload = $this->settlementPayload($order);
        $payload['gross_amount'] = '1.00';
        $payload = $this->sign($payload);

        $this->postJson(route('midtrans.notification'), $payload)->assertOk();

        $this->assertSame('belum_bayar', $pesanan->fresh()->status_pembayaran);
        $this->assertSame(0, MidtransNotification::count());
    }

    public function test_webhook_settles_order_and_is_idempotent(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        [$pesanan, $order] = $this->makePesanan($user);

        $payload = $this->settlementPayload($order);

        $this->postJson(route('midtrans.notification'), $payload)->assertOk();
        $this->postJson(route('midtrans.notification'), $payload)->assertOk();

        $pesanan->refresh();

        $this->assertSame('lunas', $pesanan->status_pembayaran);
        $this->assertSame('terkonfirmasi', $pesanan->status_pesanan);
        $this->assertNotNull($pesanan->kode_tiket);
        $this->assertNotNull($pesanan->paid_at);

        $this->assertSame(1, MidtransNotification::count());
        $this->assertSame(1, Notification::where('tipe', 'pembayaran')->count());
        $this->assertSame(1, AuditLog::where('aksi', 'payment_settled')->count());
    }

    public function test_snap_endpoint_reuses_active_order(): void
    {
        Http::fake([
            'https://app.sandbox.midtrans.com/*' => Http::response([
                'token' => 'snap-token-reuse',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-reuse',
            ], 201),
        ]);

        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        [$pesanan] = $this->makePesanan($user, withMidtransOrder: false);

        $this->actingAs($user)->postJson(route('pesanan.snap', $pesanan))->assertOk();
        $this->actingAs($user)->postJson(route('pesanan.snap', $pesanan))->assertOk();

        $this->assertSame(1, MidtransOrder::where('pesanan_id', $pesanan->id)->count());
        Http::assertSentCount(1);
    }

    public function test_webhook_settles_accepted_capture_after_challenge(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        [$pesanan, $order] = $this->makePesanan($user);

        $challenge = $this->sign([
            'order_id' => $order->order_id,
            'status_code' => '200',
            'gross_amount' => '150000.00',
            'transaction_status' => 'capture',
            'transaction_id' => 'tx-card',
            'payment_type' => 'credit_card',
            'fraud_status' => 'challenge',
        ]);

        $this->postJson(route('midtrans.notification'), $challenge)->assertOk();
        $this->assertSame('belum_bayar', $pesanan->fresh()->status_pembayaran);

        $accepted = $this->sign([
            'order_id' => $order->order_id,
            'status_code' => '200',
            'gross_amount' => '150000.00',
            'transaction_status' => 'capture',
            'transaction_id' => 'tx-card',
            'payment_type' => 'credit_card',
            'fraud_status' => 'accept',
        ]);

        $this->assertSame($challenge['signature_key'], $accepted['signature_key']);

        $this->postJson(route('midtrans.notification'), $accepted)->assertOk();

        $this->assertSame('lunas', $pesanan->fresh()->status_pembayaran);
        $this->assertSame(2, MidtransNotification::count());
    }

    public function test_webhook_processes_refund_after_settlement(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        [$pesanan, $order] = $this->makePesanan($user);

        $settlement = $this->settlementPayload($order);
        $this->postJson(route('midtrans.notification'), $settlement)->assertOk();

        // Signature Midtrans hanya memakai order_id + status_code + gross_amount,
        // jadi refund untuk order yang sama menghasilkan signature identik.
        $refund = $this->sign([
            'order_id' => $order->order_id,
            'status_code' => '200',
            'gross_amount' => '150000.00',
            'transaction_status' => 'refund',
            'transaction_id' => 'tx-settlement',
            'payment_type' => 'bank_transfer',
        ]);

        $this->assertSame($settlement['signature_key'], $refund['signature_key']);

        $this->postJson(route('midtrans.notification'), $refund)->assertOk();

        $pesanan->refresh();

        $this->assertSame('refund', $pesanan->status_pembayaran);
        $this->assertSame(2, MidtransNotification::count());
        $this->assertSame(1, AuditLog::where('aksi', 'payment_refunded')->count());
    }

    public function test_webhook_marks_expired_order_as_failed(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        [$pesanan, $order] = $this->makePesanan($user);

        $payload = [
            'order_id' => $order->order_id,
            'status_code' => '407',
            'gross_amount' => '150000.00',
            'transaction_status' => 'expire',
            'transaction_id' => 'tx-expire',
        ];
        $payload = $this->sign($payload);

        $this->postJson(route('midtrans.notification'), $payload)->assertOk();

        $pesanan->refresh();

        $this->assertSame('ditolak', $pesanan->status_pembayaran);
        $this->assertSame('dibatalkan', $pesanan->status_pesanan);
    }

    public function test_late_pending_notification_does_not_regress_settled_order(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        [$pesanan, $order] = $this->makePesanan($user);

        $this->postJson(route('midtrans.notification'), $this->settlementPayload($order))->assertOk();

        $latePending = $this->sign([
            'order_id' => $order->order_id,
            'status_code' => '201',
            'gross_amount' => '150000.00',
            'transaction_status' => 'pending',
            'transaction_id' => 'tx-settlement',
            'payment_type' => 'bank_transfer',
        ]);

        $this->postJson(route('midtrans.notification'), $latePending)->assertOk();

        $this->assertSame('lunas', $pesanan->fresh()->status_pembayaran);
        $this->assertSame('settlement', $order->fresh()->status);
        $this->assertSame(2, MidtransNotification::count());
        $this->assertSame(1, AuditLog::where('aksi', 'midtrans_notification_stale')->count());
        $this->assertSame(1, Notification::where('tipe', 'pembayaran')->count());
    }

    public function test_scheduler_expires_unpaid_midtrans_order(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        [$pesanan] = $this->makePesanan($user, expiresAt: Carbon::now()->subMinute());

        $this->artisan('bookings:process-expirations')->assertExitCode(0);

        $pesanan->refresh();

        $this->assertSame('ditolak', $pesanan->status_pembayaran);
        $this->assertSame('dibatalkan', $pesanan->status_pesanan);
    }

    /**
     * @return array{0: Pesanan, 1: MidtransOrder|null}
     */
    private function makePesanan(
        User $user,
        ?Carbon $expiresAt = null,
        bool $withMidtransOrder = true,
    ): array {
        $pesanan = Pesanan::create([
            'user_id' => $user->id,
            'tgl_pesan' => Carbon::today(),
            'total_bayar' => 150000,
            'status_pembayaran' => 'belum_bayar',
            'status_pesanan' => 'menunggu_pembayaran',
            'expires_at' => $expiresAt ?? Carbon::now()->addHours(24),
        ]);

        if (! $withMidtransOrder) {
            return [$pesanan, null];
        }

        $order = MidtransOrder::create([
            'pesanan_id' => $pesanan->id,
            'order_id' => 'GNY-'.$pesanan->id.'-TEST',
            'snap_token' => 'snap-token',
            'status' => 'pending',
            'expires_at' => Carbon::now()->addHours(24),
        ]);

        return [$pesanan, $order];
    }

    private function makeGuide(int $tarifPerHari): TourGuide
    {
        $user = User::factory()->create(['role' => 'tour_guide', 'status' => 'active']);

        return TourGuide::create([
            'user_id' => $user->id,
            'bahasa' => ['ID'],
            'spesialisasi' => ['alam'],
            'area_layanan' => 'Ubud',
            'tarif_per_hari' => $tarifPerHari,
            'status_verifikasi' => 'approved',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function statusPayload(MidtransOrder $order, string $transactionStatus = 'settlement'): array
    {
        return [
            'order_id' => $order->order_id,
            'status_code' => '200',
            'gross_amount' => '150000.00',
            'transaction_status' => $transactionStatus,
            'transaction_id' => 'tx-status-check',
            'payment_type' => 'qris',
            'fraud_status' => 'accept',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function settlementPayload(MidtransOrder $order): array
    {
        return $this->sign([
            'order_id' => $order->order_id,
            'status_code' => '200',
            'gross_amount' => '150000.00',
            'transaction_status' => 'settlement',
            'transaction_id' => 'tx-settlement',
            'payment_type' => 'bank_transfer',
            'fraud_status' => 'accept',
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function sign(array $payload): array
    {
        $payload['signature_key'] = hash(
            'sha512',
            $payload['order_id'].$payload['status_code'].$payload['gross_amount'].config('midtrans.server_key')
        );

        return $payload;
    }
}
