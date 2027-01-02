<?php

namespace Tests\Feature;

use App\Models\BranchModel;
use App\Models\Menu\Keuangan\FinanceTransactionModel;
use App\Models\Menu\Penjualan\CashierCashMovementModel;
use App\Models\Menu\Penjualan\CashierShiftModel;
use App\Models\Menu\Penjualan\PenjualanPaymentCorrectionModel;
use App\Models\Menu\Penjualan\PenjualanPaymentModel;
use App\Models\Menu\Penjualan\PenjualanTransactionModel;
use App\Models\Menu\Penjualan\ReturPenjualanModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class PosPaymentCorrectionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private BranchModel $branch;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2027-01-01 13:00:00', 'UTC'));
        $this->user = User::factory()->create();
        $this->branch = BranchModel::create(['code' => 'PAY-CORRECT', 'name' => 'Cabang Koreksi', 'is_active' => true]);
        $this->user->branches()->attach($this->branch->id);
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_closed_shift_correction_reconciles_cash_and_preserves_original_sale_and_actual_cash(): void
    {
        [$shift, $sale, $payment] = $this->shiftFixture();
        $saleBefore = $sale->getRawOriginal();
        $paymentBefore = Arr::except($payment->getRawOriginal(), ['metode', 'updated_at']);
        $closedAt = $shift->getRawOriginal('closed_at');

        $this->putJson(route('penjualan.pos.payments.correct', $sale->id), $this->payload($payment))
            ->assertOk()
            ->assertJsonPath('transaction.payments.0.metode', 'tunai')
            ->assertJsonPath('transaction.cashier_shift.status', 'closed')
            ->assertJsonPath('transaction.cashier_shift.cash_sales', 120908.64)
            ->assertJsonPath('transaction.cashier_shift.expected_cash', 620908.64)
            ->assertJsonPath('transaction.cashier_shift.actual_cash', 621000)
            ->assertJsonPath('transaction.cashier_shift.cash_difference', 91.36)
            ->assertJsonPath('transaction.payment_corrections.0.corrected_by', $this->user->name)
            ->assertJsonPath('transaction.payment_corrections.0.changes.0.from_method', 'instansi')
            ->assertJsonPath('transaction.payment_corrections.0.changes.0.to_method', 'tunai');

        $this->assertSame($saleBefore, $sale->fresh()->getRawOriginal());
        $this->assertSame($paymentBefore, Arr::except($payment->fresh()->getRawOriginal(), ['metode', 'updated_at']));
        $this->assertSame($closedAt, $shift->fresh()->getRawOriginal('closed_at'));
        $this->assertDatabaseCount('cashier_cash_movements', 0);
        $this->assertDatabaseCount('penjualan_payments', 6);
        $correction = PenjualanPaymentCorrectionModel::sole();
        $this->assertSame($this->user->id, $correction->corrected_by);
        $this->assertSame($shift->id, $correction->cashier_shift_id);
        $this->assertSame('Pelanggan membayar tunai, terpilih Instansi.', $correction->reason);
        $this->assertEquals(20908.64, $correction->shift_before['cash_sales']);
        $this->assertEquals(120908.64, $correction->shift_after['cash_sales']);
        $this->getJson(route('penjualan.pos.show', $sale->id))->assertOk()
            ->assertJsonPath('can_correct_payments', true)
            ->assertJsonCount(1, 'payment_corrections');
    }

    public function test_open_shift_can_be_corrected_without_requiring_current_operational_hours(): void
    {
        [$shift, $sale, $payment] = $this->shiftFixture(false);
        $this->putJson(route('penjualan.pos.payments.correct', $sale->id), $this->payload($payment))
            ->assertOk()
            ->assertJsonPath('transaction.cashier_shift.status', 'open')
            ->assertJsonPath('transaction.cashier_shift.expected_cash', 620908.64)
            ->assertJsonPath('transaction.cashier_shift.actual_cash', null)
            ->assertJsonPath('transaction.cashier_shift.cash_difference', null);
        $this->assertNull($shift->fresh()->closed_at);
    }

    public function test_correction_back_to_noncash_reduces_cash_and_adds_a_separate_audit_entry(): void
    {
        [$shift, $sale, $payment] = $this->shiftFixture();
        $this->putJson(route('penjualan.pos.payments.correct', $sale->id), $this->payload($payment))->assertOk();
        $this->putJson(route('penjualan.pos.payments.correct', $sale->id), $this->payload($payment->fresh(), 'qris'))
            ->assertOk()
            ->assertJsonPath('transaction.cashier_shift.cash_sales', 69185.41)
            ->assertJsonPath('transaction.cashier_shift.expected_cash', 569185.41)
            ->assertJsonPath('transaction.cashier_shift.cash_difference', 51814.59)
            ->assertJsonPath('transaction.payment_corrections.0.changes.0.from_method', 'tunai')
            ->assertJsonPath('transaction.payment_corrections.0.changes.0.to_method', 'qris')
            ->assertJsonCount(2, 'transaction.payment_corrections');
        $this->assertEquals(621000, (float) $shift->fresh()->actual_cash);
    }

    public function test_stale_or_repeated_submission_cannot_overwrite_a_later_correction(): void
    {
        [, $sale, $payment] = $this->shiftFixture();
        $payload = $this->payload($payment);
        $this->putJson(route('penjualan.pos.payments.correct', $sale->id), $payload)->assertOk();
        $payload['payments'][0]['metode'] = 'transfer';
        $this->putJson(route('penjualan.pos.payments.correct', $sale->id), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('payments');
        $this->assertSame('tunai', $payment->fresh()->metode);
        $this->assertDatabaseCount('penjualan_payment_corrections', 1);
    }

    public function test_split_payments_are_corrected_together_and_change_is_deducted_once(): void
    {
        [, $sale, $payment] = $this->shiftFixture();
        $payment->update(['amount' => 40000]);
        $second = $sale->payments()->create(['metode' => 'transfer', 'amount' => 60000]);
        $payload = $this->payload($payment);
        $payload['payments'][] = ['id' => $second->id, 'expected_metode' => 'transfer', 'metode' => 'tunai'];

        $stale = $payload;
        $stale['payments'][1]['expected_metode'] = 'qris';
        $this->putJson(route('penjualan.pos.payments.correct', $sale->id), $stale)->assertUnprocessable();
        $this->assertSame('instansi', $payment->fresh()->metode);
        $this->assertSame('transfer', $second->fresh()->metode);

        $this->putJson(route('penjualan.pos.payments.correct', $sale->id), $payload)
            ->assertOk()
            ->assertJsonPath('transaction.cashier_shift.cash_sales', 120908.64)
            ->assertJsonPath('transaction.cashier_shift.cash_difference', 91.36)
            ->assertJsonCount(2, 'transaction.payment_corrections.0.changes');
        $this->assertEquals(40000, (float) $payment->fresh()->amount);
        $this->assertEquals(60000, (float) $second->fresh()->amount);
        $this->assertDatabaseCount('penjualan_payment_corrections', 1);
    }

    #[DataProvider('invalidPayloads')]
    public function test_invalid_corrections_do_not_change_payment_or_shift(string $case): void
    {
        [$shift, $sale, $payment] = $this->shiftFixture();
        $before = $shift->getRawOriginal();
        $payload = $this->payload($payment);
        match ($case) {
            'reason' => $payload['reason'] = '   ',
            'method' => $payload['payments'][0]['metode'] = 'invalid-method',
            'unchanged' => $payload['payments'][0]['metode'] = 'instansi',
            'foreign-payment' => $payload['payments'][0]['id'] = $payment->id - 1,
            'duplicate' => $payload['payments'][] = $payload['payments'][0],
            'amount' => $payload['payments'][0]['amount'] = 1,
            'expected-method' => $payload['payments'][0]['expected_metode'] = 'debit',
        };
        $this->putJson(route('penjualan.pos.payments.correct', $sale->id), $payload)->assertUnprocessable();
        $this->assertSame('instansi', $payment->fresh()->metode);
        $this->assertSame($before, $shift->fresh()->getRawOriginal());
        $this->assertDatabaseCount('penjualan_payment_corrections', 0);
    }

    public static function invalidPayloads(): array
    {
        return array_map(fn ($case) => [$case], ['reason', 'method', 'unchanged', 'foreign-payment', 'duplicate', 'amount', 'expected-method']);
    }

    #[DataProvider('unavailableSales')]
    public function test_unavailable_transactions_cannot_be_corrected(string $case): void
    {
        [, $sale, $payment] = $this->shiftFixture();
        if (in_array($case, ['draft', 'cancelled'], true)) {
            $sale->update(['status' => $case]);
        } elseif ($case === 'no-shift') {
            $sale->update(['cashier_shift_id' => null]);
        } elseif ($case === 'zero-payment') {
            $payment->update(['amount' => 0]);
        } else {
            ReturPenjualanModel::create([
                'branch_id' => $this->branch->id,
                'penjualan_transaction_id' => $sale->id,
                'nomor_retur' => 'RET-CORRECTION',
                'tanggal_retur' => now(),
                'status' => $case === 'draft-return' ? 'draft' : $case,
                'created_by' => $this->user->id,
            ]);
        }
        $this->getJson(route('penjualan.pos.show', $sale->id))->assertOk()->assertJsonPath('can_correct_payments', false);
        $this->putJson(route('penjualan.pos.payments.correct', $sale->id), $this->payload($payment))
            ->assertUnprocessable();
        $this->assertSame('instansi', $payment->fresh()->metode);
        $this->assertDatabaseCount('penjualan_payment_corrections', 0);
    }

    public static function unavailableSales(): array
    {
        return [['draft'], ['cancelled'], ['no-shift'], ['zero-payment'], ['posted'], ['draft-return']];
    }

    public function test_correction_is_scoped_to_the_users_accessible_branches(): void
    {
        [, $sale, $payment] = $this->shiftFixture();
        $this->actingAs(User::factory()->create());
        $this->putJson(route('penjualan.pos.payments.correct', $sale->id), $this->payload($payment))->assertNotFound();
        $this->getJson(route('penjualan.pos.show', $sale->id))->assertNotFound();
        $this->assertSame('instansi', $payment->fresh()->metode);
        $this->assertDatabaseCount('penjualan_payment_corrections', 0);
    }

    public function test_cash_settlements_are_not_editable_or_counted_again_as_pos_cash(): void
    {
        [$shift, $sale, $payment] = $this->shiftFixture(false);
        $journal = FinanceTransactionModel::create([
            'branch_id' => $this->branch->id, 'number' => 'FIN-CORRECT',
            'transaction_date' => now(), 'type' => 'receivable_payment', 'status' => 'posted',
            'amount' => 20000, 'payment_method' => 'tunai', 'description' => 'Pelunasan piutang',
            'source_type' => 'customer_receivable', 'source_id' => $sale->id,
        ]);
        $settlement = $sale->payments()->create([
            'finance_transaction_id' => $journal->id, 'metode' => 'tunai', 'amount' => 20000,
        ]);
        CashierCashMovementModel::create([
            'cashier_shift_id' => $shift->id, 'finance_transaction_id' => $journal->id,
            'type' => 'cash_in', 'amount' => 20000, 'description' => 'Pelunasan piutang',
            'occurred_at' => now(), 'created_by' => $this->user->id,
        ]);
        $this->putJson(route('penjualan.pos.payments.correct', $sale->id), $this->payload($settlement, 'transfer'))
            ->assertUnprocessable();
        $this->putJson(route('penjualan.pos.payments.correct', $sale->id), $this->payload($payment))
            ->assertOk()
            ->assertJsonPath('transaction.cashier_shift.cash_sales', 120908.64)
            ->assertJsonPath('transaction.cashier_shift.cash_in_total', 20000)
            ->assertJsonPath('transaction.cashier_shift.expected_cash', 640908.64)
            ->assertJsonPath('transaction.payments.1.can_correct', false)
            ->assertJsonPath('transaction.payments.1.is_finance_settlement', true);
        $this->assertSame('tunai', $settlement->fresh()->metode);
        $this->assertDatabaseCount('cashier_cash_movements', 1);
    }

    public function test_audit_failure_rolls_back_the_payment_and_shift_changes(): void
    {
        [$shift, $sale, $payment] = $this->shiftFixture();
        $before = $shift->getRawOriginal();
        $event = 'eloquent.creating: '.PenjualanPaymentCorrectionModel::class;
        $this->app['events']->listen($event, function () {
            throw new RuntimeException('Audit storage failed.');
        });
        try {
            $this->putJson(route('penjualan.pos.payments.correct', $sale->id), $this->payload($payment))->assertStatus(500);
        } finally {
            $this->app['events']->forget($event);
        }
        $this->assertSame('instansi', $payment->fresh()->metode);
        $this->assertSame($before, $shift->fresh()->getRawOriginal());
        $this->assertDatabaseCount('penjualan_payment_corrections', 0);
    }

    public function test_history_still_loads_when_the_correction_migration_is_not_installed(): void
    {
        [$shift, $sale, $payment] = $this->shiftFixture();
        $before = $shift->getRawOriginal();
        Schema::drop('penjualan_payment_corrections');

        $this->getJson(route('penjualan.pos.show', $sale->id))->assertOk()
            ->assertJsonPath('can_correct_payments', false)
            ->assertJsonPath('payments.0.metode', 'instansi')
            ->assertJsonCount(0, 'payment_corrections');
        $this->get(route('penjualan.pos.history'))->assertOk();
        $this->putJson(route('penjualan.pos.payments.correct', $sale->id), $this->payload($payment))->assertUnprocessable();
        $this->assertSame('instansi', $payment->fresh()->metode);
        $this->assertSame($before, $shift->fresh()->getRawOriginal());
    }

    private function payload(PenjualanPaymentModel $payment, string $method = 'tunai'): array
    {
        return [
            'reason' => 'Pelanggan membayar tunai, terpilih Instansi.',
            'payments' => [['id' => $payment->id, 'expected_metode' => $payment->metode, 'metode' => $method]],
        ];
    }

    private function shiftFixture(bool $closed = true): array
    {
        $shift = CashierShiftModel::create([
            'branch_id' => $this->branch->id, 'user_id' => $this->user->id,
            'shift_number' => 'KS-CORRECTION-001', 'status' => $closed ? 'closed' : 'open',
            'opening_amount' => 500000, 'cash_sales' => 20908.64, 'expected_cash' => 520908.64,
            'actual_cash' => $closed ? 621000 : null, 'cash_difference' => $closed ? 100091.36 : null,
            'opened_at' => now()->subHours(12), 'closed_at' => $closed ? now()->subHours(5) : null,
            'closing_notes' => $closed ? 'Kas dihitung sesuai uang fisik.' : null,
        ]);
        foreach ([[9069.92, 10000], [51723.23, 100000], [30233.70, 30233.70], [5094.90, 20000], [18113.54, 50000], [6673.35, 20000]] as $index => [$total, $tendered]) {
            $sale = PenjualanTransactionModel::create([
                'branch_id' => $this->branch->id, 'cashier_shift_id' => $shift->id,
                'nomor_transaksi' => 'PJ-CORRECTION-'.$index, 'tanggal_transaksi' => now()->subHours(8),
                'jenis_transaksi' => 'penjualan_bebas', 'status' => 'completed', 'payment_status' => 'paid',
                'grand_total' => $total, 'total_bayar' => $tendered, 'kembalian' => round($tendered - $total, 2),
                'created_by' => $this->user->id, 'completed_by' => $this->user->id, 'completed_at' => now()->subHours(8),
            ]);
            $payment = $sale->payments()->create([
                'metode' => $index === 1 ? 'instansi' : 'tunai', 'amount' => $tendered,
                'reference_no' => 'REF-'.$index, 'catatan' => 'Catatan pembayaran asli.',
                'paid_at' => now()->subHours(8), 'received_by' => $this->user->id,
            ]);
            if ($index === 1) {
                $target = [$shift, $sale, $payment];
            }
        }

        return array_map(fn ($model) => $model->fresh(), $target);
    }
}
