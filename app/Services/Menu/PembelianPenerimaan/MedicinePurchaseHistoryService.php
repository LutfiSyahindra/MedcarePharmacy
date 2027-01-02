<?php

namespace App\Services\Menu\PembelianPenerimaan;

use App\Models\MasterObatModel;
use App\Support\TieredDiscount;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class MedicinePurchaseHistoryService
{
    public function get(?MasterObatModel $medicine, array $branchIds, int $page = 1, string $search = '', ?int $distributorId = null): array
    {
        $search = trim($search);
        $pattern = $this->searchPattern($search);
        $history = $this->postedHistoryQuery($branchIds)
            ->leftJoin('satuans as stock_units', 'stock_units.id', '=', 'medicines.satuan_id')
            ->leftJoin('branches', 'branches.id', '=', 'orders.branch_id')
            ->when($medicine, fn ($query) => $query->where('details.obat_id', $medicine->id))
            ->when($distributorId, fn ($query) => $query->where('receipts.distributor_id', $distributorId))
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($pattern) {
                $query->whereRaw("LOWER(medicines.nama_obat) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(medicines.kode_obat) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(suppliers.nama) LIKE ? ESCAPE '!'", [$pattern]);
            }))
            ->select([
                'details.*', 'receipts.distributor_id', 'receipts.nomor_penerimaan', 'receipts.nomor_faktur',
                'receipts.tanggal_penerimaan', 'orders.no_po', 'suppliers.nama as supplier_name',
                'suppliers.jenis_mitra as supplier_type',
                'branches.name as branch_name',
                'medicines.nama_obat as medicine_name', 'medicines.kode_obat as medicine_code',
                'stock_units.nama as medicine_stock_unit',
            ])
            ->orderByDesc('receipts.tanggal_penerimaan')
            ->orderByDesc('receipts.id')
            ->orderByDesc('details.id')
            ->paginate(10, ['*'], 'page', $page);

        return [
            'medicine' => $medicine ? [
                'id' => $medicine->id,
                'code' => $medicine->kode_obat,
                'name' => $medicine->nama_obat,
            ] : null,
            'search' => $search,
            'data' => collect($history->items())->map(function ($detail) {
                $qty = (float) $detail->qty_diterima;
                $price = (float) $detail->harga_beli;
                $gross = round($qty * $price, 2);
                $discounts = TieredDiscount::percentages($detail->diskon_1, $detail->diskon_2, $detail->diskon_3);
                // Older receipts may only have the single discount percentage.
                if (array_sum($discounts) === 0.0) {
                    $discounts[0] = TieredDiscount::normalize($detail->diskon);
                }
                $discount = (float) $detail->nilai_diskon > 0
                    ? min($gross, (float) $detail->nilai_diskon)
                    : TieredDiscount::discountAmount($gross, ...$discounts);
                $netPrice = max(0, $gross - $discount) / $qty;
                $conversion = (float) $detail->konversi_satuan;
                $stockQty = (float) $detail->qty_diterima_stok;
                $stockUnit = $detail->satuan_stok ?: $detail->medicine_stock_unit;
                $purchaseUnit = $detail->satuan_beli ?: ($conversion <= 1 ? $stockUnit : null);

                return [
                    'id' => (int) $detail->id,
                    'medicine_id' => (int) $detail->obat_id,
                    'medicine_name' => $detail->medicine_name,
                    'medicine_code' => $detail->medicine_code,
                    'date' => $detail->tanggal_penerimaan,
                    'supplier' => $detail->supplier_name ?: 'Pemasok tidak tersedia',
                    'supplier_id' => $detail->distributor_id ? (int) $detail->distributor_id : null,
                    'can_create_po' => $detail->supplier_type === 'distributor' && $conversion > 0,
                    'branch' => $detail->branch_name,
                    'receipt_number' => $detail->nomor_penerimaan,
                    'invoice_number' => $detail->nomor_faktur,
                    'po_number' => $detail->no_po,
                    'batch' => $detail->no_batch,
                    'quantity' => $qty,
                    'purchase_unit' => $purchaseUnit ?: 'Satuan beli',
                    'stock_unit' => $stockUnit,
                    'conversion' => $conversion,
                    'price' => $price,
                    'discounts' => $discounts,
                    'effective_discount' => $gross > 0 ? round($discount / $gross * 100, 2) : 0,
                    'discount_per_unit' => round($discount / $qty, 2),
                    'discount_total' => round($discount, 2),
                    'net_price' => round($netPrice, 2),
                    'net_stock_price' => $stockQty > 0
                        ? round(max(0, $gross - $discount) / $stockQty, 2)
                        : ($conversion > 0 ? round($netPrice / $conversion, 2) : null),
                    'tax_percent' => (float) $detail->ppn,
                ];
            })->values()->all(),
            'pagination' => [
                'current_page' => $history->currentPage(),
                'last_page' => $history->lastPage(),
                'total' => $history->total(),
                'from' => $history->firstItem(),
                'to' => $history->lastItem(),
            ],
        ];
    }

    public function options(string $type, array $branchIds, string $search = '', int $page = 1): array
    {
        $table = $type === 'medicine' ? 'medicines' : 'suppliers';
        $name = $type === 'medicine' ? 'nama_obat' : 'nama';
        $code = $type === 'medicine' ? 'kode_obat' : 'kode';
        $pattern = $this->searchPattern(trim($search));
        $options = $this->postedHistoryQuery($branchIds)
            ->whereNotNull("$table.id")
            ->when(trim($search) !== '', fn ($query) => $query->where(function ($query) use ($table, $name, $code, $pattern) {
                $query->whereRaw("LOWER($table.$name) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER($table.$code) LIKE ? ESCAPE '!'", [$pattern]);
            }))
            ->select(["$table.id", "$table.$name as name", "$table.$code as code"])
            ->distinct()
            ->orderBy("$table.$name")
            ->orderBy("$table.id")
            ->simplePaginate(20, ['*'], 'page', $page);

        return [
            'results' => collect($options->items())->map(fn ($option) => [
                'id' => (int) $option->id,
                'text' => $option->code ? $option->code.' - '.$option->name : $option->name,
            ])->values()->all(),
            'pagination' => ['more' => $options->hasMorePages()],
        ];
    }

    private function postedHistoryQuery(array $branchIds): Builder
    {
        return DB::table('penerimaan_barang_detail as details')
            ->join('penerimaan_barang as receipts', 'receipts.id', '=', 'details.penerimaan_barang_id')
            ->join('purchase_orders as orders', 'orders.id', '=', 'receipts.purchase_order_id')
            ->join('master_obats as medicines', 'medicines.id', '=', 'details.obat_id')
            ->leftJoin('distributors as suppliers', 'suppliers.id', '=', 'receipts.distributor_id')
            ->whereIn('orders.branch_id', $branchIds)
            ->where('receipts.status', 'posted')
            ->where('details.qty_diterima', '>', 0);
    }

    private function searchPattern(string $search): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)).'%';
    }
}
