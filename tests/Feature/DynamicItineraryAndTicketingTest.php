<?php

namespace Tests\Feature;

use App\Models\Destinasi;
use App\Models\GearCategory;
use App\Models\GearReservation;
use App\Models\GuideAvailability;
use App\Models\Itinerary;
use App\Models\ItineraryItem;
use App\Models\Mitra;
use App\Models\Pesanan;
use App\Models\PesananGuide;
use App\Models\PesananItem;
use App\Models\TourGuide;
use App\Models\TravelGear;
use App\Models\User;
use App\Services\ItineraryEditService;
use App\Services\ItineraryGenerator;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DynamicItineraryAndTicketingTest extends TestCase
{
    use RefreshDatabase;

    public function test_preference_form_requires_lodging_and_start_coordinates(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        $start = Carbon::tomorrow();

        $response = $this->actingAs($user)->post(route('preferensi.store'), [
            'tgl_berangkat' => $start->toDateString(),
            'tgl_pulang' => $start->copy()->addDay()->toDateString(),
            'durasi' => 2,
            'jumlah_orang' => 2,
            'kategori' => ['sawah'],
        ]);

        $response->assertSessionHasErrors([
            'lokasi_awal_nama',
            'lokasi_awal_zona',
            'lokasi_awal_lat',
            'lokasi_awal_lng',
        ]);
    }

    public function test_preference_form_starts_with_all_categories_unselected(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);

        $response = $this->actingAs($user)->get(route('preferensi.create'));

        $response->assertOk();
        $response->assertDontSee('class="hidden" checked', false);
    }

    public function test_preference_requires_at_least_one_category(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        $start = Carbon::tomorrow();

        $response = $this->actingAs($user)->post(route('preferensi.store'), [
            'tgl_berangkat' => $start->toDateString(),
            'tgl_pulang' => $start->copy()->addDay()->toDateString(),
            'durasi' => 2,
            'jumlah_orang' => 2,
            'kategori' => [],
            'lokasi_awal_nama' => 'Ubud Aura Retreat',
            'lokasi_awal_zona' => 'dalam_gianyar',
            'lokasi_awal_lat' => -8.5069,
            'lokasi_awal_lng' => 115.2625,
        ]);

        $response->assertSessionHasErrors('kategori');
    }

    public function test_saved_itinerary_appears_in_user_collection(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        $destinasi = $this->makeDestinasi(['nama' => 'Tegallalang Rice Terrace']);
        $itinerary = $this->makeItineraryModel($user, [$destinasi]);

        $save = $this->actingAs($user)
            ->withSession([
                'itinerary_id' => $itinerary->id,
                'itinerary' => ['id' => $itinerary->id],
            ])
            ->post(route('itinerary.save'));

        $save->assertRedirect(route('itinerary.show'));
        $this->assertSame('tersimpan', $itinerary->fresh()->status);

        $collection = $this->actingAs($user)->get(route('itinerary.bookmarks'));
        $collection->assertOk();
        $collection->assertSee($destinasi->nama);

        $open = $this->actingAs($user)->get(route('itinerary.open', $itinerary));
        $open->assertRedirect(route('itinerary.show'));
        $this->assertSame($itinerary->id, session('itinerary_id'));
        $this->assertSame(['sawah'], session('preferensi.kategori'));
    }

    public function test_generator_uses_start_location_and_respects_exclusions(): void
    {
        $near = $this->makeDestinasi(['nama' => 'Destinasi Dekat', 'lat' => -8.5069, 'lng' => 115.2625]);
        $far = $this->makeDestinasi(['nama' => 'Destinasi Jauh', 'lat' => -8.90, 'lng' => 115.60]);
        $excluded = $this->makeDestinasi(['nama' => 'Destinasi Diblokir', 'lat' => -8.51, 'lng' => 115.26]);
        $this->makeDestinasi(['nama' => 'Destinasi Cadangan', 'lat' => -8.52, 'lng' => 115.27]);

        $preferensi = [
            'tgl_berangkat' => '2026-11-27',
            'tgl_pulang' => '2026-11-28',
            'durasi' => 1,
            'jumlah_orang' => 2,
            'kategori' => ['sawah'],
            'tipe_traveler' => 'couple',
            'tingkat_fisik' => 'sedang',
            'lokasi_awal_nama' => 'Hotel Dekat',
            'lokasi_awal_zona' => 'dalam_gianyar',
            'lokasi_awal_lat' => -8.5069,
            'lokasi_awal_lng' => 115.2625,
        ];

        $result = app(ItineraryGenerator::class)->generate($preferensi, 123456, [$excluded->id]);

        $this->assertSame('Hotel Dekat', $result['lokasi_awal_nama']);
        $this->assertSame('dalam_gianyar', $result['lokasi_awal_zona']);

        $ids = collect($result['jadwal'])->flatMap(fn ($day) => collect($day['items'])->pluck('destinasi_id'))->all();
        $this->assertNotContains($excluded->id, $ids, 'Destinasi yang diblokir tidak boleh muncul.');
        $this->assertNotEmpty($ids);

        $firstItem = $result['jadwal'][0]['items'][0];
        $this->assertNotNull($firstItem['jarak_dari_titik_awal_km']);

        // Seed yang sama harus mereproduksi urutan yang sama.
        $again = app(ItineraryGenerator::class)->generate($preferensi, 123456, [$excluded->id]);
        $againIds = collect($again['jadwal'])->flatMap(fn ($day) => collect($day['items'])->pluck('destinasi_id'))->all();
        $this->assertSame($ids, $againIds);

        $this->assertTrue($near->exists && $far->exists);
    }

    public function test_checkout_stores_ticket_snapshot_and_references(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        $paid = $this->makeDestinasi(['nama' => 'Pura Berbayar', 'harga_tiket' => 50000]);
        $free = $this->makeDestinasi(['nama' => 'Pantai Gratis', 'harga_tiket' => 0]);

        $response = $this->actingAs($user)
            ->withSession($this->checkoutSession([$paid, $free], jumlahOrang: 2))
            ->post(route('pesanan.store'), ['metode_pertemuan' => 'titik_kumpul']);

        $response->assertRedirect();

        $pesanan = Pesanan::latest('id')->firstOrFail();

        $this->assertSame(100000, $pesanan->total_tiket);
        $this->assertSame(100000, $pesanan->total_bayar);
        $this->assertCount(2, $pesanan->rincianTiket());

        $paidTicket = collect($pesanan->rincianTiket())->firstWhere('destinasi_id', $paid->id);
        $freeTicket = collect($pesanan->rincianTiket())->firstWhere('destinasi_id', $free->id);

        $this->assertSame(50000, $paidTicket['harga_satuan']);
        $this->assertSame(100000, $paidTicket['subtotal']);
        $this->assertFalse($paidTicket['gratis']);
        $this->assertSame('Tiket Masuk', $paidTicket['label']);
        $this->assertStringStartsWith('TKT-'.$pesanan->id.'-'.$paid->id, $paidTicket['kode_referensi']);

        $this->assertTrue($freeTicket['gratis']);
        $this->assertSame(0, $freeTicket['subtotal']);
        $this->assertSame('Gratis / Tanpa Tiket', $freeTicket['label']);
        $this->assertNotEmpty($freeTicket['kode_referensi']);
        $this->assertNotSame($paidTicket['kode_referensi'], $freeTicket['kode_referensi']);
    }

    public function test_midtrans_item_details_include_paid_ticket_lines(): void
    {
        config([
            'midtrans.enabled' => true,
            'midtrans.client_key' => 'SB-Mid-client-test',
            'midtrans.server_key' => 'test-server-key',
            'midtrans.snap_api_url' => 'https://app.sandbox.midtrans.com/snap/v1/transactions',
            'midtrans.expiry_hours' => 24,
        ]);

        Http::fake([
            'https://app.sandbox.midtrans.com/*' => Http::response([
                'token' => 'snap-token-ticket',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-ticket',
            ], 201),
        ]);

        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        $paid = $this->makeDestinasi(['nama' => 'Pura Berbayar', 'harga_tiket' => 50000]);
        $free = $this->makeDestinasi(['nama' => 'Pantai Gratis', 'harga_tiket' => 0]);

        $this->actingAs($user)
            ->withSession($this->checkoutSession([$paid, $free], jumlahOrang: 2))
            ->post(route('pesanan.store'), ['metode_pertemuan' => 'titik_kumpul'])
            ->assertRedirect();

        $pesanan = Pesanan::latest('id')->firstOrFail();

        $this->actingAs($user)
            ->postJson(route('pesanan.snap', $pesanan))
            ->assertOk()
            ->assertJson(['token' => 'snap-token-ticket']);

        Http::assertSent(function ($request) use ($pesanan): bool {
            $body = $request->data();
            $items = $body['item_details'] ?? [];
            $sum = array_sum(array_map(fn ($item) => $item['price'] * $item['quantity'], $items));

            $hasPaidTicket = collect($items)->contains(
                fn ($item) => str_starts_with($item['id'], 'TIKET-'.$pesanan->id)
                    || (str_contains($item['name'], 'Pura Berbayar') && $item['price'] === 50000 && $item['quantity'] === 2)
            );

            $hasFreeTicket = collect($items)->contains(fn ($item) => str_contains($item['name'], 'Pantai Gratis'));

            return $body['transaction_details']['gross_amount'] === $pesanan->total_bayar
                && $hasPaidTicket
                && ! $hasFreeTicket
                && $sum === $pesanan->total_bayar;
        });
    }

    public function test_hotel_pickup_rejected_for_lodging_outside_gianyar(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        $dest = $this->makeDestinasi();

        $response = $this->actingAs($user)
            ->withSession($this->checkoutSession([$dest], zona: 'luar_gianyar'))
            ->post(route('pesanan.store'), [
                'metode_pertemuan' => 'jemput_hotel',
                'lokasi_penjemputan' => 'Hotel di Denpasar',
            ]);

        $response->assertSessionHasErrors('metode_pertemuan');
        $this->assertSame(0, Pesanan::count());
    }

    public function test_hotel_pickup_persists_for_gianyar_lodging(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        $dest = $this->makeDestinasi();

        $this->actingAs($user)
            ->withSession($this->checkoutSession([$dest], zona: 'dalam_gianyar'))
            ->post(route('pesanan.store'), [
                'metode_pertemuan' => 'jemput_hotel',
                'lokasi_penjemputan' => 'Ubud Aura Retreat, Jl. Raya Ubud',
            ])
            ->assertRedirect();

        $pesanan = Pesanan::latest('id')->firstOrFail();

        $this->assertSame('jemput_hotel', $pesanan->metode_pertemuan);
        $this->assertSame('Ubud Aura Retreat, Jl. Raya Ubud', $pesanan->lokasi_penjemputan);
        $this->assertTrue($pesanan->isJemputHotel());
        $this->assertFalse($pesanan->hasGear());
    }

    public function test_gear_with_meeting_point_uses_provider_store_and_never_delivers_to_hotel(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        $dest = $this->makeDestinasi();
        [$gear, $mitra] = $this->makeGear();

        $session = $this->checkoutSession([$dest], zona: 'dalam_gianyar');
        $session['selected_gears'] = [$gear->id => 1];

        $this->actingAs($user)
            ->withSession($session)
            ->post(route('pesanan.store'), ['metode_pertemuan' => 'titik_kumpul'])
            ->assertRedirect();

        $pesanan = Pesanan::latest('id')->firstOrFail();
        $pesanan->load(['items.mitra', 'itinerary.items.destinasi']);

        $this->assertTrue($pesanan->hasGear());
        $this->assertSame('titik_kumpul', $pesanan->metode_pertemuan);

        $item = $pesanan->items->first();
        $this->assertSame('ambil_di_tempat', $item->metode_serah);
        $this->assertSame($mitra->id, $item->mitra_id);
        $this->assertDatabaseHas('gear_reservations', [
            'gear_id' => $gear->id,
            'pesanan_item_id' => $item->id,
            'status' => 'ditahan',
        ]);

        $plan = $pesanan->meetingPlan();
        $this->assertTrue($plan['has_gear']);
        $this->assertStringContainsString('gerai penyedia travel gear', $plan['headline']);
        $this->assertSame($mitra->nama_usaha, $plan['stops'][0]['nama_usaha']);
        $this->assertSame($mitra->alamat, $plan['stops'][0]['alamat']);
    }

    public function test_order_detail_hides_tickets_and_gear_until_paid(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        $dest = $this->makeDestinasi(['nama' => 'Pura Berbayar', 'harga_tiket' => 50000]);
        $itinerary = $this->makeItineraryModel($user, [$dest]);
        [$gear, $mitra] = $this->makeGear();

        $pesanan = Pesanan::create([
            'user_id' => $user->id,
            'itinerary_id' => $itinerary->id,
            'tgl_pesan' => Carbon::today(),
            'total_bayar' => 100000,
            'total_tiket' => 100000,
            'status_pembayaran' => 'belum_bayar',
            'status_pesanan' => 'menunggu_pembayaran',
            'metode_pertemuan' => 'titik_kumpul',
            'rincian_tiket' => [[
                'destinasi_id' => $dest->id,
                'nama_destinasi' => $dest->nama,
                'hari_ke' => 1,
                'harga_satuan' => 50000,
                'jumlah_orang' => 2,
                'subtotal' => 100000,
                'gratis' => false,
                'kode_referensi' => 'TKT-RAHASIA-123',
            ]],
        ]);

        $item = PesananItem::create([
            'pesanan_id' => $pesanan->id,
            'gear_id' => $gear->id,
            'mitra_id' => $mitra->id,
            'qty' => 1,
            'harga_snapshot' => $gear->harga,
            'deposit_snapshot' => $gear->deposit,
            'subtotal' => $gear->harga,
            'deposit_total' => $gear->deposit,
            'jumlah_hari' => 1,
            'durasi_hari' => 1,
            'metode_serah' => 'ambil_di_tempat',
            'status' => 'menunggu_konfirmasi_mitra',
        ]);

        GearReservation::create([
            'gear_id' => $gear->id,
            'pesanan_item_id' => $item->id,
            'tanggal_mulai' => Carbon::today()->toDateString(),
            'tanggal_selesai' => Carbon::tomorrow()->toDateString(),
            'qty' => 1,
            'status' => 'ditahan',
        ]);

        $this->actingAs($user)
            ->get(route('pesanan.show', $pesanan))
            ->assertOk()
            ->assertDontSee('TKT-RAHASIA-123')
            ->assertDontSee($gear->nama_barang)
            ->assertSee('E-tiket destinasi akan diterbitkan otomatis setelah pembayaran lunas.');

        $pesanan->update(['status_pembayaran' => 'lunas', 'paid_at' => now()]);

        $this->actingAs($user)
            ->get(route('pesanan.show', $pesanan->fresh()))
            ->assertOk()
            ->assertSee('TKT-RAHASIA-123')
            ->assertSee($gear->nama_barang)
            ->assertSee($mitra->alamat);
    }

    public function test_guide_booking_shows_pickup_plan_but_not_gear_details(): void
    {
        $guideUser = User::factory()->create(['role' => 'tour_guide', 'status' => 'active', 'nama' => 'Guide Wayan']);
        $guide = TourGuide::create([
            'user_id' => $guideUser->id,
            'bahasa' => ['ID'],
            'spesialisasi' => ['alam'],
            'area_layanan' => 'Ubud',
            'tarif_per_hari' => 300000,
            'status_verifikasi' => 'approved',
        ]);

        $tourist = User::factory()->create(['role' => 'user', 'status' => 'active']);
        $dest = $this->makeDestinasi(['nama' => 'Pura Berbayar']);
        $itinerary = $this->makeItineraryModel($tourist, [$dest]);
        [$gear, $mitra] = $this->makeGear(['nama_barang' => 'Tenda Premium']);

        $pesanan = Pesanan::create([
            'user_id' => $tourist->id,
            'itinerary_id' => $itinerary->id,
            'tgl_pesan' => Carbon::today(),
            'total_bayar' => 500000,
            'status_pembayaran' => 'lunas',
            'status_pesanan' => 'terkonfirmasi',
            'metode_pertemuan' => 'titik_kumpul',
            'paid_at' => now(),
        ]);

        PesananItem::create([
            'pesanan_id' => $pesanan->id,
            'gear_id' => $gear->id,
            'mitra_id' => $mitra->id,
            'qty' => 1,
            'harga_snapshot' => $gear->harga,
            'deposit_snapshot' => $gear->deposit,
            'subtotal' => $gear->harga,
            'deposit_total' => $gear->deposit,
            'jumlah_hari' => 1,
            'durasi_hari' => 1,
            'metode_serah' => 'ambil_di_tempat',
            'status' => 'dikonfirmasi_mitra',
        ]);

        PesananGuide::create([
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
            ->assertSee('Rencana Pertemuan')
            ->assertSee($mitra->nama_usaha)
            ->assertSee($mitra->alamat)
            ->assertDontSee('Tenda Premium');
    }

    public function test_admin_can_open_order_detail_and_regular_user_cannot(): void
    {
        $tourist = User::factory()->create(['role' => 'user', 'status' => 'active']);
        $admin = User::factory()->create(['role' => 'super_admin', 'status' => 'active']);
        $dest = $this->makeDestinasi();
        $itinerary = $this->makeItineraryModel($tourist, [$dest]);

        $pesanan = Pesanan::create([
            'user_id' => $tourist->id,
            'itinerary_id' => $itinerary->id,
            'tgl_pesan' => Carbon::today(),
            'total_bayar' => 100000,
            'status_pembayaran' => 'lunas',
            'status_pesanan' => 'terkonfirmasi',
            'metode_pertemuan' => 'titik_kumpul',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.pesanan.show', $pesanan))
            ->assertOk()
            ->assertSee('Pesanan #'.$pesanan->id);

        $this->actingAs($tourist)
            ->get(route('admin.pesanan.show', $pesanan))
            ->assertForbidden();
    }

    public function test_gear_with_hotel_pickup_stops_at_provider_without_delivery(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        $dest = $this->makeDestinasi();
        [$gear, $mitra] = $this->makeGear();

        $session = $this->checkoutSession([$dest], zona: 'dalam_gianyar');
        $session['selected_gears'] = [$gear->id => 1];

        $this->actingAs($user)
            ->withSession($session)
            ->post(route('pesanan.store'), [
                'metode_pertemuan' => 'jemput_hotel',
                'lokasi_penjemputan' => 'Ubud Aura Retreat, Jl. Raya Ubud',
            ])
            ->assertRedirect();

        $pesanan = Pesanan::latest('id')->firstOrFail();
        $pesanan->load(['items.mitra', 'itinerary.items.destinasi']);
        $plan = $pesanan->meetingPlan();

        $this->assertTrue($pesanan->isJemputHotel());
        $this->assertSame('Ubud Aura Retreat, Jl. Raya Ubud', $plan['pickup']);
        $this->assertNull($plan['meeting_point']);
        $this->assertStringContainsString('singgah ke gerai penyedia gear', $plan['headline']);
        $this->assertSame($mitra->nama_usaha, $plan['stops'][0]['nama_usaha']);

        // Skenario jemput_hotel tetap mengambil gear di gerai, bukan dikirim ke hotel.
        $this->assertSame('ambil_di_tempat', $pesanan->items->first()->metode_serah);
        $this->assertNotSame($mitra->nama_usaha, $plan['pickup']);
    }

    public function test_recalculate_schedule_and_duplicate_keep_start_distance(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        $dest = $this->makeDestinasi(['lat' => -8.5069, 'lng' => 115.2625]);

        $recalculated = app(ItineraryEditService::class)->recalculateSchedule(
            [[
                'id' => 1,
                'hari_ke' => 1,
                'urutan' => 1,
                'destinasi_id' => $dest->id,
                'durasi_menit' => 90,
            ]],
            [],
            '08:00',
            ['lat' => -8.5000, 'lng' => 115.2625],
        );

        $this->assertGreaterThan(0, (float) $recalculated[0]['jarak_dari_titik_awal_km']);

        $original = $this->makeItineraryModel($user, [$dest]);
        $original->items()->first()->update(['jarak_dari_titik_awal_km' => 3.5]);

        $duplicate = app(ItineraryEditService::class)->duplicateItinerary($original, $user);

        $this->assertSame($original->lokasi_awal_zona, $duplicate->lokasi_awal_zona);
        $this->assertEquals($original->lokasi_awal_lat, $duplicate->lokasi_awal_lat);
        $this->assertEquals($original->lokasi_awal_lng, $duplicate->lokasi_awal_lng);
        $this->assertEquals(3.5, $duplicate->items()->first()->jarak_dari_titik_awal_km);
    }

    public function test_snap_item_details_include_guide_gear_ticket_and_bundle_discount(): void
    {
        config([
            'midtrans.enabled' => true,
            'midtrans.client_key' => 'SB-Mid-client-test',
            'midtrans.server_key' => 'test-server-key',
            'midtrans.is_production' => false,
            'midtrans.snap_api_url' => 'https://app.sandbox.midtrans.com/snap/v1/transactions',
            'midtrans.expiry_hours' => 24,
        ]);

        Http::fake([
            'https://app.sandbox.midtrans.com/*' => Http::response([
                'token' => 'snap-token-mixed',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-mixed',
            ], 201),
        ]);

        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);
        $dest = $this->makeDestinasi(['nama' => 'Pura Berbayar', 'harga_tiket' => 50000]);
        [$gear] = $this->makeGear();

        $guideUser = User::factory()->create(['role' => 'tour_guide', 'status' => 'active']);
        $guide = TourGuide::create([
            'user_id' => $guideUser->id,
            'bahasa' => ['ID'],
            'spesialisasi' => ['alam'],
            'area_layanan' => 'Ubud',
            'tarif_per_hari' => 300000,
            'status_verifikasi' => 'approved',
        ]);
        GuideAvailability::create([
            'guide_id' => $guide->id,
            'tanggal' => Carbon::tomorrow()->toDateString(),
            'status' => 'tersedia',
        ]);

        $session = $this->checkoutSession([$dest]);
        $session['selected_gears'] = [$gear->id => 1];
        $session['selected_guide'] = $guide->id;
        $session['is_bundle'] = true;

        $this->actingAs($user)
            ->withSession($session)
            ->post(route('pesanan.store'), ['metode_pertemuan' => 'titik_kumpul'])
            ->assertRedirect();

        $pesanan = Pesanan::latest('id')->firstOrFail();

        // Guide 300000 + gear 25000 + deposit 10000 + tiket 100000 - diskon 10% dari 325000.
        $this->assertSame(402500, $pesanan->total_bayar);

        $this->actingAs($user)
            ->postJson(route('pesanan.snap', $pesanan))
            ->assertOk()
            ->assertJson(['token' => 'snap-token-mixed']);

        Http::assertSent(function ($request) use ($pesanan): bool {
            $items = $request->data()['item_details'] ?? [];
            $sum = array_sum(array_map(fn ($item) => $item['price'] * $item['quantity'], $items));

            return $sum === $pesanan->total_bayar
                && collect($items)->contains(fn ($item) => str_starts_with((string) $item['id'], 'GUIDE-') && $item['price'] === 300000)
                && collect($items)->contains(fn ($item) => str_starts_with((string) $item['id'], 'GEAR-') && $item['price'] === 25000)
                && collect($items)->contains(fn ($item) => str_starts_with((string) $item['id'], 'DEPOSIT-') && $item['price'] === 10000)
                && collect($items)->contains(fn ($item) => str_starts_with((string) $item['id'], 'TIKET-'.$pesanan->id.'-') && $item['price'] === 50000 && $item['quantity'] === 2)
                && collect($items)->contains(fn ($item) => $item['id'] === 'DISKON-BUNDLE' && $item['price'] === -32500);
        });
    }

    /**
     * @param  array<int, Destinasi>  $destinasis
     * @return array<string, mixed>
     */
    private function checkoutSession(array $destinasis, int $jumlahOrang = 2, string $zona = 'dalam_gianyar'): array
    {
        $items = [];

        foreach ($destinasis as $index => $destinasi) {
            $items[] = [
                'destinasi_id' => $destinasi->id,
                'id' => $destinasi->id,
                'slug' => $destinasi->slug,
                'slot' => $index === 0 ? 'pagi' : 'siang',
                'slot_label' => $index === 0 ? 'Pagi' : 'Siang',
                'jam_mulai' => $index === 0 ? '08:30' : '11:45',
                'jam_selesai' => $index === 0 ? '10:00' : '13:00',
                'durasi_menit' => 90,
                'destinasi' => [
                    'id' => $destinasi->id,
                    'nama' => $destinasi->nama,
                    'slug' => $destinasi->slug,
                    'harga_tiket' => $destinasi->harga_tiket,
                ],
            ];
        }

        return [
            'itinerary' => [
                'durasi' => 1,
                'jumlah_orang' => $jumlahOrang,
                'kategori' => ['sawah'],
                'tipe_traveler' => 'couple',
                'tingkat_fisik' => 'sedang',
                'lokasi_awal_nama' => 'Ubud Aura Retreat',
                'lokasi_awal_zona' => $zona,
                'lokasi_awal_lat' => -8.5069,
                'lokasi_awal_lng' => 115.2625,
                'seed' => 987654,
                'seed_dasar' => 987654,
                'jadwal' => [[
                    'hari_ke' => 1,
                    'tanggal' => Carbon::tomorrow()->toDateString(),
                    'items' => $items,
                ]],
            ],
            'preferensi' => [
                'tgl_berangkat' => Carbon::tomorrow()->toDateString(),
                'lokasi_awal_nama' => 'Ubud Aura Retreat',
                'lokasi_awal_zona' => $zona,
            ],
            'selected_gears' => [],
            'is_bundle' => false,
        ];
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
            'foto' => 'https://example.com/destinasi.jpg',
            'zona' => 'Ubud',
            'is_active' => true,
        ], $overrides));
    }

    /**
     * @param  array<int, Destinasi>  $destinasis
     */
    private function makeItineraryModel(User $user, array $destinasis): Itinerary
    {
        $itinerary = Itinerary::create([
            'user_id' => $user->id,
            'tgl_berangkat' => Carbon::tomorrow()->toDateString(),
            'tgl_pulang' => Carbon::tomorrow()->toDateString(),
            'durasi' => 1,
            'jumlah_orang' => 2,
            'kategori' => ['sawah'],
            'tipe_traveler' => 'couple',
            'tingkat_fisik' => 'sedang',
            'lokasi_awal_nama' => 'Ubud Aura Retreat',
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

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{0: TravelGear, 1: Mitra}
     */
    private function makeGear(array $overrides = []): array
    {
        $mitraUser = User::factory()->create(['role' => 'mitra', 'status' => 'active']);
        $mitra = Mitra::create([
            'user_id' => $mitraUser->id,
            'nama_usaha' => 'Toko Outdoor Ubud',
            'alamat' => 'Jl. Raya Ubud No. 10',
            'kecamatan' => 'Ubud',
            'status_verifikasi' => 'approved',
        ]);

        $category = GearCategory::create([
            'kode' => 'tenda-'.uniqid(),
            'nama' => 'Tenda',
            'sifat' => 'per_kelompok',
            'kelompok_per_unit' => 1,
        ]);

        $gear = TravelGear::create(array_merge([
            'mitra_id' => $mitra->id,
            'gear_category_id' => $category->id,
            'nama_barang' => 'Tenda Camping',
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
