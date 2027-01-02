<?php

namespace Tests\Feature;

use App\Models\ApotekProfile;
use App\Models\BranchModel;
use App\Models\KonversiSatuanModel;
use App\Models\MasterObatModel;
use App\Models\Menu\Stok\KartuStokModel;
use App\Models\Menu\Stok\StokBatchModel;
use App\Models\SatuansModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BatchUnitSellingPriceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private BranchModel $branch;

    private SatuansModel $pieces;

    private SatuansModel $box;

    private MasterObatModel $medicine;

    private StokBatchModel $batch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = BranchModel::create(['code' => 'UNIT-PRICE', 'name' => 'Cabang Harga Satuan', 'is_active' => true]);
        $this->user = User::factory()->create(['branch_id' => $this->branch->id]);
        $this->user->branches()->attach($this->branch->id);
        $this->actingAs($this->user);
        $this->pieces = SatuansModel::create(['kode' => 'PCS-UP', 'nama' => 'Pieces', 'is_active' => true]);
        $this->box = SatuansModel::create(['kode' => 'BOX-UP', 'nama' => 'Box', 'is_active' => true]);
        $this->medicine = MasterObatModel::create([
            'kode_obat' => 'LANCET-UP', 'nama_obat' => 'ONEMED BLOOD LANCETS BOX @100 PCS',
            'satuan_id' => $this->pieces->id, 'is_active' => true,
        ]);
        KonversiSatuanModel::create([
            'obat_id' => $this->medicine->id, 'satuan_id' => $this->box->id, 'konversi' => 100, 'is_default' => true,
        ]);
        $this->batch = StokBatchModel::create([
            'branch_id' => $this->branch->id, 'obat_id' => $this->medicine->id, 'no_batch' => 'LANCET-BATCH',
            'expired_date' => today()->addYear(), 'qty' => 300, 'harga_beli' => 76.50,
            'biaya_lain' => 4.80, 'harga_jual' => 96.60, 'diskon' => 0, 'ppn' => 0,
        ]);
    }

    public function test_changing_retail_price_preserves_existing_box_price_and_stock_costs(): void
    {
        $this->changePrice($this->pieces, 500)->assertOk()->assertJsonPath('satuan', 'Pieces');

        $this->batch->refresh();
        $this->assertSame(500.0, (float) $this->batch->harga_jual);
        $this->assertSame(9660.0, (float) $this->batch->harga_jual_satuan[$this->box->id]);
        $this->assertSame(300.0, (float) $this->batch->qty);
        $this->assertSame(76.5, (float) $this->batch->harga_beli);
        $this->assertSame(4.8, (float) $this->batch->biaya_lain);
        $this->assertDatabaseCount('kartu_stok', 0);
        $this->assertDatabaseHas('riwayat_harga', [
            'stok_batch_id' => $this->batch->id, 'harga_jual_lama' => 96.6, 'harga_jual_baru' => 500,
            'alasan' => 'Harga jual per Pieces: Penyesuaian harga satuan', 'changed_by' => $this->user->id,
        ]);

        $response = $this->getJson(route('stok.batchTable', ['obat_id' => $this->medicine->id]))->assertOk();
        $units = collect($response->json('data.0.selling_units'));
        $this->assertEquals(500, $units->firstWhere('satuan_id', $this->pieces->id)['harga_jual']);
        $this->assertEquals(9660, $units->firstWhere('satuan_id', $this->box->id)['harga_jual']);

        $this->changePrice($this->pieces, 600)->assertOk();
        $this->assertEquals(9660, $this->batch->fresh()->harga_jual_satuan[$this->box->id]);
    }

    public function test_box_price_can_be_set_independently_after_retail_price_was_already_changed(): void
    {
        $this->batch->update(['harga_jual' => 500]);
        $this->changePrice($this->box, 9660)->assertOk()->assertJsonPath('satuan', 'Box');
        $this->assertEquals(500, $this->batch->fresh()->harga_jual);
        $this->assertEquals(9660, $this->batch->fresh()->harga_jual_satuan[$this->box->id]);
        $this->assertDatabaseHas('riwayat_harga', [
            'stok_batch_id' => $this->batch->id, 'harga_jual_lama' => 50000, 'harga_jual_baru' => 9660,
            'alasan' => 'Harga jual per Box: Penyesuaian harga satuan',
        ]);
        $this->changePrice($this->box, 9660)->assertOk()->assertJsonPath('changed', false);
        $this->assertDatabaseCount('riwayat_harga', 1);
    }

    public function test_stock_rows_and_summaries_show_retail_and_box_values_separately(): void
    {
        $this->changePrice($this->pieces, 500)->assertOk();
        $this->batch->update(['qty' => 100]);

        foreach ([
            ['stok.table', ['stock_search' => $this->medicine->kode_obat]],
            ['stok.batchTable', ['obat_id' => $this->medicine->id]],
        ] as [$route, $parameters]) {
            $response = $this->getJson(route($route, $parameters + ['draw' => 1, 'start' => 0, 'length' => 1]))->assertOk();
            foreach (['data.0.selling_values', 'summary.selling_values'] as $path) {
                $values = collect($response->json($path));
                $this->assertEquals(50000, $values->firstWhere('is_stock', true)['nilai_jual']);
                $this->assertEquals(9660, $values->firstWhere('satuan_id', $this->box->id)['nilai_jual']);
            }
            $boxValue = collect($response->json('data.0.selling_values'))->firstWhere('satuan_id', $this->box->id);
            $this->assertEquals(1, $boxValue['qty_satuan']);
        }

        $this->assertEquals(100, $this->batch->fresh()->qty);
        $this->assertEquals(500, $this->batch->fresh()->harga_jual);
        $this->assertEquals(9660, $this->batch->fresh()->harga_jual_satuan[$this->box->id]);
    }

    public function test_unit_value_summaries_include_all_pages_and_use_each_batch_price(): void
    {
        $this->changePrice($this->pieces, 500)->assertOk();
        $this->batch->update(['qty' => 100]);
        $second = $this->batch->fresh()->replicate();
        $second->fill(['no_batch' => 'SECOND-VALUE', 'qty' => 200, 'harga_jual' => 600,
            'harga_jual_satuan' => [$this->box->id => 11000]])->save();

        $foreign = BranchModel::create(['code' => 'FOREIGN-VALUE', 'name' => 'Cabang Asing']);
        $hidden = $second->replicate();
        $hidden->fill(['branch_id' => $foreign->id, 'qty' => 10000])->save();

        foreach ([
            ['stok.table', ['stock_search' => $this->medicine->kode_obat]],
            ['stok.batchTable', ['obat_id' => $this->medicine->id]],
        ] as [$route, $parameters]) {
            $response = $this->getJson(route($route, $parameters + ['draw' => 1, 'start' => 0, 'length' => 1]))
                ->assertOk()->assertJsonCount(1, 'data');
            $values = collect($response->json('summary.selling_values'));
            $this->assertEquals(170000, $values->firstWhere('is_stock', true)['nilai_jual']);
            $this->assertEquals(31660, $values->firstWhere('satuan_id', $this->box->id)['nilai_jual']);
        }

        $response = $this->getJson(route('stok.batchTable', [
            'obat_id' => $this->medicine->id, 'search' => ['value' => 'SECOND-VALUE'],
        ]))->assertOk()->assertJsonPath('summary.total_batch', 1);
        $values = collect($response->json('summary.selling_values'));
        $this->assertEquals(120000, $values->firstWhere('is_stock', true)['nilai_jual']);
        $this->assertEquals(22000, $values->firstWhere('satuan_id', $this->box->id)['nilai_jual']);
    }

    public function test_partial_box_stock_is_valued_as_an_equivalent_quantity(): void
    {
        $this->changePrice($this->pieces, 500)->assertOk();
        $this->batch->update(['qty' => 150]);
        $response = $this->getJson(route('stok.batchTable', ['obat_id' => $this->medicine->id]))->assertOk();
        $values = collect($response->json('data.0.selling_values'));
        $this->assertEquals(75000, $values->firstWhere('is_stock', true)['nilai_jual']);
        $boxValue = $values->firstWhere('satuan_id', $this->box->id);
        $this->assertEquals(1.5, $boxValue['qty_satuan']);
        $this->assertEquals(14490, $boxValue['nilai_jual']);
    }

    public function test_margin_method_calculates_the_selected_unit_without_repricing_retail(): void
    {
        $this->batch->update(['harga_jual' => 500]);
        $this->putJson(route('stok.batch.updateHargaJual', $this->batch->id), [
            'metode_harga' => 'margin', 'satuan_id' => $this->box->id, 'alasan' => 'Pakai margin untuk box',
        ])->assertOk()->assertJsonPath('harga_jual_baru', 8130);
        $this->assertEquals(500, $this->batch->fresh()->harga_jual);
    }

    public function test_an_unrelated_unit_and_invalid_prices_are_rejected_without_changes(): void
    {
        $other = SatuansModel::create(['kode' => 'OTHER-UP', 'nama' => 'Botol']);
        $this->changePrice($other, 9000)->assertUnprocessable()->assertJsonValidationErrors('satuan_id');
        $this->changePrice($this->box, -1)->assertUnprocessable()->assertJsonValidationErrors('harga_jual_baru');
        $this->changePrice($this->box, 1000000000000)->assertUnprocessable()->assertJsonValidationErrors('harga_jual_baru');
        $this->assertEquals(96.6, $this->batch->fresh()->harga_jual);
        $this->assertNull($this->batch->fresh()->harga_jual_satuan);
        $this->assertDatabaseCount('riwayat_harga', 0);
    }

    public function test_price_updates_are_scoped_to_accessible_branches(): void
    {
        $foreign = BranchModel::create(['code' => 'FOREIGN-UP', 'name' => 'Cabang Lain']);
        $this->batch->update(['branch_id' => $foreign->id]);
        $this->changePrice($this->box, 9660)->assertNotFound();
        $this->assertNull($this->batch->fresh()->harga_jual_satuan);
    }

    public function test_quotes_and_checkout_use_the_selected_unit_price_and_the_same_piece_stock(): void
    {
        $this->changePrice($this->pieces, 500)->assertOk();
        $this->openCashier();
        $this->quote($this->pieces, 1)->assertOk()->assertJsonPath('harga_jual', 500)->assertJsonPath('qty_stok', 1);
        $this->quote($this->box, 1)->assertOk()->assertJsonPath('harga_jual', 9660)->assertJsonPath('qty_stok', 100);
        $this->quote($this->box, 2)->assertOk()->assertJsonPath('subtotal_gross', 19320);

        $payload = [
            'branch_id' => $this->branch->id, 'jenis_transaksi' => 'penjualan_bebas',
            'customer_name' => 'Pembeli Uji', 'customer_phone' => '081234567890',
            'details' => [
                ['obat_id' => $this->medicine->id, 'satuan_id' => $this->box->id, 'qty' => 1, 'harga_jual_pilihan' => 500, 'harga_jual' => 1],
                ['obat_id' => $this->medicine->id, 'satuan_id' => $this->pieces->id, 'qty' => 2, 'harga_jual_pilihan' => 500],
            ],
        ];
        $draft = $this->postJson(route('penjualan.pos.draft'), $payload)->assertOk()
            ->assertJsonPath('transaction.grand_total', 10660)
            ->assertJsonPath('transaction.details.0.harga_jual', 9660)
            ->assertJsonPath('transaction.details.0.harga_jual_pilihan', 500);
        $this->getJson(route('penjualan.pos.show', $draft->json('transaction.id')))->assertOk()
            ->assertJsonPath('details.0.harga_jual_pilihan', 500);

        $sale = $this->postJson(route('penjualan.pos.complete'), $payload + [
            'draft_id' => $draft->json('transaction.id'),
            'payments' => [['metode' => 'tunai', 'amount' => 10660]],
        ])->assertOk()->assertJsonPath('transaction.grand_total', 10660)
            ->assertJsonPath('transaction.details.0.harga_jual', 9660)
            ->assertJsonPath('transaction.details.1.harga_jual', 500);
        $this->assertEquals(198, $this->batch->fresh()->qty);
        $this->assertEquals(102, KartuStokModel::sum('qty_keluar'));
        $this->assertDatabaseHas('penjualan_transaction_batches', [
            'stok_batch_id' => $this->batch->id, 'qty_stok' => 100, 'harga_jual' => 96.6, 'subtotal_gross' => 9660,
        ]);

        $this->changePrice($this->box, 9000)->assertOk();
        $this->getJson(route('penjualan.pos.show', $sale->json('transaction.id')))->assertOk()
            ->assertJsonPath('details.0.harga_jual', 9660);
        $this->putJson(route('penjualan.pos.cancel', $sale->json('transaction.id')), [
            'reason' => 'Pembatalan uji harga satuan',
        ])->assertOk();
        $this->assertEquals(300, $this->batch->fresh()->qty);
        $this->assertEquals(500, $this->batch->fresh()->harga_jual);
        $this->assertEquals(9000, $this->batch->fresh()->harga_jual_satuan[$this->box->id]);
    }

    public function test_explicit_package_price_is_final_and_does_not_reapply_the_supplier_discount(): void
    {
        $this->batch->update(['harga_jual' => 500, 'diskon' => 10]);
        $this->changePrice($this->box, 9660)->assertOk();
        $this->openCashier();
        $this->quote($this->box, 1)->assertOk()->assertJsonPath('subtotal_gross', 9660)
            ->assertJsonPath('allocations.0.diskon_persen', 0)
            ->assertJsonPath('allocations.0.subtotal_sebelum_diskon', 9660);
    }

    public function test_legacy_prices_still_multiply_by_conversion_until_a_unit_price_is_set(): void
    {
        $this->openCashier();
        $this->quote($this->box, 1, 96.6)->assertOk()->assertJsonPath('harga_jual', 9660);
        $this->quote($this->pieces, 2, 96.6)->assertOk()->assertJsonPath('subtotal_gross', 193.2);
    }

    public function test_catalog_unit_prices_and_fefo_allocation_use_each_batchs_package_price(): void
    {
        $this->changePrice($this->pieces, 500)->assertOk();
        $this->batch->update(['qty' => 60]);
        $second = $this->batch->fresh()->replicate();
        $second->fill(['no_batch' => 'LANCET-LATER', 'qty' => 100, 'expired_date' => today()->addYears(2),
            'harga_jual_satuan' => [$this->box->id => 10000]])->save();
        $this->openCashier();

        $catalog = $this->getJson(route('penjualan.pos.products', [
            'branch_id' => $this->branch->id, 'q' => $this->medicine->kode_obat,
        ]))->assertOk();
        $units = collect($catalog->json('0.harga_jual_variants.0.units'));
        $this->assertEquals(500, $units->firstWhere('satuan_id', $this->pieces->id)['harga_jual']);
        $this->assertEquals(9660, $units->firstWhere('satuan_id', $this->box->id)['harga_jual']);

        $this->quote($this->box, 1)->assertOk()->assertJsonPath('subtotal_gross', 9796)
            ->assertJsonPath('allocations.0.qty_stok', 60)->assertJsonPath('allocations.0.subtotal_gross', 5796)
            ->assertJsonPath('allocations.1.qty_stok', 40)->assertJsonPath('allocations.1.subtotal_gross', 4000);
    }

    public function test_package_total_does_not_lose_cents_when_split_over_multiple_batches(): void
    {
        KonversiSatuanModel::where('obat_id', $this->medicine->id)->update(['konversi' => 3]);
        $this->batch->update(['harga_jual' => 500, 'qty' => 1]);
        $this->changePrice($this->box, 250)->assertOk();
        foreach ([2, 3] as $number) {
            $copy = $this->batch->fresh()->replicate();
            $copy->fill(['no_batch' => 'THIRDS-'.$number])->save();
        }
        $this->openCashier();
        $this->quote($this->box, 1)->assertOk()->assertJsonPath('harga_jual', 250)
            ->assertJsonPath('subtotal_gross', 250)->assertJsonCount(3, 'allocations');
    }

    public function test_fixed_box_price_requires_whole_boxes_and_loose_pieces_use_retail_price(): void
    {
        $this->changePrice($this->pieces, 500)->assertOk();
        $this->openCashier();
        $this->quote($this->box, 0.5)->assertUnprocessable()->assertJsonValidationErrors('qty');
        $this->quote($this->pieces, 50)->assertOk()->assertJsonPath('subtotal_gross', 25000);
        $this->assertEquals(300, $this->batch->fresh()->qty);
    }

    private function changePrice(SatuansModel $unit, float $price)
    {
        return $this->putJson(route('stok.batch.updateHargaJual', $this->batch->id), [
            'metode_harga' => 'manual', 'satuan_id' => $unit->id,
            'harga_jual_baru' => $price, 'alasan' => 'Penyesuaian harga satuan',
        ]);
    }

    private function quote(SatuansModel $unit, float $quantity, float $selectedPrice = 500)
    {
        return $this->getJson(route('penjualan.pos.quote', [
            'branch_id' => $this->branch->id, 'obat_id' => $this->medicine->id,
            'satuan_id' => $unit->id, 'qty' => $quantity, 'harga_jual_pilihan' => $selectedPrice,
        ]));
    }

    private function openCashier(): void
    {
        ApotekProfile::create([
            'branch_id' => $this->branch->id, 'name' => 'Apotek Harga Satuan', 'address' => 'Jl. Pengujian',
            'latitude' => -6.2, 'longitude' => 106.8,
            'operational_hours' => collect(['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'])
                ->mapWithKeys(fn ($day) => [$day => ['enabled' => true, 'open' => '00:00', 'close' => '00:00']])->all(),
        ]);
        $this->postJson(route('penjualan.pos.shifts.open'), ['branch_id' => $this->branch->id, 'opening_amount' => 0])->assertOk();
    }
}
