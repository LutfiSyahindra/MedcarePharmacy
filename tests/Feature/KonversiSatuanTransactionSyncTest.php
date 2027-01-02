<?php

namespace Tests\Feature;

use App\Models\BranchModel;
use App\Models\DistributorModel;
use App\Models\KonversiSatuanModel;
use App\Models\MarginsModel;
use App\Models\MasterObatModel;
use App\Models\Menu\PembelianPenerimaan\PembelianDetailModel;
use App\Models\Menu\PembelianPenerimaan\PembelianModel;
use App\Models\Menu\PembelianPenerimaan\PenerimaanBarangDetailModel;
use App\Models\Menu\PembelianPenerimaan\PenerimaanBarangModel;
use App\Models\Menu\Stok\KartuStokModel;
use App\Models\Menu\Stok\StokBatchModel;
use App\Models\SatuansModel;
use App\Models\User;
use App\Services\Menu\Stok\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class KonversiSatuanTransactionSyncTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private BranchModel $branch;

    private MasterObatModel $medicine;

    private SatuansModel $box;

    private KonversiSatuanModel $conversion;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->branch = BranchModel::create(['code' => 'SYNC', 'name' => 'Cabang Konversi', 'is_active' => true]);
        $this->user->branches()->attach($this->branch);
        $tablet = SatuansModel::create(['kode' => 'TAB', 'nama' => 'Tablet', 'is_active' => true]);
        $this->box = SatuansModel::create(['kode' => 'BOX', 'nama' => 'Box', 'is_active' => true]);
        $this->medicine = MasterObatModel::create([
            'kode_obat' => 'SYNC', 'nama_obat' => 'Obat Konversi', 'satuan_id' => $tablet->id, 'is_active' => true,
        ]);
        $this->conversion = KonversiSatuanModel::create([
            'obat_id' => $this->medicine->id, 'satuan_id' => $this->box->id, 'konversi' => 10, 'is_default' => true,
        ]);
        $this->actingAs($this->user);
    }

    public function test_editor_exposes_an_unchecked_option_for_existing_transactions(): void
    {
        $this->get(route('konversiSatuanObat.konversiSatuanObat'))->assertOk()
            ->assertSee('Terapkan ke PO dan penerimaan')
            ->assertSee('name="apply_to_transactions" value="1" aria-describedby=', false);
    }

    #[DataProvider('orderStatuses')]
    public function test_opt_in_updates_draft_receipts_for_every_order_status_without_changing_document_values(string $status): void
    {
        [$order, $poDetail] = $this->order($status);
        [$receipt, $detail] = $this->receipt($order, $poDetail, 'draft');
        $headerBefore = $receipt->getRawOriginal();
        $orderBefore = $order->getRawOriginal();
        $pack = SatuansModel::create(['kode' => 'PACK', 'nama' => 'Pack', 'is_active' => true]);

        $this->save(20, ['satuan_id' => [$pack->id]])->assertOk()
            ->assertJsonPath('data.po_sync.updated_items', 1)
            ->assertJsonPath('data.po_sync.updated_receipt_items', 1)
            ->assertJsonPath('data.po_sync.adjusted_stock_items', 0);

        $this->assertSame($orderBefore, $order->fresh()->getRawOriginal());
        $this->assertSame($headerBefore, $receipt->fresh()->getRawOriginal());
        $this->assertEquals(5, $poDetail->fresh()->qty);
        $this->assertEquals(20, $detail->fresh()->konversi_satuan);
        $this->assertEquals(40, $detail->fresh()->qty_diterima_stok);
        $this->assertEquals(50, $detail->fresh()->harga_beli_stok);
        $this->assertEquals(2, $detail->fresh()->qty_diterima);
        $this->assertEquals(1998, $detail->fresh()->total);
        $this->assertSame('Pack', $detail->fresh()->satuan_beli);
        $this->assertSame('Tablet', $detail->fresh()->satuan_stok);
        $this->assertDatabaseCount('kartu_stok', 0);
        $this->getJson(route('pembelian.getKonversiSatuan', ['obat_ids' => [$this->medicine->id]]))
            ->assertOk()->assertJsonPath($this->medicine->id.'.0.satuan.nama', 'Pack');
    }

    public static function orderStatuses(): array
    {
        return array_map(fn ($status) => [$status], ['draft', 'waiting_approval', 'approved', 'rejected', 'diterima_sebagian', 'selesai']);
    }

    #[DataProvider('discountRecipients')]
    public function test_posted_receipts_reconcile_stock_and_costs_preserve_financial_values_and_can_be_reversed(string $recipient, float $expectedPrice): void
    {
        [$order, $poDetail] = $this->order('selesai');
        [$receipt, $detail] = $this->receipt($order, $poDetail, 'posted', $recipient);
        $originalBatchId = $detail->fresh()->stok_batch_id;
        $originalMovement = KartuStokModel::firstOrFail()->getRawOriginal();
        $headerBefore = $receipt->getRawOriginal();

        $this->save(20)->assertOk()->assertJsonPath('data.po_sync.adjusted_stock_items', 1)
            ->assertJsonPath('data.po_sync.updated_receipts', 1);

        $detail->refresh();
        $this->assertEquals(40, $detail->qty_diterima_stok);
        $this->assertEquals($expectedPrice, $detail->harga_beli_stok);
        $this->assertEquals(5, $detail->biaya_lain_stok);
        $this->assertEquals(40, StokBatchModel::sum('qty'));
        $this->assertEquals(0, StokBatchModel::findOrFail($originalBatchId)->qty);
        $this->assertEquals($expectedPrice, $detail->stokBatch->harga_beli);
        $this->assertEquals(75, $detail->stokBatch->harga_jual);
        $this->assertSame($originalMovement, KartuStokModel::firstOrFail()->getRawOriginal());
        $this->assertDatabaseHas('kartu_stok', ['jenis_mutasi' => 'penyesuaian_keluar', 'qty_keluar' => 40]);
        $this->assertDatabaseHas('kartu_stok', ['jenis_mutasi' => 'penyesuaian_masuk', 'qty_masuk' => 40]);
        $this->assertSame($headerBefore, $receipt->fresh()->getRawOriginal());
        $this->assertSame('selesai', $order->fresh()->status);
        $this->assertEquals(1998, $detail->total);

        $movementCount = KartuStokModel::count();
        $this->save(20)->assertOk()->assertJsonPath('data.po_sync.updated_receipt_items', 0);
        $this->assertSame($movementCount, KartuStokModel::count());
        app(StockService::class)->reverseReceipt($receipt, $detail->fresh());
        $this->assertEquals(0, StokBatchModel::sum('qty'));
    }

    public static function discountRecipients(): array
    {
        return [['pasien', 45], ['apotek', 50]];
    }

    #[DataProvider('boxConversionPaths')]
    public function test_margin_selling_price_becomes_per_piece_after_changing_one_box_to_five_pieces(array $factors, bool $changeMargin): void
    {
        $margin = MarginsModel::create([
            'tingkat' => 'obat', 'reference_id' => $this->medicine->id, 'faktor_jual' => 1.15, 'is_active' => true,
        ]);
        $this->conversion->update(['konversi' => 1]);
        [$order, $poDetail] = $this->order();
        [$receipt, $detail] = $this->receipt($order, $poDetail, 'draft');
        $receipt->update(['status' => 'posted', 'posted_at' => now(), 'diskon_untuk' => 'pasien']);
        $detail->update([
            'qty_diterima' => 1, 'qty_diterima_stok' => 1, 'konversi_satuan' => 1,
            'harga_beli' => 41500, 'harga_beli_stok' => 40670,
            'diskon_1' => 2, 'diskon' => 2, 'subtotal' => 41500, 'nilai_diskon' => 830,
            'alokasi_biaya_lain' => 0, 'biaya_lain_stok' => 0,
        ]);
        app(StockService::class)->recordReceipt($receipt, $detail, 51915.26);
        $originalBatch = $detail->fresh()->stokBatch;
        $this->assertSame($margin->id, $originalBatch->margin_id);
        $headerBefore = $receipt->fresh()->getRawOriginal();

        if ($changeMargin) {
            $margin->update(['faktor_jual' => 1.9, 'is_active' => false]);
        }
        foreach ($factors as $factor) {
            $this->save($factor)->assertOk();
        }

        $batch = $detail->fresh()->stokBatch;
        $this->assertEquals(5, $batch->qty);
        $this->assertEquals(8134, $batch->harga_beli);
        $this->assertEquals(10383.05, $batch->harga_jual);
        $this->assertSame($margin->id, $batch->margin_id);
        $this->assertSame('1.150', $batch->margin_factor);
        $this->assertEquals(51915.26, $originalBatch->refresh()->harga_jual);
        $this->assertSame($headerBefore, $receipt->fresh()->getRawOriginal());
        $this->getJson(route('stok.batchTable', ['obat_id' => $this->medicine->id]))->assertOk()
            ->assertJsonPath('data.0.harga_jual_sesudah_diskon', 10383.05)
            ->assertJsonPath('data.0.harga_jual_sebelum_diskon', 10594.95)
            ->assertJsonPath('data.0.nilai_stok_jual', 51915.25);
    }

    public static function boxConversionPaths(): array
    {
        return [[[5], false], [[3, 5], false], [[3, 5], true]];
    }

    public function test_manual_selling_price_follows_the_conversion_ratio_even_with_an_active_margin_rule(): void
    {
        MarginsModel::create([
            'tingkat' => 'obat', 'reference_id' => $this->medicine->id, 'faktor_jual' => 1.9, 'is_active' => true,
        ]);
        [$order, $poDetail] = $this->order();
        [, $detail] = $this->receipt($order, $poDetail, 'posted');
        $originalBatch = $detail->fresh()->stokBatch;

        $this->save(20)->assertOk();

        $batch = $detail->fresh()->stokBatch;
        $this->assertEquals(75, $batch->harga_jual);
        $this->assertNull($batch->margin_id);
        $this->assertNull($batch->margin_factor);
        $this->assertEquals(150, $originalBatch->refresh()->harga_jual);
        $this->assertDatabaseHas('riwayat_harga', ['stok_batch_id' => $batch->id, 'harga_jual_baru' => 75]);
        $this->save(5)->assertOk();
        $this->assertEquals(300, $detail->fresh()->stokBatch->harga_jual);
    }

    public function test_manual_selling_price_changes_when_hpp_stays_zero(): void
    {
        [$order, $poDetail] = $this->order();
        [$receipt, $detail] = $this->receipt($order, $poDetail, 'draft');
        $receipt->update(['status' => 'posted', 'posted_at' => now(), 'diskon_untuk' => 'pasien']);
        $detail->update(['harga_beli' => 0, 'harga_beli_stok' => 0, 'subtotal' => 0, 'nilai_diskon' => 0]);
        app(StockService::class)->recordReceipt($receipt, $detail, 100, useMargin: false);

        $this->save(20)->assertOk();

        $batch = $detail->fresh()->stokBatch;
        $this->assertEquals(0, $batch->harga_beli);
        $this->assertEquals(50, $batch->harga_jual);
        $this->assertEquals(40, $batch->qty);
    }

    public function test_manually_overridden_margin_price_also_follows_the_conversion_ratio(): void
    {
        MarginsModel::create([
            'tingkat' => 'obat', 'reference_id' => $this->medicine->id, 'faktor_jual' => 1.15, 'is_active' => true,
        ]);
        [$order, $poDetail] = $this->order();
        [$receipt, $detail] = $this->receipt($order, $poDetail, 'draft');
        $receipt->update(['status' => 'posted', 'posted_at' => now(), 'diskon_untuk' => 'pasien']);
        $detail->update(['harga_beli_stok' => 90, 'alokasi_biaya_lain' => 200, 'biaya_lain_stok' => 10]);
        $stockService = app(StockService::class);
        $stockService->recordReceipt($receipt, $detail, 124.89);
        $batch = $detail->fresh()->stokBatch;
        $stockService->updateBatchSellingPrice($batch->id, 150, 'Penyesuaian harga manual');

        $this->save(20)->assertOk();

        $this->assertEquals(75, $detail->fresh()->stokBatch->harga_jual);
        $this->assertSame('1.150', $detail->fresh()->stokBatch->margin_factor);
    }

    public function test_stock_already_consumed_is_preserved_when_the_conversion_increases(): void
    {
        [$order, $poDetail] = $this->order();
        [$receipt, $detail] = $this->receipt($order, $poDetail, 'posted');
        $this->consume($detail, 5);
        $outbound = KartuStokModel::orderByDesc('id')->firstOrFail()->getRawOriginal();

        $this->save(20)->assertOk();

        $this->assertEquals(35, StokBatchModel::sum('qty'));
        $this->assertEquals(40, $detail->fresh()->qty_diterima_stok);
        $this->assertSame($outbound, KartuStokModel::findOrFail($outbound['id'])->getRawOriginal());
        $this->assertSame('posted', $receipt->fresh()->status);
    }

    public function test_fixed_package_price_survives_a_conversion_correction_into_another_cost_layer(): void
    {
        [$order, $poDetail] = $this->order();
        [, $detail] = $this->receipt($order, $poDetail, 'posted');
        app(StockService::class)->updateBatchSellingPrice(
            $detail->fresh()->stok_batch_id, 1200, 'Harga box terpisah', $this->user->id, $this->box->id
        );

        $this->save(20)->assertOk();

        $batch = $detail->fresh()->stokBatch;
        $this->assertEquals(75, $batch->harga_jual);
        $this->assertEquals(1200, $batch->harga_jual_satuan[$this->box->id]);
        $this->assertEquals(40, $batch->qty);
    }

    public function test_corrected_discount_recipient_survives_a_later_conversion_correction(): void
    {
        [$order, $poDetail] = $this->order();
        [$receipt, $detail] = $this->receipt($order, $poDetail, 'posted');
        $scope = [
            'branch_id' => $this->branch->id, 'tingkat' => 'obat', 'reference_ids' => [$this->medicine->id],
            'diskon_untuk' => 'apotek', 'alasan' => 'Koreksi penerima diskon',
        ];
        $preview = $this->postJson(route('stok.discount.preview'), $scope)->assertOk();
        $this->putJson(route('stok.discount.apply'), $scope + ['preview_token' => $preview->json('preview_token')])->assertOk();
        $this->assertEquals(100, $detail->fresh()->stokBatch->harga_beli);

        $this->save(20)->assertOk();

        $batch = $detail->fresh()->stokBatch;
        $this->assertEquals(50, $batch->harga_beli);
        $this->assertEquals('apotek', $batch->diskon_untuk);
        $this->assertEquals(40, $batch->qty);
        $this->assertEquals('pasien', $receipt->fresh()->diskon_untuk);
    }

    public function test_shared_receipts_are_reconciled_together_when_reducing_a_partially_consumed_batch(): void
    {
        [$order, $poDetail] = $this->order();
        [, $first] = $this->receipt($order, $poDetail, 'posted');
        [, $second] = $this->receipt($order, $poDetail, 'posted');
        $this->assertSame($first->stok_batch_id, $second->stok_batch_id);
        $this->consume($first, 15);

        $this->save(5)->assertOk();

        $this->assertEquals(5, StokBatchModel::sum('qty'));
        $this->assertEquals(10, $first->fresh()->qty_diterima_stok);
        $this->assertEquals(10, $second->fresh()->qty_diterima_stok);
        $this->assertEquals(180, StokBatchModel::where('qty', '>', 0)->firstOrFail()->harga_beli);
        foreach ([$first, $second] as $detail) {
            $movements = KartuStokModel::where('reference_type', PenerimaanBarangModel::class)->where('reference_detail_id', $detail->id);
            $this->assertEquals(10, (clone $movements)->sum('qty_masuk') - (clone $movements)->sum('qty_keluar'));
        }
    }

    public function test_reducing_conversion_adjusts_available_stock_without_replaying_the_receipt(): void
    {
        [$order, $poDetail] = $this->order();
        [, $detail] = $this->receipt($order, $poDetail, 'posted');
        $this->consume($detail, 5);

        $this->save(5)->assertOk();

        $this->assertEquals(5, StokBatchModel::sum('qty'));
        $this->assertEquals(10, $detail->fresh()->qty_diterima_stok);
        $this->assertEquals(180, $detail->fresh()->harga_beli_stok);
    }

    public function test_insufficient_stock_rolls_back_the_conversion_and_receipt(): void
    {
        [$order, $poDetail] = $this->order();
        [, $detail] = $this->receipt($order, $poDetail, 'posted');
        $this->consume($detail, 15);
        $original = $detail->fresh()->getRawOriginal();
        $movementCount = KartuStokModel::count();

        $this->save(1)->assertUnprocessable()->assertJsonValidationErrors('konversi');

        $this->assertEquals(10, $this->conversion->fresh()->konversi);
        $this->assertSame($original, $detail->fresh()->getRawOriginal());
        $this->assertEquals(5, StokBatchModel::sum('qty'));
        $this->assertSame($movementCount, KartuStokModel::count());
    }

    public function test_cancelled_receipts_get_the_snapshot_without_adding_stock(): void
    {
        [$order, $poDetail] = $this->order();
        [$receipt, $detail] = $this->receipt($order, $poDetail, 'posted');
        app(StockService::class)->reverseReceipt($receipt, $detail);
        $receipt->update(['status' => 'cancelled', 'cancelled_at' => now()]);
        $movementCount = KartuStokModel::count();

        $this->save(20)->assertOk()->assertJsonPath('data.po_sync.adjusted_stock_items', 0);

        $this->assertSame('cancelled', $receipt->fresh()->status);
        $this->assertEquals(40, $detail->fresh()->qty_diterima_stok);
        $this->assertEquals(0, StokBatchModel::sum('qty'));
        $this->assertSame($movementCount, KartuStokModel::count());
    }

    public function test_missing_unit_on_a_received_po_is_filled_and_its_receipt_is_synchronized(): void
    {
        [$order, $poDetail] = $this->order();
        $poDetail->update(['satuan_konversi' => null]);
        [, $detail] = $this->receipt($order, $poDetail, 'draft');
        $detail->update(['satuan_beli' => 'Tablet', 'konversi_satuan' => 1, 'qty_diterima_stok' => 2, 'harga_beli_stok' => 1000]);

        $this->save(10)->assertOk()->assertJsonPath('data.po_sync.updated_receipt_items', 1);

        $this->assertSame($this->conversion->id, $poDetail->fresh()->satuan_konversi);
        $this->assertEquals(20, $detail->fresh()->qty_diterima_stok);
        $this->assertSame('Box', $detail->fresh()->satuan_beli);
    }

    public function test_opt_in_does_not_replace_another_purchase_unit_with_the_default(): void
    {
        [$order, $poDetail] = $this->order();
        $strip = SatuansModel::create(['kode' => 'STR', 'nama' => 'Strip']);
        $conversion = KonversiSatuanModel::create(['obat_id' => $this->medicine->id, 'satuan_id' => $strip->id, 'konversi' => 5]);
        $poDetail->update(['satuan_konversi' => $conversion->id]);
        [, $detail] = $this->receipt($order, $poDetail, 'draft');
        $detail->update(['satuan_beli' => 'Strip', 'konversi_satuan' => 5, 'qty_diterima_stok' => 10, 'harga_beli_stok' => 200]);
        $original = $detail->fresh()->getRawOriginal();

        $this->save(20)->assertOk();

        $this->assertSame($conversion->id, $poDetail->fresh()->satuan_konversi);
        $this->assertSame($original, $detail->fresh()->getRawOriginal());
    }

    public function test_unchecked_option_rejects_changes_to_used_units_without_mutating_documents(): void
    {
        [$order, $poDetail] = $this->order();
        [, $detail] = $this->receipt($order, $poDetail, 'draft');
        $before = $detail->getRawOriginal();

        $this->save(20, ['apply_to_transactions' => false])->assertUnprocessable()->assertJsonValidationErrors('konversi');

        $this->assertEquals(10, $this->conversion->fresh()->konversi);
        $this->assertSame($before, $detail->fresh()->getRawOriginal());
    }

    public function test_other_branch_references_prevent_partial_updates_of_a_shared_conversion(): void
    {
        [$order, $poDetail] = $this->order();
        [, $detail] = $this->receipt($order, $poDetail, 'draft');
        [$otherOrder] = $this->order();
        $otherBranch = BranchModel::create(['code' => 'OTHER', 'name' => 'Cabang Lain', 'is_active' => true]);
        $otherOrder->update(['branch_id' => $otherBranch->id]);
        $before = $detail->getRawOriginal();

        $this->save(20)->assertUnprocessable()->assertJsonValidationErrors('apply_to_transactions');

        $this->assertEquals(10, $this->conversion->fresh()->konversi);
        $this->assertSame($before, $detail->fresh()->getRawOriginal());
    }

    public function test_legacy_update_endpoint_supports_the_same_explicit_option(): void
    {
        [$order, $poDetail] = $this->order();
        [, $detail] = $this->receipt($order, $poDetail, 'draft');

        $this->putJson(route('konversiSatuanObat.update', $this->conversion->id), [
            'obat_id' => $this->medicine->id, 'satuan_id' => $this->box->id,
            'konversi' => 20, 'is_default' => 1, 'apply_to_transactions' => true,
        ])->assertOk()->assertJsonPath('po_sync.updated_receipt_items', 1);

        $this->assertEquals(40, $detail->fresh()->qty_diterima_stok);
    }

    public function test_purchase_order_inline_editor_can_update_a_used_unit_and_its_posted_receipt(): void
    {
        [$order, $poDetail] = $this->order();
        [, $detail] = $this->receipt($order, $poDetail, 'posted');

        $this->postJson(route('pembelian.storeKonversiSatuan'), [
            'obat_id' => $this->medicine->id,
            'conversions' => [['id' => $this->conversion->id, 'satuan_id' => $this->box->id, 'konversi' => 20]],
            'apply_to_transactions' => true,
        ])->assertOk()->assertJsonPath('po_sync.updated_receipt_items', 1);

        $this->assertEquals(20, $this->conversion->fresh()->konversi);
        $this->assertEquals(40, $detail->fresh()->qty_diterima_stok);
        $this->assertEquals(40, StokBatchModel::sum('qty'));
    }

    public function test_receipt_write_failure_rolls_back_master_and_stock_adjustments(): void
    {
        [$order, $poDetail] = $this->order();
        [, $detail] = $this->receipt($order, $poDetail, 'posted');
        $before = $detail->fresh()->getRawOriginal();
        DB::unprepared("CREATE TRIGGER reject_receipt_conversion BEFORE UPDATE ON penerimaan_barang_detail WHEN NEW.konversi_satuan = 20 BEGIN SELECT RAISE(ABORT, 'Simulated receipt write failure'); END");

        $this->save(20)->assertStatus(500);

        $this->assertEquals(10, $this->conversion->fresh()->konversi);
        $this->assertSame($before, $detail->fresh()->getRawOriginal());
        $this->assertEquals(20, StokBatchModel::sum('qty'));
        $this->assertDatabaseCount('kartu_stok', 1);
        $this->assertDatabaseCount('stok_batches', 1);
    }

    public function test_corrected_receipt_uses_its_own_cost_layer_when_another_receipt_shares_the_original_batch(): void
    {
        [$order, $poDetail] = $this->order();
        [, $detail] = $this->receipt($order, $poDetail, 'posted');
        [$otherOrder, $otherPoDetail] = $this->order();
        $otherPoDetail->update(['obat_id' => $this->medicine->id, 'satuan_konversi' => null]);
        [$otherReceipt, $otherDetail] = $this->receipt($otherOrder, $otherPoDetail, 'posted');
        // This historical receipt is detached from its PO item and must retain its own snapshot.
        $otherDetail->update(['purchase_order_detail_id' => null]);
        $otherSnapshot = $otherDetail->fresh()->getRawOriginal();
        $sharedBatchId = $detail->fresh()->stok_batch_id;
        $this->assertEquals($sharedBatchId, $otherDetail->fresh()->stok_batch_id);

        $this->save(20)->assertOk();

        $this->assertEquals(20, StokBatchModel::findOrFail($sharedBatchId)->qty);
        $this->assertEquals(90, StokBatchModel::findOrFail($sharedBatchId)->harga_beli);
        $this->assertEquals(40, $detail->fresh()->stokBatch->qty);
        $this->assertEquals(45, $detail->fresh()->stokBatch->harga_beli);
        $this->assertSame($otherSnapshot, $otherDetail->fresh()->getRawOriginal());
        $this->assertSame('posted', $otherReceipt->fresh()->status);
    }

    private function order(string $status = 'approved'): array
    {
        $supplier = DistributorModel::firstOrCreate(['kode' => 'SYNC'], ['nama' => 'Supplier Konversi']);
        $order = PembelianModel::create([
            'no_po' => 'PO-SYNC-'.(PembelianModel::count() + 1), 'branch_id' => $this->branch->id,
            'distributor_id' => $supplier->id, 'tanggal_po' => '2026-12-30',
            'status' => 'approved', 'created_by' => $this->user->id, 'total_estimasi' => 5000,
        ]);
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('PRAGMA ignore_check_constraints = ON');
        }
        $order->update(['status' => $status]);
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('PRAGMA ignore_check_constraints = OFF');
        }
        $poDetail = $order->details()->create([
            'obat_id' => $this->medicine->id, 'qty' => 5, 'satuan_konversi' => $this->conversion->id,
            'harga_estimasi' => 1000, 'subtotal' => 5000,
        ]);

        return [$order->refresh(), $poDetail->refresh()];
    }

    private function receipt(PembelianModel $order, PembelianDetailModel $poDetail, string $status, string $recipient = 'pasien'): array
    {
        $receipt = PenerimaanBarangModel::create([
            'nomor_penerimaan' => 'PB-SYNC-'.(PenerimaanBarangModel::count() + 1),
            'purchase_order_id' => $order->id, 'distributor_id' => $order->distributor_id,
            'nomor_faktur' => 'INV-'.$order->id, 'tanggal_penerimaan' => '2026-12-30',
            'status' => $status, 'created_by' => $this->user->id, 'posted_by' => $status === 'posted' ? $this->user->id : null,
            'posted_at' => $status === 'posted' ? now() : null, 'diskon_untuk' => $status === 'posted' ? $recipient : null,
            'total_qty' => 2, 'subtotal' => 2000, 'total_diskon' => 200, 'total_ppn' => 198, 'grand_total' => 1998,
        ]);
        $detail = $receipt->details()->create([
            'purchase_order_detail_id' => $poDetail->id, 'obat_id' => $this->medicine->id,
            'qty_po' => 5, 'qty_diterima' => 2, 'qty_diterima_stok' => 20, 'konversi_satuan' => 10,
            'satuan_beli' => 'Box', 'satuan_stok' => 'Tablet', 'no_batch' => 'SYNC-BATCH', 'expired_date' => '2028-12-30',
            'harga_beli' => 1000, 'harga_beli_stok' => $status === 'posted' && $recipient === 'pasien' ? 90 : 100,
            'diskon_1' => 10, 'diskon' => 10, 'ppn' => 11,
            'subtotal' => 2000, 'nilai_diskon' => 200, 'nilai_ppn' => 198, 'total' => 1998,
            'alokasi_biaya_lain' => $status === 'posted' ? 200 : 0, 'biaya_lain_stok' => $status === 'posted' ? 10 : 0,
        ]);
        if ($status === 'posted') {
            app(StockService::class)->recordReceipt($receipt, $detail, 150, useMargin: false);
        }

        return [$receipt->refresh(), $detail->refresh()];
    }

    private function consume(PenerimaanBarangDetailModel $detail, float $qty): void
    {
        app(StockService::class)->recordManualMutation([
            'obat_id' => $this->medicine->id, 'stok_batch_id' => $detail->fresh()->stok_batch_id,
            'qty' => $qty, 'jenis_mutasi' => 'penyesuaian_keluar',
        ]);
    }

    private function save(int $factor, array $overrides = [])
    {
        return $this->putJson(route('konversiSatuanObat.sync', $this->medicine->id), [
            'conversion_id' => [$this->conversion->id], 'satuan_id' => [$this->box->id],
            'konversi' => [$factor], 'is_default' => [1], 'apply_to_transactions' => true,
            ...$overrides,
        ]);
    }
}
