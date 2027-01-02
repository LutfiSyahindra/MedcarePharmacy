<?php

namespace App\Services\Menu\Stok;

use App\Models\GolonganModel;
use App\Models\MainGolonganModel;
use App\Models\MasterObatModel;
use App\Models\Menu\Stok\RiwayatHargaModel;
use App\Models\Menu\Stok\StokBatchModel;
use App\Models\SubGolonganModel;
use App\Support\BranchAccess;
use App\Support\StockDiscountRecipient;
use App\Support\TieredDiscount;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StockDiscountRecipientService
{
    public const LEVELS = [
        'golongan' => 'Golongan', 'main_golongan' => 'Main Golongan',
        'sub_golongan' => 'Sub Golongan', 'obat' => 'Barang',
    ];

    public const MODELS = [
        'golongan' => GolonganModel::class, 'main_golongan' => MainGolonganModel::class,
        'sub_golongan' => SubGolonganModel::class, 'obat' => MasterObatModel::class,
    ];

    public function __construct(private readonly StockService $stockService) {}

    public function references(string $level, string $search): array
    {
        $model = self::MODELS[$level];
        $name = $level === 'obat' ? 'nama_obat' : 'nama';
        $code = $level === 'obat' ? 'kode_obat' : 'kode';

        return $model::query()
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where($name, 'like', '%'.$search.'%')->orWhere($code, 'like', '%'.$search.'%')))
            ->orderBy($name)->limit(50)->get(['id', $name, $code])
            ->map(fn ($item) => ['id' => $item->id, 'text' => trim($item->$code.' - '.$item->$name, ' -')])->all();
    }

    public function preview(array $data): array
    {
        return $this->buildPreview($this->targets($data, false), $data);
    }

    public function apply(array $data): array
    {
        return DB::transaction(function () use ($data) {
            $batches = $this->targets($data, true);
            $preview = $this->buildPreview($batches, $data);
            if (! hash_equals($preview['preview_token'], $data['preview_token'])) {
                throw ValidationException::withMessages(['preview_token' => 'Stok atau harga berubah. Muat ulang pratinjau sebelum menyimpan.']);
            }
            if ($batches->isEmpty()) {
                throw ValidationException::withMessages(['reference_ids' => 'Tidak ada stok tersedia dari penerimaan terposting untuk target ini.']);
            }

            $operationId = (string) Str::uuid();
            foreach ($preview['rows'] as $row) {
                if (! $row['changed']) {
                    continue;
                }
                $batch = $batches->get($row['id']);
                $batch->fill([
                    'diskon_untuk' => $data['diskon_untuk'], 'diskon' => 0,
                    'harga_beli' => $row['after']['harga_beli'], 'harga_jual' => $row['after']['harga_jual'],
                ])->save();
                DB::table('stock_discount_adjustments')->insert([
                    'operation_id' => $operationId, 'stok_batch_id' => $batch->id,
                    'branch_id' => $batch->branch_id, 'obat_id' => $batch->obat_id,
                    'before' => json_encode($row['before']), 'after' => json_encode($row['after']),
                    'scope' => json_encode(['tingkat' => $data['tingkat'], 'reference_ids' => $data['reference_ids']]),
                    'reason' => $data['alasan'], 'changed_by' => Auth::id(), 'created_at' => now(),
                ]);
                RiwayatHargaModel::create([
                    'obat_id' => $batch->obat_id, 'stok_batch_id' => $batch->id,
                    'harga_jual_lama' => $row['before']['harga_jual'], 'harga_jual_baru' => $row['after']['harga_jual'],
                    'alasan' => 'Penerima diskon barang terposting: '.StockDiscountRecipient::LABELS[$row['before']['diskon_untuk']]
                        .' menjadi '.StockDiscountRecipient::LABELS[$data['diskon_untuk']].'. HPP per '.$row['satuan'].' '
                        .number_format($row['before']['harga_beli'], 2, ',', '.').' menjadi '.number_format($row['after']['harga_beli'], 2, ',', '.')
                        .($row['manual_price'] ? '. Harga jual manual dipertahankan.' : '. Harga jual mengikuti faktor margin batch.')
                        .' '.$data['alasan'],
                    'changed_by' => Auth::id(), 'created_at' => now(),
                ]);
            }

            return ['operation_id' => $operationId, ...$preview['summary']];
        }, 3);
    }

    private function targets(array $data, bool $lock): Collection
    {
        $query = BranchAccess::scope(StokBatchModel::query())
            ->where('branch_id', $data['branch_id'])->where('qty', '>', 0)
            ->whereHas('latestPostedReceiptDetail')
            ->with(['obat.satuan', 'obat.konversiSatuan.satuan', 'latestPostedReceiptDetail.penerimaanBarang.purchaseOrder'])
            ->orderBy('id');
        if ($data['tingkat'] === 'obat') {
            $query->whereIn('obat_id', $data['reference_ids']);
        } else {
            $query->whereHas('obat', fn ($query) => $query->whereIn($data['tingkat'].'_id', $data['reference_ids']));
        }

        return ($lock ? $query->lockForUpdate() : $query)->get()->keyBy('id');
    }

    private function buildPreview(Collection $batches, array $data): array
    {
        $rows = $batches->map(fn ($batch) => $this->previewRow($batch, $data['diskon_untuk']))->values();
        $fingerprint = [
            'user_id' => Auth::id(), 'branch_id' => $data['branch_id'], 'tingkat' => $data['tingkat'],
            'reference_ids' => collect($data['reference_ids'])->map(fn ($id) => (int) $id)->sort()->values()->all(),
            'diskon_untuk' => $data['diskon_untuk'], 'rows' => $rows->all(),
        ];

        return [
            'preview_token' => hash('sha256', json_encode($fingerprint)),
            'rows' => $rows->all(),
            'summary' => [
                'product_count' => $batches->pluck('obat_id')->unique()->count(), 'batch_count' => $rows->count(),
                'changed_count' => $rows->where('changed', true)->count(),
                'manual_price_count' => $rows->where('changed', true)->where('manual_price', true)->count(),
            ],
        ];
    }

    private function previewRow(StokBatchModel $batch, string $recipient): array
    {
        $detail = $batch->latestPostedReceiptDetail;
        if ((int) $detail->obat_id !== (int) $batch->obat_id
            || (int) $detail->penerimaanBarang->purchaseOrder?->branch_id !== (int) $batch->branch_id) {
            throw ValidationException::withMessages(['reference_ids' => 'Sumber penerimaan batch '.$batch->no_batch.' tidak sesuai dengan barang atau cabangnya.']);
        }
        $stockQty = (float) $detail->qty_diterima_stok;
        if ($stockQty <= 0) {
            $stockQty = (float) $detail->qty_diterima * max(1, (float) $detail->konversi_satuan);
        }
        if ($stockQty <= 0) {
            throw ValidationException::withMessages(['reference_ids' => 'Qty penerimaan pada batch '.$batch->no_batch.' tidak valid.']);
        }
        $subtotal = (float) $detail->subtotal;
        if ($subtotal <= 0) {
            $subtotal = (float) $detail->qty_diterima * (float) $detail->harga_beli;
        }
        $discount = (float) $detail->nilai_diskon;
        if ($discount <= 0) {
            $discount = max((float) $detail->diskon_1, (float) $detail->diskon_2, (float) $detail->diskon_3) > 0
                ? TieredDiscount::discountAmount($subtotal, $detail->diskon_1, $detail->diskon_2, $detail->diskon_3)
                : $subtotal * min(100, max(0, (float) $detail->diskon)) / 100;
        }
        $newCost = round(max(0, $subtotal - ($recipient === 'pasien' ? $discount : 0)) / $stockQty, 2);
        $oldCost = (float) $batch->harga_beli;
        $oldPrice = (float) $batch->harga_jual;
        $factor = (float) $batch->margin_factor;
        $tax = 1 + max(0, (float) $batch->ppn) / 100;
        $otherCost = max(0, (float) $batch->biaya_lain);
        $marginPrice = round($oldCost * (1 - min(100, max(0, (float) $batch->diskon)) / 100) * $tax * $factor + $otherCost, 2);
        $manual = $batch->margin_factor === null || abs($oldPrice - $marginPrice) > 0.005;
        $newPrice = $manual ? $oldPrice : round($newCost * $tax * $factor + $otherCost, 2);
        if (! is_finite($newCost) || ! is_finite($newPrice) || $newCost > 9999999999999.99 || $newPrice > 9999999999999.99) {
            throw ValidationException::withMessages(['reference_ids' => 'Harga hasil perhitungan batch '.$batch->no_batch.' melebihi batas penyimpanan.']);
        }
        $before = [
            'diskon_untuk' => StockDiscountRecipient::forBatch($batch), 'harga_beli' => $oldCost,
            'harga_jual' => $oldPrice, 'diskon' => (float) $batch->diskon,
            'qty' => (float) $batch->qty, 'biaya_lain' => $otherCost, 'ppn' => (float) $batch->ppn,
            'margin_factor' => $batch->margin_factor, 'harga_jual_satuan' => $batch->harga_jual_satuan,
        ];
        $after = [...$before, 'diskon_untuk' => $recipient, 'harga_beli' => $newCost, 'harga_jual' => $newPrice, 'diskon' => 0.0];
        if ($before['diskon_untuk'] === $recipient) {
            $after = $before;
        }
        $nextBatch = clone $batch;
        $nextBatch->fill(['harga_beli' => $after['harga_beli'], 'harga_jual' => $after['harga_jual']]);

        return [
            'id' => $batch->id, 'obat_id' => $batch->obat_id, 'nama_obat' => $batch->obat->nama_obat,
            'kode_obat' => $batch->obat->kode_obat, 'no_batch' => $batch->no_batch,
            'satuan' => $batch->obat->satuan?->nama ?: 'satuan stok', 'nomor_penerimaan' => $detail->penerimaanBarang->nomor_penerimaan,
            'receipt_detail_id' => $detail->id, 'updated_at' => $batch->getRawOriginal('updated_at'),
            'before' => $before, 'after' => $after, 'manual_price' => $manual,
            'changed' => $before !== $after,
            'units_before' => $this->stockService->batchSellingUnits($batch),
            'units_after' => $this->stockService->batchSellingUnits($nextBatch),
        ];
    }
}
