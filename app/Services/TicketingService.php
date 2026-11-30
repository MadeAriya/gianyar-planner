<?php

namespace App\Services;

use App\Models\Pesanan;
use Illuminate\Support\Str;

class TicketingService
{
    /**
     * Tambahkan kode referensi unik pada setiap baris tiket.
     * Snapshot disimpan di pesanans.rincian_tiket sehingga riwayat harga
     * tetap aman meskipun harga master destinasi berubah.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    public function withReferences(int $pesananId, array $rows): array
    {
        $usedCodes = [];

        return array_map(function (array $row) use ($pesananId, &$usedCodes): array {
            do {
                $code = $this->referenceCode($pesananId, (int) ($row['destinasi_id'] ?? 0));
            } while (isset($usedCodes[$code]));

            $usedCodes[$code] = true;

            $row['kode_referensi'] = $code;
            $row['label'] = $this->label($row);

            return $row;
        }, $rows);
    }

    /**
     * Kode referensi e-tiket unik secara global. Pengecekan ke database
     * mencegah tabrakan dengan referensi pesanan lain (probabilitas kecil,
     * tetapi harus tetap aman untuk riwayat tiket).
     */
    public function referenceCode(int $pesananId, int $destinasiId): string
    {
        do {
            $code = sprintf('TKT-%d-%d-%s', $pesananId, $destinasiId, strtoupper(Str::random(6)));
        } while (Pesanan::whereJsonContains('rincian_tiket', ['kode_referensi' => $code])->exists());

        return $code;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public function label(array $row): string
    {
        return ((int) ($row['harga_satuan'] ?? 0)) > 0
            ? 'Tiket Masuk'
            : 'Gratis / Tanpa Tiket';
    }
}
