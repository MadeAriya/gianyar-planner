<?php

namespace Tests\Feature;

use App\Models\Destinasi;
use App\Models\GearCategory;
use App\Models\GearReservation;
use App\Models\GuideAvailability;
use App\Models\Itinerary;
use App\Models\ItineraryExclusion;
use App\Models\ItineraryItem;
use App\Models\ItineraryRevision;
use App\Models\MidtransNotification;
use App\Models\Mitra;
use App\Models\Pesanan;
use App\Models\PesananGuide;
use App\Models\PesananItem;
use App\Models\TourGuide;
use App\Models\TravelGear;
use App\Models\User;
use App\Services\ItineraryEditService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ComprehensiveEndToEndQaTest extends TestCase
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

    public function test_auth_registration_login_logout_and_role_middlewares(): void
    {
        Storage::fake('local');

        // 1. Register Wisatawan
        $resTourist = $this->post(route('register.process'), [
            'role' => 'user',
            'nama' => 'Wisatawan QA',
            'email' => 'qa.wisatawan@example.com',
            'no_hp' => '081234567890',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);
        $resTourist->assertRedirect(route('preferensi.create'));
        $this->assertAuthenticated();
        $this->post(route('logout'))->assertRedirect(route('home'));
        $this->assertGuest();

        // 2. Register Tour Guide (pending until admin approval)
        $resGuide = $this->post(route('register.process'), [
            'role' => 'tour_guide',
            'nama' => 'Guide QA',
            'email' => 'qa.guide@example.com',
            'no_hp' => '081234567891',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'bahasa' => 'Indonesia, Inggris',
            'spesialisasi' => ['sawah', 'air_terjun'],
            'area_layanan' => 'Ubud',
            'tarif_per_hari' => 350000,
            'pengalaman_tahun' => 3,
            'foto_ktp' => UploadedFile::fake()->create('ktp.jpg', 100, 'image/jpeg'),
        ]);
        $resGuide->assertRedirect(route('status.pengajuan'));
        $guideUser = User::where('email', 'qa.guide@example.com')->firstOrFail();
        $this->assertSame('pending', $guideUser->status);

        // Pending guide cannot access guide dashboard
        $this->actingAs($guideUser)->get(route('guide.dashboard'))->assertRedirect(route('status.pengajuan'));
        $this->post(route('logout'));

        // 3. Register Mitra Gear (pending)
        $resMitra = $this->post(route('register.process'), [
            'role' => 'mitra',
            'nama' => 'Mitra QA',
            'email' => 'qa.mitra@example.com',
            'no_hp' => '081234567892',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'nama_usaha' => 'Gear QA Store',
            'alamat' => 'Jl. Raya Ubud No. 99',
            'kecamatan' => 'Ubud',
            'metode_serah' => 'ambil_di_tempat',
            'foto_ktp' => UploadedFile::fake()->create('ktp_mitra.jpg', 100, 'image/jpeg'),
            'bukti_usaha' => UploadedFile::fake()->create('nib.pdf', 100, 'application/pdf'),
        ]);
        $resMitra->assertRedirect(route('status.pengajuan'));
        $this->post(route('logout'));

        // 4. Invalid login shows friendly error
        $this->post(route('login.process'), [
            'email' => 'qa.wisatawan@example.com',
            'password' => 'wrongpassword',
        ])->assertSessionHas('error');

        // 5. Cross-role access control & suspended user check
        $wisatawan = User::where('email', 'qa.wisatawan@example.com')->firstOrFail();
        $this->actingAs($wisatawan)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($wisatawan)->get(route('guide.dashboard'))->assertForbidden();
        $this->actingAs($wisatawan)->get(route('mitra.dashboard'))->assertForbidden();

        $wisatawan->update(['status' => 'suspended']);
        $this->actingAs($wisatawan)->get(route('preferensi.create'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_idor_protection_across_itinerary_pesanan_and_documents(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('documents/ktp/secret.jpg', 'secret');

        $owner = User::factory()->create(['role' => 'user', 'status' => 'active']);
        $attacker = User::factory()->create(['role' => 'user', 'status' => 'active']);
        $guideUser = User::factory()->create(['role' => 'tour_guide', 'status' => 'active']);
        $guide = TourGuide::create([
            'user_id' => $guideUser->id,
            'bahasa' => ['ID'],
            'spesialisasi' => ['sawah'],
            'area_layanan' => 'Ubud',
            'tarif_per_hari' => 300000,
            'foto_ktp' => 'documents/ktp/secret.jpg',
            'status_verifikasi' => 'approved',
        ]);

        $dest = $this->makeDestinasi();
        $itinerary = $this->makeItineraryModel($owner, [$dest]);
        $pesanan = Pesanan::create([
            'user_id' => $owner->id,
            'itinerary_id' => $itinerary->id,
            'tgl_pesan' => Carbon::today(),
            'total_bayar' => 100000,
            'status_pembayaran' => 'belum_bayar',
            'status_pesanan' => 'menunggu_pembayaran',
        ]);

        // Attacker blocked from owner's itinerary, duplicate, pesanan, snap, bayar, sync, and private docs
        $this->actingAs($attacker)->get(route('itinerary.open', $itinerary))->assertForbidden();
        $this->actingAs($attacker)->post(route('itineraries.duplicate', $itinerary->id))->assertForbidden();
        $this->actingAs($attacker)->patchJson(route('itineraries.items.lock', [$itinerary->id, $itinerary->items->first()->id]))->assertForbidden();
        $this->actingAs($attacker)->get(route('pesanan.show', $pesanan))->assertForbidden();
        $this->actingAs($attacker)->get(route('pesanan.bayar', $pesanan))->assertForbidden();
        $this->actingAs($attacker)->post(route('pesanan.sync', $pesanan))->assertForbidden();
        $this->actingAs($attacker)->postJson(route('pesanan.snap', $pesanan))->assertForbidden();
        $this->actingAs($attacker)->get(route('dokumen.show', ['type' => 'guide', 'id' => $guide->id, 'field' => 'foto_ktp']))->assertForbidden();

        // Owner of guide document can view it
        $this->actingAs($guideUser)->get(route('dokumen.show', ['type' => 'guide', 'id' => $guide->id, 'field' => 'foto_ktp']))->assertOk();
    }

    public function test_preference_validation_dynamic_generation_editing_exclusions_and_revisions(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        for ($i = 1; $i <= 8; $i++) {
            $this->makeDestinasi([
                'nama' => "Destinasi QA {$i}",
                'lat' => -8.50 - ($i * 0.01),
                'lng' => 115.26 + ($i * 0.005),
                'harga_tiket' => $i % 2 === 0 ? 25000 : 0,
            ]);
        }

        // Empty/invalid input boundary check
        $this->actingAs($user)->post(route('preferensi.store'), [
            'tgl_berangkat' => Carbon::yesterday()->toDateString(),
            'tgl_pulang' => Carbon::yesterday()->toDateString(),
            'durasi' => 10,
            'jumlah_orang' => 0,
            'kategori' => [],
            'lokasi_awal_zona' => 'invalid_zone',
            'lokasi_awal_lat' => 200,
            'lokasi_awal_lng' => -300,
        ])->assertSessionHasErrors([
            'tgl_berangkat', 'tgl_pulang', 'durasi', 'jumlah_orang',
            'kategori', 'lokasi_awal_nama', 'lokasi_awal_zona', 'lokasi_awal_lat', 'lokasi_awal_lng',
        ]);

        $start = Carbon::tomorrow();
        $this->actingAs($user)->post(route('preferensi.store'), [
            'tgl_berangkat' => $start->toDateString(),
            'tgl_pulang' => $start->copy()->addDays(2)->toDateString(),
            'durasi' => 2,
            'jumlah_orang' => 3,
            'kategori' => ['sawah'],
            'tipe_traveler' => 'family',
            'tingkat_fisik' => 'santai',
            'lokasi_awal_nama' => 'Villa Ubud QA',
            'lokasi_awal_zona' => 'dalam_gianyar',
            'lokasi_awal_lat' => -8.5069,
            'lokasi_awal_lng' => 115.2625,
        ])->assertRedirect(route('itinerary.show'));

        $this->actingAs($user)->get(route('itinerary.show'))->assertOk();
        $itinerary = Itinerary::where('user_id', $user->id)->firstOrFail();
        $initialSeed = $itinerary->seed;
        $this->assertSame(1, $itinerary->versi);
        $this->assertSame(1, ItineraryRevision::where('itinerary_id', $itinerary->id)->count());

        // Edit: smart swap suggestions, delete with exclusion, undo, redo, lock, duration, regenerate
        $firstItem = $itinerary->items()->firstOrFail();
        $this->actingAs($user)
            ->postJson(route('itineraries.replace-suggestions', [$itinerary->id, $firstItem->id]), ['alasan' => 'terlalu_jauh'])
            ->assertOk()
            ->assertJsonStructure(['candidates' => [['destinasi', 'jarak_km', 'alasan', 'dampak']]]);

        $removedDestId = $firstItem->destinasi_id;
        $this->actingAs($user)
            ->deleteJson(route('itineraries.items.destroy', [$itinerary->id, $firstItem->id]), [
                'alasan' => 'kurang_menarik',
                'versi' => $itinerary->versi,
            ])
            ->assertOk()
            ->assertJson(['can_undo' => true]);

        $this->assertTrue(ItineraryExclusion::where('itinerary_id', $itinerary->id)->where('destinasi_id', $removedDestId)->exists());

        // Undo & Redo
        $itinerary->refresh();
        $this->actingAs($user)->postJson(route('itineraries.undo', $itinerary->id), ['versi' => $itinerary->versi])->assertOk();
        $itinerary->refresh();
        $this->assertSame(1, $itinerary->versi);
        $this->actingAs($user)->postJson(route('itineraries.redo', $itinerary->id), ['versi' => $itinerary->versi])->assertOk();

        // Regenerate changes seed and keeps exclusions
        $this->actingAs($user)
            ->withSession(['itinerary_id' => $itinerary->id])
            ->post(route('itinerary.regenerate'))
            ->assertRedirect(route('itinerary.show'));
        $itinerary->refresh();
        $this->assertNotSame($initialSeed, $itinerary->seed);
        $this->assertNotContains($removedDestId, $itinerary->items()->pluck('destinasi_id')->all());
    }

    public function test_addons_sync_hybrid_pickup_and_reuses_session_itinerary_without_duplication(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);

        // Pending guide approved by admin automatically gets 30 days availability
        $guideUser = User::factory()->create(['role' => 'tour_guide', 'status' => 'pending', 'nama' => 'Guide Ketut']);
        $guide = TourGuide::create([
            'user_id' => $guideUser->id,
            'bahasa' => ['ID', 'EN'],
            'spesialisasi' => ['sawah'],
            'area_layanan' => 'Ubud',
            'tarif_per_hari' => 400000,
            'status_verifikasi' => 'pending',
        ]);

        $this->actingAs($admin)->post(route('admin.guides.verify', $guide->id), ['action' => 'approve'])->assertRedirect();
        $this->assertGreaterThanOrEqual(30, GuideAvailability::where('guide_id', $guide->id)->where('status', 'tersedia')->count());

        [$gear, $mitra] = $this->makeGear(['tipe' => 'beli', 'harga' => 50000, 'deposit' => 0, 'stok_total' => 2]);
        $dest = $this->makeDestinasi(['harga_tiket' => 30000]);
        $itinerary = $this->makeItineraryModel($user, [$dest]);

        // Load itinerary show to populate session
        $this->actingAs($user)
            ->withSession([
                'itinerary_id' => $itinerary->id,
                'preferensi' => [
                    'tgl_berangkat' => $itinerary->tgl_berangkat->toDateString(),
                    'tgl_pulang' => $itinerary->tgl_pulang->toDateString(),
                    'durasi' => 1,
                    'jumlah_orang' => 2,
                    'kategori' => ['sawah'],
                    'lokasi_awal_nama' => 'Hotel Ubud Indah',
                    'lokasi_awal_zona' => 'dalam_gianyar',
                    'lokasi_awal_lat' => -8.5069,
                    'lokasi_awal_lng' => 115.2625,
                ],
            ])
            ->get(route('itinerary.show'))
            ->assertOk();

        // Save addons with redirect_to=ringkasan
        $this->actingAs($user)
            ->post(route('itinerary.addons'), [
                'guide_id' => $guide->id,
                'gears' => [$gear->id => 2],
                'redirect_to' => 'ringkasan',
            ])
            ->assertRedirect(route('pesanan.ringkasan'));

        // Checkout with jemput_hotel + gear (Scenario 3)
        $this->actingAs($user)
            ->post(route('pesanan.store'), [
                'metode_pertemuan' => 'jemput_hotel',
                'lokasi_penjemputan' => 'Hotel Ubud Indah',
            ])
            ->assertRedirect();

        // Must reuse existing itinerary instead of duplicating!
        $this->assertSame(1, Itinerary::where('user_id', $user->id)->count());
        $this->assertSame('terkunci', $itinerary->fresh()->status);

        $pesanan = Pesanan::latest('id')->firstOrFail();
        // Guide 400k + Beli Gear 2*50k=100k + Tiket 2*30k=60k = 560k
        $this->assertSame(560000, $pesanan->total_bayar);

        // Concurrent user cannot book same guide or exceed gear stock on same date
        $user2 = User::factory()->create(['role' => 'user', 'status' => 'active']);
        $itinerary2 = $this->makeItineraryModel($user2, [$dest]);
        $this->actingAs($user2)
            ->withSession([
                'itinerary' => app(ItineraryEditService::class)->formatItineraryForService($itinerary2),
                'preferensi' => ['tgl_berangkat' => $itinerary->tgl_berangkat->toDateString()],
                'selected_guide' => $guide->id,
                'selected_gears' => [],
                'is_bundle' => false,
            ])
            ->post(route('pesanan.store'), ['metode_pertemuan' => 'titik_kumpul'])
            ->assertSessionHasErrors('pesanan');

        $this->actingAs($user2)
            ->withSession([
                'itinerary' => app(ItineraryEditService::class)->formatItineraryForService($itinerary2),
                'preferensi' => ['tgl_berangkat' => $itinerary->tgl_berangkat->toDateString()],
                'selected_guide' => null,
                'selected_gears' => [$gear->id => 1], // stock was 2 and 2 are held!
                'is_bundle' => false,
            ])
            ->post(route('pesanan.store'), ['metode_pertemuan' => 'titik_kumpul'])
            ->assertSessionHasErrors('pesanan');
    }

    public function test_midtrans_expiration_releases_guide_and_gear_slots_and_mitra_admin_flows(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        $guideUser = User::factory()->create(['role' => 'tour_guide', 'status' => 'active']);
        $guide = TourGuide::create([
            'user_id' => $guideUser->id,
            'bahasa' => ['ID'],
            'spesialisasi' => ['sawah'],
            'area_layanan' => 'Ubud',
            'tarif_per_hari' => 300000,
            'status_verifikasi' => 'approved',
        ]);

        $date = Carbon::tomorrow()->toDateString();
        GuideAvailability::create([
            'guide_id' => $guide->id,
            'tanggal' => $date,
            'status' => 'tersedia',
        ]);

        [$gear, $mitra] = $this->makeGear(['stok_total' => 3]);
        $dest = $this->makeDestinasi(['harga_tiket' => 20000]);
        $itinerary = $this->makeItineraryModel($user, [$dest]);

        $this->actingAs($user)
            ->withSession([
                'itinerary_id' => $itinerary->id,
                'itinerary' => app(ItineraryEditService::class)->formatItineraryForService($itinerary),
                'preferensi' => ['tgl_berangkat' => $date, 'lokasi_awal_nama' => 'Ubud', 'lokasi_awal_zona' => 'dalam_gianyar'],
                'selected_guide' => $guide->id,
                'selected_gears' => [$gear->id => 2],
                'is_bundle' => false,
            ])
            ->post(route('pesanan.store'), ['metode_pertemuan' => 'titik_kumpul'])
            ->assertRedirect();

        $pesanan = Pesanan::latest('id')->firstOrFail();
        $this->assertSame(1, $gear->stokTersedia($date, $date));

        Http::fake([
            'https://app.sandbox.midtrans.com/*' => Http::response([
                'token' => 'snap-exp-token',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-exp-token',
            ], 201),
        ]);

        $snapRes = $this->actingAs($user)->postJson(route('pesanan.snap', $pesanan))->assertOk();
        $orderId = $snapRes->json('order_id');

        // Send expire webhook from Midtrans -> slots must be released!
        $payload = [
            'order_id' => $orderId,
            'status_code' => '407',
            'gross_amount' => number_format($pesanan->total_bayar, 2, '.', ''),
            'transaction_status' => 'expire',
            'transaction_id' => 'tx-exp-1',
        ];
        $payload['signature_key'] = hash(
            'sha512',
            $payload['order_id'].$payload['status_code'].$payload['gross_amount'].config('midtrans.server_key')
        );

        $this->postJson(route('midtrans.notification'), $payload)->assertOk();

        $this->assertSame('ditolak', $pesanan->fresh()->status_pembayaran);
        $this->assertSame('tersedia', GuideAvailability::where('guide_id', $guide->id)->where('tanggal', $date)->value('status'));
        $this->assertSame(3, $gear->stokTersedia($date, $date));
        $this->assertSame(1, MidtransNotification::count());

        // Mitra Gear CRUD + Admin Audit Logs & User Toggle
        $category = GearCategory::firstOrFail();
        $this->actingAs($mitra->user)->post(route('mitra.gears.store'), [
            'gear_category_id' => $category->id,
            'nama_barang' => 'Dry Bag QA',
            'tipe' => 'sewa',
            'harga' => 15000,
            'deposit' => 5000,
            'stok_total' => 4,
            'is_active' => 1,
        ])->assertRedirect(route('mitra.gears.index'));

        $this->actingAs($admin)->get(route('admin.audit.index'))->assertOk()->assertSee('payment_failed');
        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk();
    }

    public function test_guide_accept_reject_calendar_and_hides_gear_list(): void
    {
        $tourist = User::factory()->create(['role' => 'user', 'status' => 'active', 'nama' => 'Turis Guide']);
        $guideUser = User::factory()->create(['role' => 'tour_guide', 'status' => 'active', 'nama' => 'Guide Made']);
        $guide = TourGuide::create([
            'user_id' => $guideUser->id,
            'bahasa' => ['ID', 'EN'],
            'spesialisasi' => ['sawah'],
            'area_layanan' => 'Ubud',
            'tarif_per_hari' => 350000,
            'status_verifikasi' => 'approved',
        ]);

        $dateAccept = Carbon::tomorrow()->toDateString();
        $dateReject = Carbon::tomorrow()->addDay()->toDateString();
        $dateBlock = Carbon::tomorrow()->addDays(2)->toDateString();

        $dest = $this->makeDestinasi(['nama' => 'Tegalalang']);
        $itinerary = $this->makeItineraryModel($tourist, [$dest]);
        [$gear, $mitra] = $this->makeGear(['nama_barang' => 'Kamera Rahasia 360']);

        $pesanan1 = Pesanan::create([
            'user_id' => $tourist->id,
            'itinerary_id' => $itinerary->id,
            'tgl_pesan' => Carbon::today(),
            'total_bayar' => 400000,
            'status_pembayaran' => 'belum_bayar',
            'status_pesanan' => 'menunggu_pembayaran',
            'metode_pertemuan' => 'jemput_hotel',
            'lokasi_penjemputan' => 'Hotel Santika Ubud',
        ]);

        PesananItem::create([
            'pesanan_id' => $pesanan1->id,
            'gear_id' => $gear->id,
            'mitra_id' => $mitra->id,
            'qty' => 1,
            'harga_snapshot' => 25000,
            'deposit_snapshot' => 10000,
            'subtotal' => 25000,
            'deposit_total' => 10000,
            'jumlah_hari' => 1,
            'durasi_hari' => 1,
            'metode_serah' => 'ambil_di_tempat',
            'status' => 'menunggu_konfirmasi_mitra',
        ]);

        $pg1 = PesananGuide::create([
            'pesanan_id' => $pesanan1->id,
            'guide_id' => $guide->id,
            'tanggal_mulai' => $dateAccept,
            'tanggal_selesai' => $dateAccept,
            'tarif_snapshot' => 350000,
            'status' => 'menunggu_konfirmasi_guide',
        ]);

        GuideAvailability::create(['guide_id' => $guide->id, 'tanggal' => $dateAccept, 'status' => 'ditahan', 'booking_ref' => 'PESANAN-'.$pesanan1->id]);

        // Guide dashboard & bookings show hotel pickup + gear stop, but HIDE gear item name
        $this->actingAs($guideUser)->get(route('guide.dashboard'))->assertOk()->assertSee('Turis Guide');
        $this->actingAs($guideUser)->get(route('guide.bookings'))
            ->assertOk()
            ->assertSee('Hotel Santika Ubud')
            ->assertSee($mitra->nama_usaha)
            ->assertDontSee('Kamera Rahasia 360');

        // Cannot block date with active booking
        $this->actingAs($guideUser)
            ->post(route('guide.kalender.toggle'), ['tanggal' => $dateAccept, 'action' => 'blokir'])
            ->assertSessionHas('error');

        // Guide accepts booking
        $this->actingAs($guideUser)
            ->post(route('guide.bookings.respond', $pg1->id), ['action' => 'terima'])
            ->assertSessionHas('success');
        $this->assertSame('dikonfirmasi_guide', $pg1->fresh()->status);
        $this->assertSame('terpesan', GuideAvailability::where('guide_id', $guide->id)->where('tanggal', $dateAccept)->value('status'));
        $this->assertDatabaseHas('audit_logs', ['aksi' => 'guide_accept_booking', 'target_id' => $pg1->id]);

        // Reject requires reason & releases slot when reason provided
        $pg2 = PesananGuide::create([
            'pesanan_id' => $pesanan1->id,
            'guide_id' => $guide->id,
            'tanggal_mulai' => $dateReject,
            'tanggal_selesai' => $dateReject,
            'tarif_snapshot' => 350000,
            'status' => 'menunggu_konfirmasi_guide',
        ]);
        GuideAvailability::create(['guide_id' => $guide->id, 'tanggal' => $dateReject, 'status' => 'ditahan', 'booking_ref' => 'PESANAN-'.$pesanan1->id]);

        $this->actingAs($guideUser)
            ->post(route('guide.bookings.respond', $pg2->id), ['action' => 'tolak'])
            ->assertSessionHas('error');

        $this->actingAs($guideUser)
            ->post(route('guide.bookings.respond', $pg2->id), ['action' => 'tolak', 'alasan_penolakan' => 'Berhalangan hadir'])
            ->assertSessionHas('success');
        $this->assertSame('ditolak', $pg2->fresh()->status);
        $this->assertSame('tersedia', GuideAvailability::where('guide_id', $guide->id)->where('tanggal', $dateReject)->value('status'));
        $this->assertDatabaseHas('audit_logs', ['aksi' => 'guide_reject_booking', 'target_id' => $pg2->id]);

        // Manual calendar block & unblock on free date
        $this->actingAs($guideUser)
            ->post(route('guide.kalender.toggle'), ['tanggal' => $dateBlock, 'action' => 'blokir'])
            ->assertSessionHas('success');
        $this->assertSame('diblokir_guide', GuideAvailability::where('guide_id', $guide->id)->where('tanggal', $dateBlock)->value('status'));

        $this->actingAs($guideUser)
            ->post(route('guide.kalender.toggle'), ['tanggal' => $dateBlock, 'action' => 'buka'])
            ->assertSessionHas('success');
        $this->assertSame('tersedia', GuideAvailability::where('guide_id', $guide->id)->where('tanggal', $dateBlock)->value('status'));
    }

    public function test_mitra_order_lifecycle_and_admin_mitra_user_management(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        $tourist = User::factory()->create(['role' => 'user', 'status' => 'active']);
        $mitraUser = User::factory()->create(['role' => 'mitra', 'status' => 'pending']);
        $mitra = Mitra::create([
            'user_id' => $mitraUser->id,
            'nama_usaha' => 'Mitra Lifecycle Store',
            'alamat' => 'Jl. Monkey Forest',
            'kecamatan' => 'Ubud',
            'status_verifikasi' => 'pending',
        ]);

        // Admin reject requires reason, then approve activates mitra
        $this->actingAs($admin)->post(route('admin.mitras.verify', $mitra->id), ['action' => 'reject'])->assertSessionHas('error');
        $this->actingAs($admin)->post(route('admin.mitras.verify', $mitra->id), ['action' => 'approve'])->assertRedirect();
        $this->assertSame('active', $mitraUser->fresh()->status);
        $this->assertSame('approved', $mitra->fresh()->status_verifikasi);

        // Toggle user status & protect admin self-suspend
        $this->actingAs($admin)->post(route('admin.users.toggle', $admin->id))->assertSessionHas('error');
        $this->actingAs($admin)->post(route('admin.users.toggle', $tourist->id))->assertSessionHas('success');
        $this->assertSame('suspended', $tourist->fresh()->status);
        $this->actingAs($admin)->post(route('admin.users.toggle', $tourist->id))->assertSessionHas('success');
        $this->assertSame('active', $tourist->fresh()->status);

        // Mitra gear order state transitions
        $category = GearCategory::firstOrCreate(['kode' => 'umum'], ['nama' => 'Umum', 'sifat' => 'per_kelompok', 'kelompok_per_unit' => 1]);
        $gear = TravelGear::create([
            'mitra_id' => $mitra->id,
            'gear_category_id' => $category->id,
            'nama_barang' => 'Kamen Pura',
            'tipe' => 'sewa',
            'harga' => 20000,
            'deposit' => 10000,
            'stok_total' => 5,
            'tags_aktivitas' => ['pura_candi'],
            'is_active' => true,
        ]);

        $pesanan = Pesanan::create([
            'user_id' => $tourist->id,
            'tgl_pesan' => Carbon::today(),
            'total_bayar' => 30000,
            'status_pembayaran' => 'lunas',
            'status_pesanan' => 'terkonfirmasi',
        ]);
        $orderItem = PesananItem::create([
            'pesanan_id' => $pesanan->id,
            'gear_id' => $gear->id,
            'mitra_id' => $mitra->id,
            'qty' => 1,
            'harga_snapshot' => 20000,
            'deposit_snapshot' => 10000,
            'subtotal' => 20000,
            'deposit_total' => 10000,
            'jumlah_hari' => 1,
            'durasi_hari' => 1,
            'metode_serah' => 'ambil_di_tempat',
            'status' => 'menunggu_konfirmasi_mitra',
        ]);
        $reservation = GearReservation::create([
            'gear_id' => $gear->id,
            'pesanan_item_id' => $orderItem->id,
            'tanggal_mulai' => Carbon::today()->toDateString(),
            'tanggal_selesai' => Carbon::today()->toDateString(),
            'qty' => 1,
            'status' => 'ditahan',
        ]);

        foreach (['konfirmasi' => 'dikonfirmasi_mitra', 'siap_diambil' => 'siap_diambil', 'dipakai' => 'dipakai', 'dikembalikan' => 'dikembalikan'] as $action => $expected) {
            $resp = $this->actingAs($mitraUser->fresh())->post(route('mitra.orders.respond', $orderItem->id), ['action' => $action]);
            $resp->assertRedirect();
            $resp->assertSessionHas('success');
            $this->assertSame($expected, $orderItem->fresh()->status);
        }
        $this->assertSame('selesai', $reservation->fresh()->status);
    }

    private function makeDestinasi(array $overrides = []): Destinasi
    {
        $nama = $overrides['nama'] ?? 'Destinasi '.uniqid();

        return Destinasi::create(array_merge([
            'nama_destinasi' => $nama,
            'nama' => $nama,
            'slug' => 'dest-'.uniqid(),
            'kecamatan' => 'Ubud',
            'lokasi' => 'Ubud',
            'lat' => -8.5069,
            'lng' => 115.2625,
            'kategori_utama' => 'alam',
            'subkategori' => ['sawah'],
            'kategori' => 'sawah',
            'harga_tiket' => 0,
            'foto' => 'https://example.com/dest.jpg',
            'zona' => 'Ubud',
            'is_active' => true,
        ], $overrides));
    }

    private function makeItineraryModel(User $user, array $destinasis): Itinerary
    {
        $tomorrow = Carbon::tomorrow()->toDateString();
        $itinerary = Itinerary::create([
            'user_id' => $user->id,
            'tgl_berangkat' => $tomorrow,
            'tgl_pulang' => $tomorrow,
            'durasi' => 1,
            'jumlah_orang' => 2,
            'kategori' => ['sawah'],
            'tipe_traveler' => 'couple',
            'tingkat_fisik' => 'sedang',
            'lokasi_awal_nama' => 'Hotel Ubud Indah',
            'lokasi_awal_zona' => 'dalam_gianyar',
            'lokasi_awal_lat' => -8.5069,
            'lokasi_awal_lng' => 115.2625,
            'status' => 'draft',
            'seed' => 111,
            'seed_dasar' => 111,
            'versi' => 1,
        ]);

        foreach ($destinasis as $index => $destinasi) {
            ItineraryItem::create([
                'itinerary_id' => $itinerary->id,
                'destinasi_id' => $destinasi->id,
                'hari_ke' => 1,
                'urutan' => $index + 1,
                'slot' => $index === 0 ? 'pagi' : 'siang',
                'slot_label' => $index === 0 ? 'Pagi' : 'Siang',
                'jam_mulai' => $index === 0 ? '08:30' : '11:45',
                'jam_selesai' => $index === 0 ? '10:00' : '13:00',
                'durasi_menit' => 90,
            ]);
        }

        return $itinerary;
    }

    private function makeGear(array $overrides = []): array
    {
        $mitraUser = User::factory()->create(['role' => 'mitra', 'status' => 'active']);
        $mitra = Mitra::create([
            'user_id' => $mitraUser->id,
            'nama_usaha' => 'Toko Outdoor QA',
            'alamat' => 'Jl. Raya Ubud No. 10',
            'kecamatan' => 'Ubud',
            'status_verifikasi' => 'approved',
        ]);

        $category = GearCategory::firstOrCreate(
            ['kode' => 'umum'],
            ['nama' => 'Umum', 'sifat' => 'per_kelompok', 'kelompok_per_unit' => 1]
        );

        $gear = TravelGear::create(array_merge([
            'mitra_id' => $mitra->id,
            'gear_category_id' => $category->id,
            'nama_barang' => 'Tenda QA',
            'tipe' => 'sewa',
            'harga' => 25000,
            'deposit' => 10000,
            'stok_total' => 5,
            'tags_aktivitas' => ['trekking'],
            'is_active' => true,
        ], $overrides));

        return [$gear, $mitra];
    }
}
