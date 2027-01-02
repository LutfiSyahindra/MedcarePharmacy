<?php

namespace App\Services\Menu\Penjualan;

use App\Models\BranchModel;
use App\Models\MasterObatModel;
use App\Models\Menu\Penjualan\CashierCashMovementModel;
use App\Models\Menu\Penjualan\CashierShiftModel;
use App\Models\Menu\Penjualan\PenjualanPaymentModel;
use App\Models\Menu\Penjualan\PenjualanTransactionBatchModel;
use App\Models\Menu\Penjualan\PenjualanTransactionDetailModel;
use App\Models\Menu\Penjualan\PenjualanTransactionModel;
use App\Models\Menu\Stok\StokBatchModel;
use App\Models\PatientModel;
use App\Models\User;
use App\Services\Menu\Stok\StockService;
use App\Services\Settings\Auth\RoleSettingService;
use App\Support\SaleUnitPricing;
use App\Support\StockOpnameAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PenjualanPosService
{
    public const TRANSACTION_TYPES = [
        'penjualan_bebas' => 'Penjualan Bebas',
        'penjualan_resep' => 'Resep Non Racikan',
        'penjualan_racikan' => 'Resep Racikan',
        'penjualan_kredit' => 'Penjualan Kredit',
        'penjualan_instansi' => 'Penjualan Instansi',
    ];

    public const PAYMENT_METHODS = [
        'tunai' => 'Tunai',
        'debit' => 'Debit',
        'credit_card' => 'Kartu Kredit',
        'transfer' => 'Transfer',
        'qris' => 'QRIS',
        'ewallet' => 'E-Wallet',
        'piutang' => 'Piutang',
        'instansi' => 'Instansi',
    ];

    private const STOCK_EPSILON = 0.00001;

    public function __construct(
        private readonly StockService $stockService,
        private readonly RoleSettingService $roleSettings,
        private readonly StockOpnameAccess $stockOpnameAccess,
        private readonly CashierShiftService $cashierShiftService
    ) {}

    public function canAccessAllBranches(?User $user = null): bool
    {
        $user = $user ?: Auth::user();

        return $this->roleSettings->userCanAccessAllPosBranches($user);
    }

    public function activeBranches(?User $user = null): Collection
    {
        $user = $user ?: Auth::user();
        $query = BranchModel::query()
            ->where('is_active', true)
            ->orderBy('name');

        $query->whereIn('id', $this->roleSettings->posBranchIds($user, true));

        return $query->get([
            'id',
            'code',
            'name',
            'operational_timezone',
        ]);
    }

    public function transactionBranchIds(?User $user = null): array
    {
        $user = $user ?: Auth::user();

        return $this->roleSettings->posBranchIds($user);
    }

    public function resolveBranchId(?int $requestedBranchId = null, ?User $user = null): int
    {
        $user = $user ?: Auth::user();
        $activeBranchIds = $this->activeBranches($user)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (count($activeBranchIds) > 1 && ! $requestedBranchId) {
            throw ValidationException::withMessages([
                'branch_id' => 'Pilih cabang aktif sebelum memulai transaksi POS.',
            ]);
        }

        $branchId = $requestedBranchId ?: ($activeBranchIds[0] ?? null);

        if (! $branchId || ! in_array($branchId, $activeBranchIds, true)) {
            throw ValidationException::withMessages([
                'branch_id' => 'Cabang POS tidak aktif atau tidak dapat diakses.',
            ]);
        }

        return $branchId;
    }

    public function searchProducts(string $search = '', int $limit = 30, ?int $requestedBranchId = null): array
    {
        $branchId = $this->resolveBranchId($requestedBranchId);
        $this->assertCashierAvailable($branchId);

        $search = trim($search);

        $query = MasterObatModel::with([
            'kategori',
            'golongan',
            'mainGolongan',
            'subGolongan',
            'satuan',
            'sediaan',
            'pabrikan',
            'distributor',
            'rakPenyimpanan',
            'konversiSatuan.satuan',
            'stokBatches.latestPostedReceiptDetail.penerimaanBarang',
            'stokBatches' => function ($query) use ($branchId) {
                $query->where('branch_id', $branchId)
                    ->where('qty', '>', 0)
                    ->where(fn ($query) => $query->whereNull('expired_date')->orWhereDate('expired_date', '>=', today()))
                    ->orderByRaw('CASE WHEN expired_date IS NULL THEN 1 ELSE 0 END')
                    ->orderBy('expired_date')
                    ->orderBy('id');
            },
        ])
            ->withSum([
                'stokBatches as total_stok' => function ($query) use ($branchId) {
                    $query->where('branch_id', $branchId)
                        ->where(fn ($query) => $query->whereNull('expired_date')->orWhereDate('expired_date', '>=', today()));
                },
            ], 'qty')
            ->where('is_active', true);

        if ($search !== '') {
            $query->where(function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where('kode_obat', 'like', $like)
                    ->orWhere('nama_obat', 'like', $like)
                    ->orWhere('komposisi', 'like', $like)
                    ->orWhere('indikasi', 'like', $like)
                    ->orWhere('dosis', 'like', $like)
                    ->orWhere('kemasan', 'like', $like)
                    ->orWhereHas('kategori', fn ($query) => $query->where('name', 'like', $like)->orWhere('code', 'like', $like))
                    ->orWhereHas('golongan', fn ($query) => $query->where('nama', 'like', $like)->orWhere('kode', 'like', $like))
                    ->orWhereHas('mainGolongan', fn ($query) => $query->where('nama', 'like', $like)->orWhere('kode', 'like', $like))
                    ->orWhereHas('subGolongan', fn ($query) => $query->where('nama', 'like', $like)->orWhere('kode', 'like', $like))
                    ->orWhereHas('satuan', fn ($query) => $query->where('nama', 'like', $like)->orWhere('kode', 'like', $like))
                    ->orWhereHas('konversiSatuan.satuan', fn ($query) => $query->where('nama', 'like', $like)->orWhere('kode', 'like', $like))
                    ->orWhereHas('sediaan', fn ($query) => $query->where('nama', 'like', $like)->orWhere('kode', 'like', $like))
                    ->orWhereHas('pabrikan', fn ($query) => $query->where('nama', 'like', $like)->orWhere('kode', 'like', $like))
                    ->orWhereHas('distributor', fn ($query) => $query->where('nama', 'like', $like)->orWhere('kode', 'like', $like))
                    ->orWhereHas('rakPenyimpanan', fn ($query) => $query->where('nama', 'like', $like)->orWhere('kode', 'like', $like))
                    ->orWhereHas('stokBatches', fn ($query) => $query->where('no_batch', 'like', $like));
            });

            $normalizedSearch = mb_strtolower($search);
            $query->orderByRaw(
                'CASE
                    WHEN LOWER(kode_obat) = ? OR LOWER(nama_obat) = ? THEN 0
                    WHEN LOWER(kode_obat) LIKE ? OR LOWER(nama_obat) LIKE ? THEN 1
                    WHEN LOWER(kode_obat) LIKE ? OR LOWER(nama_obat) LIKE ? THEN 2
                    ELSE 3
                END',
                [
                    $normalizedSearch, $normalizedSearch,
                    $normalizedSearch.'%', $normalizedSearch.'%',
                    '%'.$normalizedSearch.'%', '%'.$normalizedSearch.'%',
                ]
            );
        }

        return $query
            ->orderBy('nama_obat')
            ->limit(min(80, max(1, $limit)))
            ->get()
            ->map(fn (MasterObatModel $obat) => $this->productPayload($obat))
            ->values()
            ->all();
    }

    public function searchPatients(string $search = '', ?int $requestedBranchId = null, int $limit = 20): array
    {
        $branchId = $this->resolveBranchId($requestedBranchId);
        $search = trim($search);

        return PatientModel::query()
            ->where('branch_id', $branchId)
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $normalizedPhone = PatientModel::normalizePhone($search);

                $query->where(function ($query) use ($like, $normalizedPhone) {
                    $query->where('name', 'like', $like)
                        ->when($normalizedPhone !== '', fn ($query) => $query->orWhere('phone', 'like', '%'.$normalizedPhone.'%'));
                });
            })
            ->orderBy('name')
            ->limit(min(50, max(1, $limit)))
            ->get(['id', 'name', 'phone'])
            ->map(fn (PatientModel $patient) => [
                'id' => $patient->id,
                'text' => $patient->name.' · '.$patient->phone,
                'name' => $patient->name,
                'phone' => $patient->phone,
            ])
            ->values()
            ->all();
    }

    public function productQuote(
        int $obatId,
        ?int $satuanId,
        float $qtyJual = 1,
        ?int $requestedBranchId = null,
        ?float $selectedSellingPrice = null
    ): array {
        $branchId = $this->resolveBranchId($requestedBranchId);
        $this->assertCashierAvailable($branchId);
        $obat = $this->loadProduct($obatId);
        $unit = $this->resolveUnit($obat, $satuanId);
        $qtyJual = $this->quantity($qtyJual);
        $qtyStock = $this->quantity($qtyJual * (float) $unit['konversi']);
        $selectedSellingPrice = $selectedSellingPrice !== null ? round($selectedSellingPrice, 2) : null;
        $allocations = $this->allocateFefo(
            $branchId,
            $obat->id,
            $qtyStock,
            false,
            false,
            $selectedSellingPrice,
            $unit
        );
        $subtotalGross = $this->allocationSubtotal($allocations);
        $availableStock = $this->availableStock($branchId, $obat->id, $selectedSellingPrice);
        $available = $qtyStock <= $availableStock + self::STOCK_EPSILON;
        $unitPrice = $qtyJual > 0 ? round($subtotalGross / $qtyJual, 2) : 0;

        return [
            'obat_id' => $obat->id,
            'kode_obat' => $obat->kode_obat,
            'nama_obat' => $obat->nama_obat,
            'satuan_id' => $unit['satuan_id'],
            'satuan' => $unit['nama'],
            'satuan_stok' => $obat->satuan->nama ?? 'satuan stok',
            'konversi' => (float) $unit['konversi'],
            'qty_jual' => $qtyJual,
            'qty_stok' => $qtyStock,
            'stock_available' => round($availableStock, 2),
            'is_available' => $available,
            'harga_jual' => $unitPrice,
            'harga_jual_pilihan' => $selectedSellingPrice,
            'subtotal_gross' => round($subtotalGross, 2),
            'allocations' => $this->allocationSummary($allocations),
        ];
    }

    public function saveDraft(array $payload): PenjualanTransactionModel
    {
        return DB::transaction(function () use ($payload) {
            $branchId = $this->resolveBranchId(isset($payload['branch_id']) ? (int) $payload['branch_id'] : null);
            $shift = $this->assertCashierAvailable($branchId);
            $transaction = $this->transactionForWrite($payload, $branchId, true);
            $this->clearDraftLines($transaction);
            $this->fillBaseHeader($transaction, $payload, $branchId, 'draft', $shift->id);
            $transaction->save();

            $totals = $this->persistDetails($transaction, $payload, false);
            $this->applyTotals($transaction, $payload, $totals, [
                'total_bayar' => 0,
                'kembalian' => 0,
                'sisa_tagihan' => $totals['grand_total'],
                'payment_status' => 'unpaid',
            ]);

            return $transaction->fresh([
                'branch',
                'details.batchAllocations',
                'payments',
                'createdBy',
            ]);
        });
    }

    public function completeTransaction(array $payload): PenjualanTransactionModel
    {
        return DB::transaction(function () use ($payload) {
            $branchId = $this->resolveBranchId(isset($payload['branch_id']) ? (int) $payload['branch_id'] : null);
            $shift = $this->assertCashierAvailable($branchId);
            $transaction = $this->transactionForWrite($payload, $branchId, false);
            $this->clearDraftLines($transaction);
            $this->fillBaseHeader($transaction, $payload, $branchId, 'completed', $shift->id);
            $transaction->save();

            $totals = $this->persistDetails($transaction, $payload, true);
            $paymentTotals = $this->persistPayments($transaction, $payload, $totals['grand_total']);
            $this->applyTotals($transaction, $payload, $totals, $paymentTotals + [
                'payment_status' => $paymentTotals['sisa_tagihan'] > 0 ? 'credit' : 'paid',
            ]);

            $transaction->forceFill([
                'completed_at' => now(),
                'completed_by' => Auth::id(),
            ])->save();

            return $transaction->fresh([
                'branch',
                'details.batchAllocations',
                'payments',
                'createdBy',
                'completedBy',
            ]);
        });
    }

    public function cancelTransaction(PenjualanTransactionModel $transaction, string $reason): PenjualanTransactionModel
    {
        return DB::transaction(function () use ($transaction, $reason) {
            $branchIds = $this->transactionBranchIds();

            $transaction = PenjualanTransactionModel::with(['details.batchAllocations'])
                ->whereKey($transaction->id)
                ->whereIn('branch_id', $branchIds)
                ->lockForUpdate()
                ->firstOrFail();
            $activeShift = $this->assertCashierAvailable((int) $transaction->branch_id);

            if ($transaction->status === 'cancelled') {
                throw ValidationException::withMessages([
                    'status' => 'Transaksi sudah dibatalkan.',
                ]);
            }

            if ($transaction->status === 'completed') {
                $cashRefund = round(max(0,
                    (float) $transaction->payments()->where('metode', 'tunai')->sum('amount')
                    - (float) $transaction->kembalian
                ), 2);

                if ($cashRefund > 0 && $cashRefund > $this->cashierShiftService->summary($activeShift)['expected_cash']) {
                    throw ValidationException::withMessages([
                        'cashier_shift' => 'Kas shift aktif tidak mencukupi pengembalian tunai '.number_format($cashRefund, 0, ',', '.').'.',
                    ]);
                }

                if ($transaction->salesReturns()->whereIn('status', ['draft', 'posted'])->exists()) {
                    throw ValidationException::withMessages([
                        'status' => 'Transaksi memiliki retur penjualan aktif. Batalkan atau hapus retur tersebut terlebih dahulu.',
                    ]);
                }

                foreach ($transaction->details as $detail) {
                    foreach ($detail->batchAllocations as $allocation) {
                        if ($allocation->cancel_kartu_stok_id) {
                            continue;
                        }

                        $movement = $this->stockService->recordSaleCancellation(
                            (int) $transaction->branch_id,
                            $detail,
                            (int) $allocation->stok_batch_id,
                            (float) $allocation->qty_stok,
                            $transaction->nomor_transaksi,
                            Auth::id()
                        );

                        $allocation->forceFill(['cancel_kartu_stok_id' => $movement->id])->save();
                    }
                }

                if ($cashRefund > 0) {
                    CashierCashMovementModel::create([
                        'cashier_shift_id' => $activeShift->id,
                        'type' => 'cash_out',
                        'amount' => $cashRefund,
                        'description' => 'Pengembalian pembatalan '.$transaction->nomor_transaksi,
                        'created_by' => Auth::id(),
                        'occurred_at' => now(),
                    ]);
                }
            }

            $transaction->forceFill([
                'status' => 'cancelled',
                'payment_status' => 'void',
                'cancelled_at' => now(),
                'cancelled_by' => Auth::id(),
                'cancellation_reason' => $reason,
            ])->save();

            return $transaction->fresh([
                'branch',
                'details.batchAllocations',
                'payments',
                'createdBy',
                'cancelledBy',
            ]);
        });
    }

    public function generateNoTransaction(int $branchId, ?Carbon $date = null): string
    {
        $date = $date ?: now();
        $branch = BranchModel::find($branchId);
        $branchCode = Str::upper(preg_replace('/[^A-Za-z0-9]/', '', $branch?->code ?: 'BR'.$branchId));
        $branchCode = $branchCode !== '' ? $branchCode : 'BR'.$branchId;
        $prefix = 'PJ-'.$date->format('Ymd').'-'.$branchCode.'-';
        $sequence = PenjualanTransactionModel::where('branch_id', $branchId)
            ->whereDate('tanggal_transaksi', $date->toDateString())
            ->count() + 1;

        do {
            $number = $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
            $sequence++;
        } while (PenjualanTransactionModel::where('nomor_transaksi', $number)->exists());

        return $number;
    }

    private function productPayload(MasterObatModel $obat): array
    {
        $units = $this->unitsForProduct($obat);
        $firstBatch = $obat->stokBatches->first();
        $totalStock = (float) ($obat->total_stok ?? 0);
        $discountPreview = $firstBatch
            ? $this->stockService->batchSellingPriceDiscountPreview($firstBatch)
            : [
                'diskon_persen' => 0.0,
                'diskon_untuk' => null,
                'harga_jual_sebelum_diskon' => 0.0,
                'harga_jual_sesudah_diskon' => 0.0,
            ];
        $priceVariants = $obat->stokBatches
            ->groupBy(fn (StokBatchModel $batch) => number_format((float) $batch->harga_jual, 2, '.', ''))
            ->map(function (Collection $batches) use ($obat) {
                /** @var StokBatchModel $nextBatch */
                $nextBatch = $batches->first();
                $nextBatch->setRelation('obat', $obat);

                return [
                    'harga_jual' => (float) $nextBatch->harga_jual,
                    'units' => $this->stockService->batchSellingUnits($nextBatch),
                    ...$this->stockService->batchSellingPriceDiscountPreview($nextBatch),
                    'total_stok' => round((float) $batches->sum('qty'), 2),
                    'layer_count' => $batches->count(),
                    'next_batch' => [
                        'id' => $nextBatch->id,
                        'no_batch' => $nextBatch->no_batch,
                        'expired_date' => optional($nextBatch->expired_date)->format('Y-m-d'),
                        'qty' => (float) $nextBatch->qty,
                        'harga_jual' => (float) $nextBatch->harga_jual,
                    ],
                ];
            })
            ->values()
            ->all();

        return [
            'id' => $obat->id,
            'text' => $obat->kode_obat.' - '.$obat->nama_obat,
            'kode_obat' => $obat->kode_obat,
            'nama_obat' => $obat->nama_obat,
            'kategori' => $obat->kategori->name ?? '-',
            'golongan' => $obat->golongan->nama ?? '-',
            'main_golongan' => $obat->mainGolongan->nama ?? '-',
            'sub_golongan' => $obat->subGolongan->nama ?? '-',
            'sediaan' => $obat->sediaan->nama ?? '-',
            'pabrikan' => $obat->pabrikan->nama ?? '-',
            'indikasi' => $obat->indikasi,
            'komposisi' => $obat->komposisi,
            'dosis' => $obat->dosis,
            'satuan_stok' => $obat->satuan->nama ?? '-',
            'total_stok' => round($totalStock, 2),
            'harga_jual' => (float) ($firstBatch?->harga_jual ?? 0),
            ...$discountPreview,
            'harga_jual_options' => collect($priceVariants)->pluck('harga_jual')->all(),
            'harga_jual_variants' => $priceVariants,
            'next_batch' => $firstBatch ? [
                'id' => $firstBatch->id,
                'no_batch' => $firstBatch->no_batch,
                'expired_date' => optional($firstBatch->expired_date)->format('Y-m-d'),
                'qty' => (float) $firstBatch->qty,
                'harga_jual' => (float) $firstBatch->harga_jual,
            ] : null,
            'units' => $priceVariants[0]['units'] ?? $units,
        ];
    }

    private function loadProduct(int $obatId): MasterObatModel
    {
        return MasterObatModel::with([
            'kategori',
            'golongan',
            'mainGolongan',
            'subGolongan',
            'satuan',
            'konversiSatuan.satuan',
        ])->findOrFail($obatId);
    }

    public function unitsForProduct(MasterObatModel $obat): array
    {
        return SaleUnitPricing::units($obat);
    }

    private function resolveUnit(MasterObatModel $obat, ?int $satuanId): array
    {
        $units = collect($this->unitsForProduct($obat));

        if ($units->isEmpty()) {
            throw ValidationException::withMessages([
                'satuan_id' => 'Satuan jual obat belum tersedia.',
            ]);
        }

        if ($satuanId) {
            $unit = $units->first(fn ($unit) => (int) $unit['satuan_id'] === $satuanId);

            if ($unit) {
                return $unit;
            }

            throw ValidationException::withMessages([
                'satuan_id' => 'Satuan jual tidak terdaftar untuk obat ini.',
            ]);
        }

        return $units->firstWhere('is_default', true) ?: $units->first();
    }

    private function transactionForWrite(array $payload, int $branchId, bool $draftMode): PenjualanTransactionModel
    {
        $draftId = (int) ($payload['draft_id'] ?? 0);

        if ($draftId) {
            $transaction = PenjualanTransactionModel::where('branch_id', $branchId)
                ->whereKey($draftId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($transaction->status !== 'draft') {
                throw ValidationException::withMessages([
                    'draft_id' => 'Hanya transaksi sementara yang bisa dilanjutkan.',
                ]);
            }

            return $transaction;
        }

        $date = $this->parseDateTime($payload['tanggal_transaksi'] ?? now());

        return new PenjualanTransactionModel([
            'branch_id' => $branchId,
            'nomor_transaksi' => $this->generateNoTransaction($branchId, $date),
            'tanggal_transaksi' => $date,
            'created_by' => Auth::id(),
            'status' => $draftMode ? 'draft' : 'completed',
        ]);
    }

    private function fillBaseHeader(
        PenjualanTransactionModel $transaction,
        array $payload,
        int $branchId,
        string $status,
        int $cashierShiftId
    ): void {
        $date = $this->parseDateTime($payload['tanggal_transaksi'] ?? $transaction->tanggal_transaksi ?? now());
        $type = $this->transactionType($payload['jenis_transaksi'] ?? 'penjualan_bebas');
        $isPrescription = in_array($type, ['penjualan_resep', 'penjualan_racikan'], true);

        if (! $transaction->nomor_transaksi) {
            $transaction->nomor_transaksi = $this->generateNoTransaction($branchId, $date);
        }

        $patient = $this->syncPatient($payload, $branchId, $status === 'completed');

        $transaction->forceFill([
            'branch_id' => $branchId,
            'cashier_shift_id' => $cashierShiftId,
            'tanggal_transaksi' => $date,
            'jenis_transaksi' => $type,
            'status' => $status,
            'customer_name' => $this->nullableString($payload['customer_name'] ?? null),
            'customer_phone' => $this->nullableString($payload['customer_phone'] ?? null),
            'patient_id' => $patient?->id,
            'nomor_resep' => $isPrescription ? $this->nullableString($payload['nomor_resep'] ?? null) : null,
            'tanggal_resep' => $isPrescription ? ($payload['tanggal_resep'] ?? null) : null,
            'dokter_name' => $isPrescription ? $this->nullableString($payload['dokter_name'] ?? null) : null,
            'asal_resep' => $isPrescription ? $this->nullableString($payload['asal_resep'] ?? null) : null,
            'instansi_name' => $this->nullableString($payload['instansi_name'] ?? null),
            'catatan' => $this->nullableString($payload['catatan'] ?? null),
            'created_by' => $transaction->created_by ?: Auth::id(),
        ]);
    }

    private function syncPatient(array $payload, int $branchId, bool $createIfMissing): ?PatientModel
    {
        $patientId = (int) ($payload['patient_id'] ?? 0);

        if ($patientId) {
            return PatientModel::query()
                ->whereKey($patientId)
                ->where('branch_id', $branchId)
                ->firstOrFail();
        }

        if (! $createIfMissing) {
            return null;
        }

        $name = $this->nullableString($payload['customer_name'] ?? null);
        $phone = PatientModel::normalizePhone($payload['customer_phone'] ?? null);

        if (! $name || ! $phone) {
            return null;
        }

        $patient = PatientModel::query()->firstOrNew([
            'branch_id' => $branchId,
            'phone' => $phone,
        ]);

        $patient->name = $name;
        $patient->updated_by = Auth::id();
        $patient->created_by = $patient->created_by ?: Auth::id();
        $patient->save();

        return $patient;
    }

    private function clearDraftLines(PenjualanTransactionModel $transaction): void
    {
        if (! $transaction->exists) {
            return;
        }

        if ($transaction->status !== 'draft') {
            throw ValidationException::withMessages([
                'status' => 'Transaksi final tidak bisa ditimpa.',
            ]);
        }

        $transaction->details()->delete();
        $transaction->payments()->delete();
    }

    private function persistDetails(PenjualanTransactionModel $transaction, array $payload, bool $commitStock): array
    {
        $details = collect($payload['details'] ?? []);

        if ($details->isEmpty()) {
            throw ValidationException::withMessages([
                'details' => 'Minimal satu item obat wajib dipilih.',
            ]);
        }

        $subtotalGross = 0.0;
        $diskonItemTotal = 0.0;
        $subtotalNet = 0.0;

        foreach ($details as $index => $item) {
            $prepared = $this->prepareLine(
                $item,
                (int) $transaction->branch_id,
                $index,
                $commitStock,
                (string) $transaction->jenis_transaksi
            );
            $detail = PenjualanTransactionDetailModel::create($prepared['detail'] + [
                'penjualan_transaction_id' => $transaction->id,
            ]);

            if ($commitStock) {
                $this->persistBatchAllocations($transaction, $detail, $prepared['allocations']);
            }

            $subtotalGross += $prepared['totals']['subtotal_gross'];
            $diskonItemTotal += $prepared['totals']['diskon_nominal'];
            $subtotalNet += $prepared['totals']['subtotal_net'];
        }

        $transactionDiscount = $this->transactionDiscount($subtotalNet, $payload);
        $taxBase = max(0, $subtotalNet - $transactionDiscount);
        $taxPercent = ! empty($payload['use_pajak']) ? $this->percent($payload['pajak_percent'] ?? 0) : 0.0;
        $taxTotal = round($taxBase * ($taxPercent / 100), 2);
        $hasPerGroupEmbalase = $details->contains(fn (array $item) => array_key_exists('embalase_racikan', $item));
        $groupEmbalase = $details
            ->groupBy(fn (array $item) => trim((string) ($item['racikan_group'] ?? '')))
            ->sum(fn ($group) => $this->money($group->first()['embalase_racikan'] ?? 0));
        $embalase = $transaction->jenis_transaksi === 'penjualan_racikan'
            ? ($hasPerGroupEmbalase ? round($groupEmbalase, 2) : $this->money($payload['embalase'] ?? 0))
            : 0.0;
        $grandTotal = round($taxBase + $taxTotal + $embalase, 2);

        return [
            'subtotal_gross' => round($subtotalGross, 2),
            'diskon_item_total' => round($diskonItemTotal, 2),
            'diskon_transaksi_percent' => $this->percent($payload['diskon_transaksi_percent'] ?? 0),
            'diskon_transaksi_nominal' => round($transactionDiscount, 2),
            'subtotal_net' => round($taxBase, 2),
            'embalase' => $embalase,
            'pajak_percent' => $taxPercent,
            'pajak_total' => $taxTotal,
            'grand_total' => $grandTotal,
        ];
    }

    private function prepareLine(array $item, int $branchId, int $index, bool $commitStock, string $transactionType): array
    {
        $isPrescription = in_array($transactionType, ['penjualan_resep', 'penjualan_racikan'], true);
        $isCompoundPrescription = $transactionType === 'penjualan_racikan';
        $obat = $this->loadProduct((int) ($item['obat_id'] ?? 0));
        $unit = $this->resolveUnit($obat, isset($item['satuan_id']) ? (int) $item['satuan_id'] : null);
        $qtyJual = $this->quantity($item['qty'] ?? 0);
        $qtyStock = $this->quantity($qtyJual * (float) $unit['konversi']);
        $selectedSellingPrice = array_key_exists('harga_jual_pilihan', $item)
            && $item['harga_jual_pilihan'] !== null
            && $item['harga_jual_pilihan'] !== ''
                ? round((float) $item['harga_jual_pilihan'], 2)
                : null;
        $allocations = $this->allocateFefo(
            $branchId,
            $obat->id,
            $qtyStock,
            $commitStock,
            true,
            $selectedSellingPrice,
            $unit
        );
        $subtotalGross = round($this->allocationSubtotal($allocations), 2);

        if ($subtotalGross <= 0) {
            throw ValidationException::withMessages([
                "details.$index.obat_id" => 'Harga jual batch belum tersedia untuk '.$obat->nama_obat.'.',
            ]);
        }

        $discountPercent = $this->percent($item['diskon_percent'] ?? 0);
        $discountInputNominal = $this->money($item['diskon_nominal'] ?? 0);
        $discountNominal = min($subtotalGross, round(($subtotalGross * ($discountPercent / 100)) + $discountInputNominal, 2));
        $subtotalNet = round(max(0, $subtotalGross - $discountNominal), 2);
        $hargaJual = $qtyJual > 0 ? round($subtotalGross / $qtyJual, 2) : 0;

        return [
            'detail' => [
                'obat_id' => $obat->id,
                'satuan_id' => $unit['satuan_id'],
                'kode_obat' => $obat->kode_obat,
                'nama_obat' => $obat->nama_obat,
                'satuan_jual' => $unit['nama'],
                'satuan_stok' => $obat->satuan->nama ?? null,
                'konversi' => $unit['konversi'],
                'qty_jual' => $qtyJual,
                'qty_stok' => $qtyStock,
                'harga_jual' => $hargaJual,
                'subtotal_gross' => $subtotalGross,
                'diskon_percent' => $discountPercent,
                'diskon_nominal' => round($discountNominal, 2),
                'subtotal_net' => $subtotalNet,
                'pajak_percent' => 0,
                'pajak_nominal' => 0,
                'total_line' => $subtotalNet,
                'batch_summary' => $this->allocationSummary($allocations),
                'keterangan' => $this->nullableString($item['keterangan'] ?? null),
                'aturan_pakai' => $isPrescription ? $this->nullableString($item['aturan_pakai'] ?? null) : null,
                'waktu_konsumsi' => $isPrescription ? $this->nullableString($item['waktu_konsumsi'] ?? null) : null,
                'durasi_hari' => $isPrescription && ! empty($item['durasi_hari']) ? (int) $item['durasi_hari'] : null,
                'racikan_group' => $isCompoundPrescription ? $this->nullableString($item['racikan_group'] ?? null) : null,
                'bentuk_racikan' => $isCompoundPrescription ? $this->nullableString($item['bentuk_racikan'] ?? null) : null,
                'jumlah_racikan' => $isCompoundPrescription && isset($item['jumlah_racikan']) ? $this->quantity($item['jumlah_racikan']) : null,
                'jumlah_ambil_resep' => $isCompoundPrescription && isset($item['jumlah_ambil_resep']) ? $this->quantity($item['jumlah_ambil_resep']) : null,
                'signa_1' => $isCompoundPrescription ? $this->nullableString($item['signa_1'] ?? null) : null,
                'signa_2' => $isCompoundPrescription ? $this->nullableString($item['signa_2'] ?? null) : null,
                'embalase_racikan' => $isCompoundPrescription ? $this->money($item['embalase_racikan'] ?? 0) : 0,
                'dosis_komponen' => $isCompoundPrescription ? $this->nullableString($item['dosis_komponen'] ?? null) : null,
                'kekuatan_obat' => $isCompoundPrescription ? $this->nullableString($item['kekuatan_obat'] ?? null) : null,
                'jumlah_resep' => $isCompoundPrescription && isset($item['jumlah_resep']) ? $this->quantity($item['jumlah_resep']) : null,
            ],
            'allocations' => $allocations,
            'totals' => [
                'subtotal_gross' => $subtotalGross,
                'diskon_nominal' => round($discountNominal, 2),
                'subtotal_net' => $subtotalNet,
            ],
        ];
    }

    private function persistBatchAllocations(PenjualanTransactionModel $transaction, PenjualanTransactionDetailModel $detail, array $allocations): void
    {
        foreach ($allocations as $allocation) {
            $movement = $this->stockService->recordSaleOutbound(
                (int) $transaction->branch_id,
                $detail,
                (int) $allocation['stok_batch_id'],
                (float) $allocation['qty_stok'],
                $transaction->nomor_transaksi,
                Auth::id()
            );

            PenjualanTransactionBatchModel::create([
                'penjualan_transaction_detail_id' => $detail->id,
                'branch_id' => $transaction->branch_id,
                'obat_id' => $detail->obat_id,
                'stok_batch_id' => $allocation['stok_batch_id'],
                'no_batch' => $allocation['no_batch'],
                'expired_date' => $allocation['expired_date'],
                'qty_stok' => $allocation['qty_stok'],
                'harga_beli' => $allocation['harga_beli'],
                'harga_jual' => $allocation['harga_jual'],
                'subtotal_gross' => $allocation['subtotal_gross'],
                'kartu_stok_id' => $movement->id,
            ]);
        }
    }

    private function allocateFefo(
        int $branchId,
        int $obatId,
        float $qtyStock,
        bool $lock,
        bool $throwIfInsufficient,
        ?float $selectedSellingPrice = null,
        ?array $unit = null
    ): array {
        if ($qtyStock <= 0) {
            throw ValidationException::withMessages([
                'qty' => 'Qty jual harus lebih dari 0.',
            ]);
        }

        $remaining = $qtyStock;
        $allocations = [];
        $runningSubtotal = 0.0;
        $batches = $this->fefoBatchQuery($branchId, $obatId, $lock, $selectedSellingPrice)->get();

        foreach ($batches as $batch) {
            if ($remaining <= self::STOCK_EPSILON) {
                break;
            }

            $availableQty = (float) $batch->qty;
            $take = min($availableQty, $remaining);

            if ($take <= self::STOCK_EPSILON) {
                continue;
            }

            $discountPreview = $this->stockService->batchSellingPriceDiscountPreview($batch);
            $stockUnitPrice = (float) $batch->harga_jual;
            if ($unit && array_key_exists($unit['satuan_id'], $batch->harga_jual_satuan ?? [])) {
                $saleQuantity = $qtyStock / $unit['konversi'];
                if ($unit['konversi'] > 1 && abs($saleQuantity - round($saleQuantity)) > self::STOCK_EPSILON) {
                    throw ValidationException::withMessages([
                        'qty' => 'Harga kemasan '.$unit['nama'].' berlaku untuk jumlah utuh. Untuk eceran, pilih satuan stok.',
                    ]);
                }
                $stockUnitPrice = SaleUnitPricing::price($batch, $unit) / $unit['konversi'];
                // A fixed final unit price is independent of the receipt's supplier discount.
                $discountPreview = [
                    'diskon_persen' => 0.0,
                    'diskon_untuk' => null,
                    'harga_jual_sebelum_diskon' => $stockUnitPrice,
                    'harga_jual_sesudah_diskon' => $stockUnitPrice,
                ];
            }
            $originalPrice = $discountPreview['harga_jual_sebelum_diskon'];
            $previousSubtotal = round($runningSubtotal, 2);
            $runningSubtotal += $take * $stockUnitPrice;

            $allocations[] = [
                'stok_batch_id' => $batch->id,
                'no_batch' => $batch->no_batch,
                'expired_date' => optional($batch->expired_date)->format('Y-m-d'),
                'qty_stok' => round($take, 2),
                'harga_beli' => (float) $batch->harga_beli,
                'harga_jual' => $stockUnitPrice,
                'harga_jual_pilihan' => (float) $batch->harga_jual,
                'subtotal_gross' => round(round($runningSubtotal, 2) - $previousSubtotal, 2),
                ...$discountPreview,
                'subtotal_sebelum_diskon' => $originalPrice !== null ? round($take * $originalPrice, 2) : null,
            ];

            $remaining -= $take;
        }

        if ($throwIfInsufficient && $remaining > self::STOCK_EPSILON) {
            $obat = MasterObatModel::with('satuan')->find($obatId);
            $available = $qtyStock - $remaining;

            throw ValidationException::withMessages([
                'stok' => 'Stok '.$obat?->nama_obat.' tidak cukup. Tersedia '
                    .number_format($available, 2, ',', '.').' '.($obat?->satuan?->nama ?: 'satuan stok')
                    .($selectedSellingPrice !== null
                        ? ' pada pilihan harga Rp '.number_format($selectedSellingPrice, 0, ',', '.')
                        : '')
                    .'.',
            ]);
        }

        return $allocations;
    }

    private function fefoBatchQuery(int $branchId, int $obatId, bool $lock, ?float $selectedSellingPrice = null)
    {
        $query = StokBatchModel::with('latestPostedReceiptDetail.penerimaanBarang')
            ->where('branch_id', $branchId)
            ->where('obat_id', $obatId)
            ->where('qty', '>', 0)
            ->where(fn ($query) => $query->whereNull('expired_date')->orWhereDate('expired_date', '>=', today()))
            ->when(
                $selectedSellingPrice !== null,
                fn ($query) => $query->where('harga_jual', round($selectedSellingPrice, 2))
            )
            ->orderByRaw('CASE WHEN expired_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('expired_date')
            ->orderBy('id');

        return $lock ? $query->lockForUpdate() : $query;
    }

    private function availableStock(int $branchId, int $obatId, ?float $selectedSellingPrice = null): float
    {
        return (float) StokBatchModel::where('branch_id', $branchId)
            ->where('obat_id', $obatId)
            ->where('qty', '>', 0)
            ->where(fn ($query) => $query->whereNull('expired_date')->orWhereDate('expired_date', '>=', today()))
            ->when(
                $selectedSellingPrice !== null,
                fn ($query) => $query->where('harga_jual', round($selectedSellingPrice, 2))
            )
            ->sum('qty');
    }

    private function allocationSubtotal(array $allocations): float
    {
        return collect($allocations)->sum(fn ($allocation) => (float) $allocation['subtotal_gross']);
    }

    private function allocationSummary(array $allocations): array
    {
        return collect($allocations)
            ->map(fn ($allocation) => [
                'stok_batch_id' => $allocation['stok_batch_id'],
                'no_batch' => $allocation['no_batch'],
                'expired_date' => $allocation['expired_date'],
                'qty_stok' => (float) $allocation['qty_stok'],
                'harga_jual' => (float) $allocation['harga_jual'],
                'harga_jual_pilihan' => (float) $allocation['harga_jual_pilihan'],
                'subtotal_gross' => (float) $allocation['subtotal_gross'],
                'diskon_persen' => (float) $allocation['diskon_persen'],
                'diskon_untuk' => $allocation['diskon_untuk'],
                'harga_jual_sebelum_diskon' => $allocation['harga_jual_sebelum_diskon'],
                'subtotal_sebelum_diskon' => $allocation['subtotal_sebelum_diskon'],
            ])
            ->values()
            ->all();
    }

    private function transactionDiscount(float $subtotalNet, array $payload): float
    {
        $percent = $this->percent($payload['diskon_transaksi_percent'] ?? 0);
        $nominal = $this->money($payload['diskon_transaksi_nominal'] ?? 0);

        return min($subtotalNet, round(($subtotalNet * ($percent / 100)) + $nominal, 2));
    }

    private function applyTotals(PenjualanTransactionModel $transaction, array $payload, array $totals, array $paymentTotals): void
    {
        $transaction->forceFill([
            'subtotal_gross' => $totals['subtotal_gross'],
            'diskon_item_total' => $totals['diskon_item_total'],
            'diskon_transaksi_percent' => $totals['diskon_transaksi_percent'],
            'diskon_transaksi_nominal' => $totals['diskon_transaksi_nominal'],
            'subtotal_net' => $totals['subtotal_net'],
            'embalase' => $totals['embalase'],
            'pajak_percent' => $totals['pajak_percent'],
            'pajak_total' => $totals['pajak_total'],
            'grand_total' => $totals['grand_total'],
            'total_bayar' => $paymentTotals['total_bayar'],
            'kembalian' => $paymentTotals['kembalian'],
            'sisa_tagihan' => $paymentTotals['sisa_tagihan'],
            'payment_status' => $paymentTotals['payment_status'],
        ])->save();
    }

    private function persistPayments(PenjualanTransactionModel $transaction, array $payload, float $grandTotal): array
    {
        $transaction->payments()->delete();
        $type = $this->transactionType($payload['jenis_transaksi'] ?? $transaction->jenis_transaksi);
        $isCreditType = in_array($type, ['penjualan_kredit', 'penjualan_instansi'], true);
        $payments = collect($payload['payments'] ?? [])
            ->map(function ($payment) {
                return [
                    'metode' => $this->paymentMethod($payment['metode'] ?? $payment['method'] ?? ''),
                    'amount' => $this->money($payment['amount'] ?? 0),
                    'reference_no' => $this->nullableString($payment['reference_no'] ?? null),
                    'catatan' => $this->nullableString($payment['catatan'] ?? null),
                ];
            })
            ->filter(fn ($payment) => $payment['metode'] !== '' && $payment['amount'] > 0)
            ->values();

        if ($payments->isEmpty() && $isCreditType) {
            $payments->push([
                'metode' => $type === 'penjualan_instansi' ? 'instansi' : 'piutang',
                'amount' => 0,
                'reference_no' => null,
                'catatan' => 'Penjualan dicatat sebagai tagihan.',
            ]);
        }

        if ($payments->isEmpty()) {
            throw ValidationException::withMessages([
                'payments' => 'Pembayaran wajib diisi sebelum transaksi disimpan.',
            ]);
        }

        $totalPaid = round((float) $payments->sum('amount'), 2);
        $remaining = round(max(0, $grandTotal - $totalPaid), 2);

        if (! $isCreditType && $remaining > 0.009) {
            throw ValidationException::withMessages([
                'payments' => 'Jumlah pembayaran belum mencukupi total transaksi.',
            ]);
        }

        foreach ($payments as $payment) {
            PenjualanPaymentModel::create([
                'penjualan_transaction_id' => $transaction->id,
                'metode' => $payment['metode'],
                'amount' => $payment['amount'],
                'reference_no' => $payment['reference_no'],
                'catatan' => $payment['catatan'],
                'paid_at' => now(),
                'received_by' => Auth::id(),
            ]);
        }

        return [
            'total_bayar' => $totalPaid,
            'kembalian' => round(max(0, $totalPaid - $grandTotal), 2),
            'sisa_tagihan' => $remaining,
        ];
    }

    private function transactionType(string $type): string
    {
        return array_key_exists($type, self::TRANSACTION_TYPES) ? $type : 'penjualan_bebas';
    }

    private function paymentMethod(string $method): string
    {
        return array_key_exists($method, self::PAYMENT_METHODS) ? $method : '';
    }

    private function parseDateTime($date): Carbon
    {
        if ($date instanceof Carbon) {
            return $date;
        }

        try {
            return Carbon::parse($date);
        } catch (\Throwable) {
            return now();
        }
    }

    private function quantity($value): float
    {
        $value = round((float) ($value ?: 0), 2);

        if ($value <= 0) {
            throw ValidationException::withMessages([
                'qty' => 'Qty jual harus lebih dari 0.',
            ]);
        }

        return $value;
    }

    private function assertCashierAvailable(int $branchId): CashierShiftModel
    {
        $opname = $this->stockOpnameAccess->activeLockForBranches([$branchId]);

        if ($opname) {
            throw ValidationException::withMessages([
                'stock_opname' => 'Kasir/POS dikunci selama penghitungan fisik '.$opname->nomor
                    .'. Stok tidak ditampilkan sampai hasil fisik disubmit.',
            ]);
        }

        return $this->cashierShiftService->requireOpenShift($branchId);
    }

    private function percent($value): float
    {
        return round(min(100, max(0, (float) ($value ?: 0))), 2);
    }

    private function money($value): float
    {
        return round(max(0, (float) ($value ?: 0)), 2);
    }

    private function nullableString($value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : $value;
    }
}
