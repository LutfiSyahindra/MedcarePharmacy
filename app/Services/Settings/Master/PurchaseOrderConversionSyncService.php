<?php

namespace App\Services\Settings\Master;

use App\Models\KonversiSatuanModel;
use App\Models\Menu\PembelianPenerimaan\PembelianDetailModel;
use App\Models\Menu\PembelianPenerimaan\PembelianModel;
use App\Models\Menu\PembelianPenerimaan\PenerimaanBarangDetailModel;
use App\Models\Menu\PembelianPenerimaan\PenerimaanBarangModel;
use App\Services\Menu\Stok\StockService;
use App\Support\TieredDiscount;
use Illuminate\Support\Facades\DB;

class PurchaseOrderConversionSyncService
{
    public function __construct(private readonly StockService $stockService) {}

    public function synchronize(array $medicineIds, array $branchIds): array
    {
        return DB::transaction(function () use ($medicineIds, $branchIds) {
            $summary = [
                'updated_items' => 0, 'updated_orders' => 0, 'protected_items' => 0, 'ambiguous_items' => 0,
                'updated_receipt_items' => 0, 'updated_receipts' => 0, 'adjusted_stock_items' => 0,
            ];
            $conversions = KonversiSatuanModel::with(['satuan', 'obat.satuan'])
                ->whereIn('obat_id', $medicineIds)->orderBy('id')->lockForUpdate()->get()->groupBy('obat_id');
            $orders = PembelianModel::whereIn('branch_id', $branchIds)
                ->whereHas('details', fn ($query) => $query->whereIn('obat_id', $medicineIds))
                ->orderBy('id')->lockForUpdate()->get();
            $updatedReceipts = [];
            $postedCorrections = [];

            foreach ($orders as $order) {
                // Use the same PO lock as receiving, including for completed orders.
                $receipts = PenerimaanBarangModel::where('purchase_order_id', $order->id)
                    ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $details = PembelianDetailModel::where('purchase_order_id', $order->id)
                    ->whereIn('obat_id', $medicineIds)->orderBy('id')->lockForUpdate()->get();
                $updatedOrder = false;

                foreach ($details as $detail) {
                    $units = $conversions->get($detail->obat_id, collect());
                    $conversion = $units->firstWhere('id', $detail->satuan_konversi);
                    if (! $detail->satuan_konversi) {
                        $defaults = $units->filter(fn ($unit) => (int) $unit->is_default === 1);
                        $conversion = $defaults->count() === 1 ? $defaults->first() : ($units->count() === 1 ? $units->first() : null);
                    }
                    if (! $conversion || (int) $conversion->konversi < 1 || ! $conversion->satuan) {
                        $summary['ambiguous_items']++;

                        continue;
                    }

                    if ((int) $detail->satuan_konversi !== (int) $conversion->id) {
                        $detail->update(['satuan_konversi' => $conversion->id]);
                    }
                    $summary['updated_items']++;
                    $updatedOrder = true;

                    $receiptDetails = PenerimaanBarangDetailModel::where('purchase_order_detail_id', $detail->id)
                        ->where('obat_id', $detail->obat_id)->whereIn('penerimaan_barang_id', $receipts->keys())
                        ->orderBy('id')->lockForUpdate()->get();
                    foreach ($receiptDetails as $receiptDetail) {
                        $receipt = $receipts->get($receiptDetail->penerimaan_barang_id);
                        $original = clone $receiptDetail;
                        $factor = (int) $conversion->konversi;
                        $stockQty = round((float) $receiptDetail->qty_diterima * $factor, 2);
                        $snapshot = [
                            'qty_po' => (float) $detail->qty,
                            'konversi_satuan' => $factor,
                            'satuan_beli' => $conversion->satuan->nama,
                            'satuan_stok' => $conversion->obat?->satuan?->nama ?: 'PCS',
                            'qty_diterima_stok' => $stockQty,
                            'harga_beli_stok' => $this->stockPurchasePrice($receipt, $receiptDetail, $stockQty, $factor),
                            'biaya_lain_stok' => $stockQty > 0 ? round((float) $receiptDetail->alokasi_biaya_lain / $stockQty, 2) : 0,
                        ];

                        if (! $this->snapshotChanged($receiptDetail, $snapshot)) {
                            continue;
                        }
                        $receiptDetail->fill($snapshot);

                        if ($receipt->status === 'posted') {
                            $postedCorrections[] = ['receipt' => $receipt, 'detail' => $receiptDetail, 'original' => $original, 'branch_id' => (int) $order->branch_id];
                        } else {
                            $receiptDetail->save();
                        }
                        $summary['updated_receipt_items']++;
                        $updatedReceipts[$receipt->id] = true;
                    }
                }
                $summary['updated_orders'] += (int) $updatedOrder;
            }
            $summary['adjusted_stock_items'] = $this->stockService->correctReceiptConversions($postedCorrections);
            foreach ($postedCorrections as $correction) {
                $correction['detail']->save();
            }
            $summary['updated_receipts'] = count($updatedReceipts);

            return $summary;
        }, 3);
    }

    private function snapshotChanged(PenerimaanBarangDetailModel $detail, array $snapshot): bool
    {
        foreach ($snapshot as $field => $value) {
            $stored = $detail->getAttribute($field);
            if (in_array($field, ['satuan_beli', 'satuan_stok'], true)) {
                if ($stored !== $value) {
                    return true;
                }
            } elseif (abs((float) $stored - (float) $value) > 0.00001) {
                return true;
            }
        }

        return false;
    }

    private function stockPurchasePrice(PenerimaanBarangModel $receipt, PenerimaanBarangDetailModel $detail, float $stockQty, int $factor): float
    {
        $batchRecipient = $detail->stok_batch_id
            ? DB::table('stok_batches')->where('id', $detail->stok_batch_id)->lockForUpdate()->value('diskon_untuk')
            : null;
        $recipient = $batchRecipient ?: $receipt->diskon_untuk;
        if ($stockQty <= 0) {
            return 0;
        }
        if (! in_array($recipient, ['pasien', 'apotek'], true) || ($receipt->status !== 'posted' && ! $receipt->posted_at)) {
            return round((float) $detail->harga_beli / $factor, 2);
        }

        $subtotal = (float) $detail->subtotal;
        if ($subtotal <= 0) {
            $subtotal = (float) $detail->qty_diterima * (float) $detail->harga_beli;
        }
        if ($recipient === 'pasien') {
            $discount = (float) $detail->nilai_diskon;
            if ($discount <= 0) {
                $discount = TieredDiscount::discountAmount($subtotal, $detail->diskon_1, $detail->diskon_2, $detail->diskon_3);
            }
            $subtotal = max(0, $subtotal - $discount);
        }

        return round($subtotal / $stockQty, 2);
    }
}
