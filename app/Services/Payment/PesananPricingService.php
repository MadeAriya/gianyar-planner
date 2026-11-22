<?php

namespace App\Services\Payment;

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
                ];
            }
        }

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
            'discount' => $discount,
            'total' => max(0, $subtotal + $depositCost - $discount),
        ];
    }
}
