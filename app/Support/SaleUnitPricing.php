<?php

namespace App\Support;

use App\Models\MasterObatModel;
use App\Models\Menu\Stok\StokBatchModel;

class SaleUnitPricing
{
    public static function units(MasterObatModel $obat): array
    {
        $obat->loadMissing(['satuan', 'konversiSatuan.satuan']);
        $units = collect();

        if ($obat->satuan_id && $obat->satuan) {
            $units->push([
                'satuan_id' => (int) $obat->satuan_id,
                'nama' => $obat->satuan->nama,
                'konversi' => 1.0,
                'is_default' => true,
            ]);
        }

        foreach ($obat->konversiSatuan as $conversion) {
            if (! $conversion->satuan_id || ! $conversion->satuan
                || $units->contains(fn ($unit) => (int) $unit['satuan_id'] === (int) $conversion->satuan_id)) {
                continue;
            }

            $units->push([
                'satuan_id' => (int) $conversion->satuan_id,
                'nama' => $conversion->satuan->nama,
                'konversi' => max(1, (float) $conversion->konversi),
                'is_default' => (bool) $conversion->is_default,
            ]);
        }

        return $units->sortBy('konversi')->values()->all();
    }

    public static function price(StokBatchModel $batch, array $unit): float
    {
        $prices = $batch->harga_jual_satuan ?? [];

        return round((float) ($prices[$unit['satuan_id']] ?? ((float) $batch->harga_jual * $unit['konversi'])), 2);
    }
}
