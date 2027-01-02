<?php

namespace App\Services\Menu\Penjualan;

use App\Models\Menu\Penjualan\CashierShiftModel;
use App\Models\Menu\Penjualan\PenjualanPaymentCorrectionModel;
use App\Models\Menu\Penjualan\PenjualanTransactionModel;
use App\Services\Settings\Auth\RoleSettingService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class PosPaymentCorrectionService
{
    private ?bool $storageAvailable = null;

    public function __construct(
        private readonly CashierShiftService $cashierShifts,
        private readonly RoleSettingService $roleSettings
    ) {}

    public function isAvailable(): bool
    {
        return $this->storageAvailable ??= Schema::hasTable('penjualan_payment_corrections');
    }

    public function unavailableReason(PenjualanTransactionModel $transaction): ?string
    {
        if ($transaction->status !== 'completed') {
            return 'Koreksi pembayaran hanya tersedia untuk transaksi yang sudah selesai.';
        }

        if (! $this->isAvailable()) {
            return 'Fitur koreksi pembayaran belum diaktifkan. Hubungi administrator.';
        }

        if (! $transaction->cashier_shift_id) {
            return 'Transaksi belum terhubung dengan shift kasir sehingga pembayaran belum dapat dikoreksi di sini.';
        }

        if ($transaction->salesReturns()->whereIn('status', ['draft', 'posted'])->exists()) {
            return 'Transaksi memiliki retur aktif. Selesaikan pembatalan retur sebelum mengoreksi pembayaran.';
        }

        $transaction->loadMissing('payments');

        if (! $transaction->payments->contains(fn ($payment) => $payment->finance_transaction_id === null && (float) $payment->amount > 0)) {
            return 'Tidak ada pembayaran POS yang dapat dikoreksi. Pelunasan piutang dikelola melalui menu Keuangan.';
        }

        return null;
    }

    public function correct(PenjualanTransactionModel $transaction, array $payload): PenjualanTransactionModel
    {
        if (! $this->isAvailable()) {
            throw ValidationException::withMessages(['payments' => 'Fitur koreksi pembayaran belum diaktifkan. Hubungi administrator.']);
        }

        // Mulai snapshot perhitungan setelah kunci shift diperoleh, termasuk pada MySQL REPEATABLE READ.
        $branchIds = $this->roleSettings->posBranchIds(Auth::user());

        return DB::transaction(function () use ($transaction, $payload, $branchIds) {
            $shift = CashierShiftModel::query()
                ->whereKey($transaction->cashier_shift_id)
                ->whereIn('branch_id', $branchIds)
                ->lockForUpdate()
                ->first();

            if (! $shift) {
                throw ValidationException::withMessages(['payments' => 'Shift asal transaksi tidak tersedia untuk koreksi pembayaran.']);
            }

            $transaction = PenjualanTransactionModel::query()
                ->whereKey($transaction->id)
                ->where('branch_id', $shift->branch_id)
                ->where('cashier_shift_id', $shift->id)
                ->whereIn('branch_id', $branchIds)
                ->lockForUpdate()
                ->firstOrFail();
            $transaction->setRelation('payments', $transaction->payments()->lockForUpdate()->get());

            if ($reason = $this->unavailableReason($transaction)) {
                throw ValidationException::withMessages(['payments' => $reason]);
            }

            $changes = [];
            foreach ($payload['payments'] as $index => $input) {
                $payment = $transaction->payments->firstWhere('id', (int) $input['id']);

                if (! $payment || $payment->finance_transaction_id !== null || (float) $payment->amount <= 0) {
                    throw ValidationException::withMessages(["payments.$index.id" => 'Pembayaran ini bukan pembayaran POS yang dapat dikoreksi pada transaksi ini.']);
                }

                if ($payment->metode !== $input['expected_metode']) {
                    throw ValidationException::withMessages(['payments' => 'Metode pembayaran sudah berubah. Muat ulang detail transaksi sebelum melakukan koreksi.']);
                }

                if ($payment->metode !== $input['metode']) {
                    $changes[] = [
                        'payment_id' => $payment->id,
                        'from_method' => $payment->metode,
                        'to_method' => $input['metode'],
                        'amount' => (float) $payment->amount,
                    ];
                }
            }

            if ($changes === []) {
                throw ValidationException::withMessages(['payments' => 'Pilih metode pembayaran yang berbeda untuk menyimpan koreksi.']);
            }

            $before = $this->cashierShifts->summary($shift);
            foreach ($changes as $change) {
                $transaction->payments->firstWhere('id', $change['payment_id'])
                    ->forceFill(['metode' => $change['to_method']])->save();
            }

            $shift = $this->cashierShifts->recalculate($shift);
            PenjualanPaymentCorrectionModel::create([
                'penjualan_transaction_id' => $transaction->id,
                'cashier_shift_id' => $shift->id,
                'corrected_by' => Auth::id(),
                'reason' => trim($payload['reason']),
                'changes' => $changes,
                'shift_before' => $before,
                'shift_after' => $this->cashierShifts->summary($shift),
            ]);

            return $transaction->fresh(['branch', 'payments', 'createdBy', 'completedBy', 'paymentCorrections.correctedBy']);
        }, 3);
    }
}
