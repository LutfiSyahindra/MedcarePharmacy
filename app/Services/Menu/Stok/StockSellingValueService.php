<?php

namespace App\Services\Menu\Stok;

use App\Models\Menu\Stok\StokBatchModel;
use App\Support\SaleUnitPricing;
use Illuminate\Database\Eloquent\Builder;

class StockSellingValueService
{
    public function forBatch(StokBatchModel $batch): array
    {
        $medicine = $batch->obat;
        $stockUnit = $medicine?->satuan?->nama ?: 'Satuan stok';
        $units = $medicine ? SaleUnitPricing::units($medicine) : [];
        if ($units === []) {
            $units = [['satuan_id' => 0, 'nama' => $stockUnit, 'konversi' => 1]];
        }

        return array_map(function ($unit) use ($batch, $medicine, $stockUnit) {
            $quantity = max(0, (float) $batch->qty) / $unit['konversi'];

            return [
                'satuan_id' => (int) $unit['satuan_id'],
                'nama' => $unit['nama'],
                'is_stock' => ! $medicine?->satuan_id || (int) $unit['satuan_id'] === (int) $medicine->satuan_id,
                'qty_satuan' => $quantity,
                'satuan_stok' => $stockUnit,
                'nilai_jual' => round($quantity * SaleUnitPricing::price($batch, $unit), 2),
            ];
        }, $units);
    }

    public function summarize(Builder $batches): array
    {
        $byMedicine = [];
        $summary = [];
        $medicineIds = [];
        $stockUnitNames = [];
        $batches = (clone $batches)->setEagerLoads([])
            ->with(['obat:id,satuan_id', 'obat.satuan:id,nama', 'obat.konversiSatuan.satuan'])
            ->select(['stok_batches.id', 'obat_id', 'qty', 'harga_jual', 'harga_jual_satuan'])
            ->reorder();

        foreach ($batches->lazyById(200, 'stok_batches.id', 'id') as $batch) {
            foreach ($this->forBatch($batch) as $value) {
                $key = $value['is_stock'] ? 'stock' : 'unit:'.$value['satuan_id'];
                $byMedicine[$batch->obat_id][$key] ??= [...$value, 'qty_satuan' => 0, 'nilai_jual' => 0];
                $byMedicine[$batch->obat_id][$key]['qty_satuan'] += $value['qty_satuan'];
                $byMedicine[$batch->obat_id][$key]['nilai_jual'] = round($byMedicine[$batch->obat_id][$key]['nilai_jual'] + $value['nilai_jual'], 2);

                $summary[$key] ??= [...$value, 'nama' => $value['is_stock'] ? 'Eceran / satuan stok' : $value['nama'], 'qty_satuan' => null, 'nilai_jual' => 0];
                $summary[$key]['nilai_jual'] = round($summary[$key]['nilai_jual'] + $value['nilai_jual'], 2);
                $medicineIds[$key][$batch->obat_id] = true;
                if ($value['is_stock']) {
                    $stockUnitNames[$value['nama']] = true;
                }
            }
        }

        foreach ($summary as $key => &$value) {
            $value['jumlah_barang'] = count($medicineIds[$key]);
            if ($value['is_stock'] && count($stockUnitNames) === 1) {
                $value['nama'] = array_key_first($stockUnitNames);
            }
        }
        unset($value);

        return [
            'by_medicine' => array_map(fn ($values) => array_values($values), $byMedicine),
            'summary' => array_values($summary),
        ];
    }
}
