<?php

namespace Tests\Feature;

use App\Models\BranchModel;
use App\Models\DistributorModel;
use App\Models\GolonganModel;
use App\Models\KonversiSatuanModel;
use App\Models\MainGolonganModel;
use App\Models\MarginsModel;
use App\Models\MasterObatModel;
use App\Models\Menu\PembelianPenerimaan\PembelianModel;
use App\Models\Menu\PembelianPenerimaan\PenerimaanBarangDetailModel;
use App\Models\Menu\PembelianPenerimaan\PenerimaanBarangModel;
use App\Models\Menu\Stok\KartuStokModel;
use App\Models\Menu\Stok\RiwayatHargaModel;
use App\Models\Menu\Stok\StokBatchModel;
use App\Models\SatuansModel;
use App\Models\SubGolonganModel;
use App\Models\User;
use App\Services\Menu\Stok\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PostedStockDiscountRecipientTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private BranchModel $branch;

    private GolonganModel $group;

    private MainGolonganModel $main;

    private SubGolonganModel $sub;

    private SatuansModel $unit;

    private SatuansModel $box;

    private MasterObatModel $medicine;

    private PenerimaanBarangModel $receipt;

    private PenerimaanBarangDetailModel $detail;

    private StokBatchModel $batch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->branch = BranchModel::create(['code' => 'DISC-EDIT', 'name' => 'Cabang Diskon', 'is_active' => true]);
        $this->user = User::factory()->create(['branch_id' => $this->branch->id]);
        $this->user->branches()->attach($this->branch->id);
        $this->actingAs($this->user);
        $this->group = GolonganModel::create(['kode' => 'DISC-GROUP', 'nama' => 'Golongan Uji']);
        $this->main = MainGolonganModel::create(['golongan_id' => $this->group->id, 'kode' => 'DISC-MAIN', 'nama' => 'Main Uji']);
        $this->sub = SubGolonganModel::create(['main_golongan_id' => $this->main->id, 'kode' => 'DISC-SUB', 'nama' => 'Sub Uji']);
        $this->unit = SatuansModel::create(['kode' => 'DISC-PCS', 'nama' => 'Pieces']);
        $this->box = SatuansModel::create(['kode' => 'DISC-BOX', 'nama' => 'Box']);
        $this->medicine = MasterObatModel::create([
            'kode_obat' => 'DISC-001', 'nama_obat' => 'Barang Terposting', 'satuan_id' => $this->unit->id,
            'golongan_id' => $this->group->id, 'main_golongan_id' => $this->main->id, 'sub_golongan_id' => $this->sub->id,
        ]);
        $conversion = KonversiSatuanModel::create([
            'obat_id' => $this->medicine->id, 'satuan_id' => $this->box->id, 'konversi' => 100, 'is_default' => true,
        ]);
        MarginsModel::create(['tingkat' => 'golongan', 'reference_id' => $this->group->id, 'faktor_jual' => 1.2, 'is_active' => true]);
        $supplier = DistributorModel::create(['kode' => 'DISC-SUP', 'nama' => 'Supplier Uji']);
        $po = PembelianModel::create([
            'no_po' => 'PO-DISC-EDIT', 'branch_id' => $this->branch->id, 'distributor_id' => $supplier->id,
            'tanggal_po' => today(), 'status' => 'approved', 'created_by' => $this->user->id,
        ]);
        $poDetail = $po->details()->create(['obat_id' => $this->medicine->id, 'qty' => 1, 'satuan_konversi' => $conversion->id]);
        $this->receipt = PenerimaanBarangModel::create([
            'nomor_penerimaan' => 'PB-DISC-EDIT', 'purchase_order_id' => $po->id, 'distributor_id' => $supplier->id,
            'nomor_faktur' => 'INV-DISC-EDIT', 'tanggal_penerimaan' => today(), 'status' => 'posted',
            'diskon_untuk' => 'pasien', 'subtotal' => 10000, 'total_diskon' => 1000, 'grand_total' => 9000,
            'biaya_lain' => 480, 'created_by' => $this->user->id, 'posted_by' => $this->user->id, 'posted_at' => now(),
        ]);
        $this->detail = $this->receipt->details()->create([
            'purchase_order_detail_id' => $poDetail->id, 'obat_id' => $this->medicine->id,
            'qty_po' => 1, 'qty_diterima' => 1, 'qty_diterima_stok' => 100, 'konversi_satuan' => 100,
            'satuan_beli' => 'Box', 'satuan_stok' => 'Pieces', 'no_batch' => 'DISC-BATCH', 'expired_date' => today()->addYear(),
            'harga_beli' => 10000, 'harga_beli_stok' => 90, 'diskon_1' => 10, 'diskon' => 10, 'ppn' => 0,
            'subtotal' => 10000, 'nilai_diskon' => 1000, 'total' => 9000, 'alokasi_biaya_lain' => 480, 'biaya_lain_stok' => 4.8,
        ]);
        app(StockService::class)->recordReceipt($this->receipt, $this->detail, 112.8);
        $this->batch = $this->detail->fresh()->stokBatch;
    }

    public function test_preview_is_read_only_and_apply_reprices_current_stock_with_audit(): void
    {
        $receiptBefore = $this->receipt->fresh()->getAttributes();
        $detailBefore = $this->detail->fresh()->getAttributes();
        $preview = $this->postJson(route('stok.discount.preview'), $this->scope())->assertOk()
            ->assertJsonPath('summary.changed_count', 1)
            ->assertJsonPath('rows.0.before.diskon_untuk', 'pasien')
            ->assertJsonPath('rows.0.after.diskon_untuk', 'apotek')
            ->assertJsonPath('rows.0.after.harga_beli', 100)
            ->assertJsonPath('rows.0.after.harga_jual', 124.8);
        $this->assertEquals(90, $this->batch->fresh()->harga_beli);
        $this->assertDatabaseCount('stock_discount_adjustments', 0);
        $this->applyPreview($preview->json('preview_token'))->assertOk()->assertJsonPath('changed_count', 1);

        $this->batch->refresh();
        $this->assertEquals(100, $this->batch->qty);
        $this->assertEquals(100, $this->batch->harga_beli);
        $this->assertEquals(124.8, $this->batch->harga_jual);
        $this->assertEquals('apotek', $this->batch->diskon_untuk);
        $this->assertEquals($receiptBefore, $this->receipt->fresh()->getAttributes());
        $this->assertEquals($detailBefore, $this->detail->fresh()->getAttributes());
        $this->assertDatabaseCount('kartu_stok', 1);
        $this->assertEquals(100, KartuStokModel::sum('qty_masuk'));
        $this->assertDatabaseHas('stock_discount_adjustments', ['stok_batch_id' => $this->batch->id, 'changed_by' => $this->user->id, 'reason' => 'Koreksi penerima diskon']);
        $this->getJson(route('stok.batchTable', ['obat_id' => $this->medicine->id]))->assertOk()
            ->assertJsonPath('data.0.diskon_untuk', 'apotek')
            ->assertJsonPath('data.0.harga_jual_sebelum_diskon', 124.8);

        $patientScope = $this->scope(['diskon_untuk' => 'pasien']);
        $back = $this->postJson(route('stok.discount.preview'), $patientScope)->assertOk();
        $this->putJson(route('stok.discount.apply'), $patientScope + ['preview_token' => $back->json('preview_token')])->assertOk();
        $this->assertEquals(90, $this->batch->fresh()->harga_beli);
        $this->assertEquals(112.8, $this->batch->fresh()->harga_jual);
    }

    public function test_manual_retail_and_fixed_package_prices_are_preserved(): void
    {
        $this->batch->update(['harga_jual' => 500, 'harga_jual_satuan' => [$this->box->id => 9660]]);
        $preview = $this->postJson(route('stok.discount.preview'), $this->scope())->assertOk()
            ->assertJsonPath('rows.0.manual_price', true)->assertJsonPath('rows.0.after.harga_jual', 500);
        $units = collect($preview->json('rows.0.units_after'));
        $this->assertEquals(9660, $units->firstWhere('satuan_id', $this->box->id)['harga_jual']);
        $this->applyPreview($preview->json('preview_token'))->assertOk();
        $this->assertEquals(100, $this->batch->fresh()->harga_beli);
        $this->assertEquals(500, $this->batch->fresh()->harga_jual);
        $this->assertEquals(9660, $this->batch->fresh()->harga_jual_satuan[$this->box->id]);
    }

    public function test_partially_used_stock_keeps_quantity_and_historical_movements_unchanged(): void
    {
        app(StockService::class)->recordManualMutation([
            'obat_id' => $this->medicine->id, 'stok_batch_id' => $this->batch->id,
            'qty' => 20, 'jenis_mutasi' => 'penyesuaian_keluar',
        ]);
        $movements = KartuStokModel::orderBy('id')->get()->map(fn ($movement) => $movement->getAttributes())->all();
        $preview = $this->postJson(route('stok.discount.preview'), $this->scope())->assertOk()
            ->assertJsonPath('rows.0.before.qty', 80)->assertJsonPath('rows.0.after.harga_beli', 100);
        $this->applyPreview($preview->json('preview_token'))->assertOk();
        $this->assertEquals(80, $this->batch->fresh()->qty);
        $this->assertEquals(100, $this->batch->fresh()->harga_beli);
        $this->assertEquals($movements, KartuStokModel::orderBy('id')->get()->map(fn ($movement) => $movement->getAttributes())->all());
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('levels')]
    public function test_all_four_target_levels_can_select_posted_items(string $level): void
    {
        $id = match ($level) {
            'golongan' => $this->group->id, 'main_golongan' => $this->main->id,
            'sub_golongan' => $this->sub->id, default => $this->medicine->id,
        };
        $scope = $this->scope(['tingkat' => $level, 'reference_ids' => [$id]]);
        $preview = $this->postJson(route('stok.discount.preview'), $scope)->assertOk()->assertJsonPath('summary.batch_count', 1);
        $this->putJson(route('stok.discount.apply'), $scope + ['preview_token' => $preview->json('preview_token')])
            ->assertOk()->assertJsonPath('changed_count', 1);
    }

    public static function levels(): array
    {
        return [['golongan'], ['main_golongan'], ['sub_golongan'], ['obat']];
    }

    public function test_stale_preview_cannot_overwrite_a_changed_price_or_quantity(): void
    {
        $preview = $this->postJson(route('stok.discount.preview'), $this->scope())->assertOk();
        $this->batch->update(['harga_jual' => 600]);
        $this->applyPreview($preview->json('preview_token'))->assertUnprocessable()->assertJsonValidationErrors('preview_token');
        $this->assertEquals(600, $this->batch->fresh()->harga_jual);
        $this->assertEquals('pasien', $this->batch->fresh()->diskon_untuk);
        $this->assertDatabaseCount('stock_discount_adjustments', 0);
    }

    public function test_unauthorized_branch_invalid_scope_and_missing_reason_are_rejected(): void
    {
        $foreign = BranchModel::create(['code' => 'DISC-FOREIGN', 'name' => 'Cabang Asing']);
        $this->postJson(route('stok.discount.preview'), $this->scope(['branch_id' => $foreign->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('branch_id');
        $this->postJson(route('stok.discount.preview'), $this->scope(['tingkat' => 'invalid']))
            ->assertUnprocessable()->assertJsonValidationErrors('tingkat');
        $this->postJson(route('stok.discount.preview'), $this->scope(['reference_ids' => [999999]]))
            ->assertUnprocessable()->assertJsonValidationErrors('reference_ids.0');
        $preview = $this->postJson(route('stok.discount.preview'), $this->scope())->assertOk();
        $this->putJson(route('stok.discount.apply'), $this->scope(['alasan' => '']) + ['preview_token' => $preview->json('preview_token')])
            ->assertUnprocessable()->assertJsonValidationErrors('alasan');
        $this->assertDatabaseCount('stock_discount_adjustments', 0);
    }

    public function test_audit_failure_rolls_back_every_batch_and_its_price_history(): void
    {
        $preview = $this->postJson(route('stok.discount.preview'), $this->scope())->assertOk();
        DB::statement('DROP TABLE stock_discount_adjustments');
        $historyCount = RiwayatHargaModel::count();
        $this->applyPreview($preview->json('preview_token'))->assertServerError();
        $this->assertEquals(90, $this->batch->fresh()->harga_beli);
        $this->assertEquals(112.8, $this->batch->fresh()->harga_jual);
        $this->assertEquals($historyCount, RiwayatHargaModel::count());
    }

    public function test_empty_draft_and_unreceived_batches_cannot_be_changed(): void
    {
        $this->batch->update(['qty' => 0]);
        $this->postJson(route('stok.discount.preview'), $this->scope())->assertOk()->assertJsonPath('summary.batch_count', 0);
        $this->batch->update(['qty' => 100]);
        $this->receipt->update(['status' => 'draft']);
        $preview = $this->postJson(route('stok.discount.preview'), $this->scope())->assertOk()->assertJsonPath('summary.batch_count', 0);
        $this->applyPreview($preview->json('preview_token'))->assertUnprocessable()->assertJsonValidationErrors('reference_ids');
        $this->assertEquals(90, $this->batch->fresh()->harga_beli);
    }

    public function test_already_correct_recipient_does_not_rewrite_costs_or_add_history(): void
    {
        $scope = $this->scope(['diskon_untuk' => 'pasien']);
        $preview = $this->postJson(route('stok.discount.preview'), $scope)->assertOk()->assertJsonPath('summary.changed_count', 0);
        $count = RiwayatHargaModel::count();
        $this->putJson(route('stok.discount.apply'), $scope + ['preview_token' => $preview->json('preview_token')])
            ->assertOk()->assertJsonPath('changed_count', 0);
        $this->assertDatabaseCount('stock_discount_adjustments', 0);
        $this->assertEquals($count, RiwayatHargaModel::count());
    }

    public function test_full_discount_can_be_reassigned_when_the_original_hpp_is_zero(): void
    {
        $this->detail->update(['harga_beli_stok' => 0, 'diskon_1' => 100, 'diskon' => 100, 'nilai_diskon' => 10000]);
        $this->batch->update(['harga_beli' => 0, 'harga_jual' => 4.8]);
        $preview = $this->postJson(route('stok.discount.preview'), $this->scope())->assertOk()
            ->assertJsonPath('rows.0.after.harga_beli', 100)->assertJsonPath('rows.0.after.harga_jual', 124.8);
        $this->applyPreview($preview->json('preview_token'))->assertOk();
        $this->assertEquals(124.8, $this->batch->fresh()->harga_jual);
    }

    public function test_future_receipt_keeps_its_own_discount_recipient_even_when_costs_match(): void
    {
        $this->detail->update(['harga_beli_stok' => 100, 'diskon_1' => 0, 'diskon' => 0, 'nilai_diskon' => 0]);
        $this->batch->update(['harga_beli' => 100, 'harga_jual' => 124.8]);
        $preview = $this->postJson(route('stok.discount.preview'), $this->scope())->assertOk();
        $this->applyPreview($preview->json('preview_token'))->assertOk();

        $nextReceipt = $this->receipt->replicate();
        $nextReceipt->fill(['nomor_penerimaan' => 'PB-DISC-NEXT'])->save();
        $nextDetail = $this->detail->fresh()->replicate();
        $nextDetail->fill(['penerimaan_barang_id' => $nextReceipt->id, 'stok_batch_id' => $this->batch->id])->save();
        app(StockService::class)->recordReceipt($nextReceipt, $nextDetail, 124.8);

        $nextBatch = $nextDetail->fresh()->stokBatch;
        $this->assertNotEquals($this->batch->id, $nextBatch->id);
        $this->assertEquals('pasien', $nextBatch->diskon_untuk);
        $this->assertEquals('apotek', $this->batch->fresh()->diskon_untuk);
        $this->assertEquals(100, $nextBatch->qty);
        $this->assertEquals(100, $this->batch->fresh()->qty);
    }

    private function scope(array $changes = []): array
    {
        return array_replace([
            'branch_id' => $this->branch->id, 'tingkat' => 'obat', 'reference_ids' => [$this->medicine->id],
            'diskon_untuk' => 'apotek', 'alasan' => 'Koreksi penerima diskon',
        ], $changes);
    }

    private function applyPreview(string $token)
    {
        return $this->putJson(route('stok.discount.apply'), $this->scope() + ['preview_token' => $token]);
    }
}
