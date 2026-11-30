<?php

namespace App\Services\Payment;

use App\Models\Destinasi;
use App\Models\TourGuide;
use App\Models\TravelGear;

class PesananPricingService
{
    /**
     * Hitung seluruh komponen harga pesanan dari database.
     * Nilai dari request client tidak pernah dipercaya.
     *
     * @param  array<string, mixed>  $itinerary
     * @param  array<int|string, int>  $selectedGears
     * @return array{
     *     guide: array<string, mixed>|null,
     *     guide_cost: int,
     *     gear_details: array<int, array<string, mixed>>,
     *     gear_cost: int,
     *     deposit_cost: int,
     *     tiket_details: array<int, array<string, mixed>>,
     *     tiket_cost: int,
     *     discount: int,
     *     total: int
     * }
     */
    public function calculate(
        array $itinerary,
        ?int $selectedGuideId,
        array $selectedGears,
        bool $isBundle,
    ): array {
        $durasi = max(1, (int) ($itinerary['durasi'] ?? 1));

        $guide = null;
        $guideCost = 0;

        if ($selectedGuideId) {
            $guideModel = TourGuide::with('user')->find($selectedGuideId);

            if ($guideModel) {
                $guideCost = (int) $guideModel->tarif_per_hari * $durasi;

                $guide = [
                    'id' => $guideModel->id,
                    'nama' => $guideModel->user->nama ?? $guideModel->user->name,
                    'foto' => $guideModel->foto,
                    'rating' => $guideModel->rating_avg,
                    'bahasa' => implode(', ', (array) $guideModel->bahasa),
                    'tarif' => $guideModel->tarif_per_hari,
                    'area_layanan' => $guideModel->area_layanan,
                ];
            }
        }

        $gearCost = 0;
        $depositCost = 0;
        $gearDetails = [];

        if ($selectedGears !== []) {
            $gears = TravelGear::with(['category', 'mitra'])
                ->whereIn('id', array_keys($selectedGears))
                ->get();

            foreach ($gears as $gearModel) {
                $qty = max(0, (int) ($selectedGears[$gearModel->id] ?? 0));

                if ($qty === 0) {
                    continue;
                }

                $unitPrice = $gearModel->tipe === 'sewa'
                    ? (int) $gearModel->harga * $durasi
                    : (int) $gearModel->harga;

                $subtotal = $unitPrice * $qty;
                $itemDeposit = $gearModel->tipe === 'sewa'
                    ? (int) $gearModel->deposit * $qty
                    : 0;

                $gearCost += $subtotal;
                $depositCost += $itemDeposit;

                $gearDetails[] = [
                    'id' => $gearModel->id,
                    'nama_barang' => $gearModel->nama_barang,
                    'tipe' => $gearModel->tipe,
                    'harga' => $gearModel->harga,
                    'deposit' => $gearModel->deposit,
                    'jumlah' => $qty,
                    'subtotal' => $subtotal,
                    'deposit_total' => $itemDeposit,
                    'mitra_nama' => $gearModel->mitra?->nama_usaha ?? 'Mitra Gianyar',
                    'mitra_alamat' => $gearModel->mitra?->alamat,
                    'mitra_kecamatan' => $gearModel->mitra?->kecamatan,
                ];
            }
        }

        $tiketDetails = $this->calculateTickets($itinerary);
        $tiketCost = (int) array_sum(array_column($tiketDetails, 'subtotal'));

        $subtotal = $guideCost + $gearCost;

        $discount = $isBundle && $subtotal > 0
            ? (int) round($subtotal * (float) config('gianyar.bundle_discount', 0.10))
            : 0;

        return [
            'guide' => $guide,
            'guide_cost' => $guideCost,
            'gear_details' => $gearDetails,
            'gear_cost' => $gearCost,
            'deposit_cost' => $depositCost,
            'tiket_details' => $tiketDetails,
            'tiket_cost' => $tiketCost,
            'discount' => $discount,
            'total' => max(0, $subtotal + $depositCost + $tiketCost - $discount),
        ];
    }

    /**
     * Hitung estimasi tiket per destinasi unik pada itinerary.
     * Harga master selalu dibaca ulang dari database.
     *
     * @param  array<string, mixed>  $itinerary
     * @return array<int, array<string, mixed>>
     */
    protected function calculateTickets(array $itinerary): array
    {
        $jumlahOrang = max(1, (int) ($itinerary['jumlah_orang'] ?? 1));
        $kunjungan = [];

        foreach ((array) ($itinerary['jadwal'] ?? []) as $day) {
            foreach ((array) ($day['items'] ?? []) as $item) {
                $destinasiId = (int) ($item['destinasi_id'] ?? $item['destinasi']['id'] ?? $item['id'] ?? 0);

                if ($destinasiId <= 0 || isset($kunjungan[$destinasiId])) {
                    continue;
                }

                $kunjungan[$destinasiId] = [
                    'hari_ke' => (int) ($day['hari_ke'] ?? 1),
                    'tanggal' => $day['tanggal'] ?? null,
                    'jam_mulai' => $item['jam_mulai'] ?? null,
                ];
            }
        }

        if ($kunjungan === []) {
            return [];
        }

        $destinasi = Destinasi::whereIn('id', array_keys($kunjungan))->get()->keyBy('id');
        $rows = [];

        foreach ($kunjungan as $destinasiId => $meta) {
            $dest = $destinasi->get($destinasiId);

            if (! $dest) {
                continue;
            }

            $hargaSatuan = (int) $dest->harga_tiket;

            $rows[] = [
                'destinasi_id' => $dest->id,
                'nama_destinasi' => $dest->nama,
                'hari_ke' => $meta['hari_ke'],
                'tanggal' => $meta['tanggal'],
                'jam_mulai' => $meta['jam_mulai'],
                'harga_satuan' => $hargaSatuan,
                'jumlah_orang' => $jumlahOrang,
                'subtotal' => $hargaSatuan * $jumlahOrang,
                'gratis' => $hargaSatuan === 0,
            ];
        }

        return $rows;
    }
}
