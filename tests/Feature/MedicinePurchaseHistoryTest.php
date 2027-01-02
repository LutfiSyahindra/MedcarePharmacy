<?php

namespace Tests\Feature;

use App\Models\BranchModel;
use App\Models\DistributorModel;
use App\Models\KonversiSatuanModel;
use App\Models\MasterObatModel;
use App\Models\Menu\PembelianPenerimaan\PembelianDetailModel;
use App\Models\Menu\PembelianPenerimaan\PembelianModel;
use App\Models\Menu\PembelianPenerimaan\PenerimaanBarangDetailModel;
use App\Models\Menu\PembelianPenerimaan\PenerimaanBarangModel;
use App\Models\SatuansModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class MedicinePurchaseHistoryTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private BranchModel $branch;

    private DistributorModel $supplier;

    private MasterObatModel $medicine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->branch = BranchModel::create(['code' => 'HISTORY', 'name' => 'Cabang Riwayat', 'is_active' => true]);
        $this->user->branches()->attach($this->branch->id);
        $this->supplier = DistributorModel::create(['kode' => 'HISTORY', 'nama' => 'Distributor Riwayat', 'is_active' => true]);
        $unit = SatuansModel::create(['kode' => 'TAB-HISTORY', 'nama' => 'Tablet', 'is_active' => true]);
        $this->medicine = MasterObatModel::create([
            'kode_obat' => 'MED-HISTORY', 'nama_obat' => 'Obat Riwayat', 'satuan_id' => $unit->id, 'is_active' => true,
        ]);
        $this->actingAs($this->user);
    }

    public function test_actual_receipts_return_supplier_price_sequential_discounts_and_snapshot_units(): void
    {
        $detail = $this->receipt();
        $this->medicine->update(['harga_beli' => 999, 'is_active' => false]);
        $this->supplier->update(['is_active' => false]);

        $this->history()->assertOk()
            ->assertJsonPath('medicine.id', $this->medicine->id)
            ->assertJsonPath('data.0.id', $detail->id)
            ->assertJsonPath('data.0.supplier', 'Distributor Riwayat')
            ->assertJsonPath('data.0.supplier_id', $this->supplier->id)
            ->assertJsonPath('data.0.can_create_po', true)
            ->assertJsonPath('data.0.conversion', 100)
            ->assertJsonPath('data.0.branch', 'Cabang Riwayat')
            ->assertJsonPath('data.0.purchase_unit', 'Box')
            ->assertJsonPath('data.0.stock_unit', 'Tablet')
            ->assertJsonPath('data.0.quantity', 2)
            ->assertJsonPath('data.0.price', 100000)
            ->assertJsonPath('data.0.discounts', [10, 5, 2])
            ->assertJsonPath('data.0.effective_discount', 16.21)
            ->assertJsonPath('data.0.discount_per_unit', 16210)
            ->assertJsonPath('data.0.discount_total', 32420)
            ->assertJsonPath('data.0.net_price', 83790)
            ->assertJsonPath('data.0.net_stock_price', 837.9)
            ->assertJsonPath('data.0.tax_percent', 11)
            ->assertJsonPath('data.0.invoice_number', 'INV-HISTORY-1')
            ->assertJsonPath('data.0.po_number', 'PO-HISTORY-1')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_history_only_offers_po_selection_for_distributors_with_valid_conversion(): void
    {
        $this->receipt();
        $pharmacy = DistributorModel::create(['kode' => 'HISTORY-PHARMACY', 'nama' => 'Apotek Sumber', 'jenis_mitra' => 'apotek', 'is_active' => true]);
        $this->receipt(supplier: $pharmacy);
        $this->receipt()->update(['konversi_satuan' => 0]);

        $this->history()->assertOk()->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.can_create_po', false)
            ->assertJsonPath('data.1.supplier_id', $pharmacy->id)
            ->assertJsonPath('data.1.can_create_po', false)
            ->assertJsonPath('data.2.can_create_po', true);
    }

    public function test_selected_history_can_be_saved_as_a_new_po_with_editable_quantity_and_snapshot_prices(): void
    {
        Notification::fake();
        $receiptDetail = $this->receipt();
        $this->medicine->update(['harga_beli' => 999]);
        $box = SatuansModel::create(['kode' => 'HISTORY-BOX', 'nama' => 'Box', 'is_active' => true]);
        $conversion = KonversiSatuanModel::create([
            'obat_id' => $this->medicine->id, 'satuan_id' => $box->id, 'konversi' => 100, 'is_default' => true,
        ]);
        $history = $this->history()->assertOk()->json('data.0');

        $saved = $this->postJson(route('pembelian.store'), [
            'jenis_pembelian' => 'purchase_order', 'save_as_draft' => true,
            'distributor_id' => $history['supplier_id'], 'tanggal' => '02-01-2027',
            'obat_id' => [$history['medicine_id']], 'qty' => [3],
            'harga_estimasi' => [$history['price']], 'satuan_id' => [$conversion->id],
            'total_estimasi' => 1, 'subtotal' => [1],
            'diskon_1' => [$history['discounts'][0]], 'diskon_2' => [$history['discounts'][1]],
            'diskon_3' => [$history['discounts'][2]], 'ppn' => [$history['tax_percent']],
        ])->assertOk();
        $po = PembelianModel::findOrFail($saved->json('data.id'));
        $detail = PembelianDetailModel::where('purchase_order_id', $po->id)->firstOrFail();

        $this->assertSame('draft', $po->status);
        $this->assertSame($this->supplier->id, $po->distributor_id);
        $this->assertNotSame($history['po_number'], $po->no_po);
        $this->assertEquals(3, $detail->qty);
        $this->assertEquals(100000, $detail->harga_estimasi);
        $this->assertEquals($conversion->id, $detail->satuan_konversi);
        $this->assertSame('10.00', $detail->diskon_1);
        $this->assertSame('5.00', $detail->diskon_2);
        $this->assertSame('2.00', $detail->diskon_3);
        $this->assertSame('11.00', $detail->ppn);
        $this->assertEquals(279020.70, $po->total_estimasi);
        $this->assertEquals(2, $receiptDetail->fresh()->qty_diterima);
        $this->assertDatabaseCount('purchase_orders', 2);
        $this->assertDatabaseCount('penerimaan_barang', 1);
    }

    public function test_default_history_lists_all_previously_purchased_medicines_without_requiring_a_selection(): void
    {
        $first = $this->receipt();
        $secondMedicine = $this->medicine->replicate();
        $secondMedicine->kode_obat = 'SECOND-HISTORY';
        $secondMedicine->nama_obat = 'Obat Kedua';
        $secondMedicine->is_active = false;
        $secondMedicine->save();
        $secondSupplier = DistributorModel::create(['kode' => 'SECOND-HISTORY', 'nama' => 'Distributor Kedua', 'is_active' => true]);
        $second = $this->receipt(supplier: $secondSupplier);
        $second->update(['obat_id' => $secondMedicine->id, 'harga_beli' => 25000, 'nilai_diskon' => 8105]);
        $unpurchased = $secondMedicine->replicate();
        $unpurchased->kode_obat = 'NEVER-BOUGHT';
        $unpurchased->save();
        $this->receipt(status: 'draft');
        $this->receipt(status: 'cancelled');
        $otherBranch = BranchModel::create(['code' => 'HIDDEN-ALL', 'name' => 'Cabang Tersembunyi', 'is_active' => true]);
        $this->receipt(branch: $otherBranch);

        $this->getJson(route('pembelian.medicinePurchaseHistory'))->assertOk()
            ->assertJsonPath('medicine', null)->assertJsonPath('pagination.total', 2)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $second->id)
            ->assertJsonPath('data.0.medicine_id', $secondMedicine->id)
            ->assertJsonPath('data.0.medicine_name', 'Obat Kedua')
            ->assertJsonPath('data.0.medicine_code', 'SECOND-HISTORY')
            ->assertJsonPath('data.0.supplier', 'Distributor Kedua')
            ->assertJsonPath('data.0.price', 25000)
            ->assertJsonPath('data.0.discount_per_unit', 4052.5)
            ->assertJsonPath('data.1.id', $first->id)
            ->assertJsonPath('data.1.medicine_name', 'Obat Riwayat');

        $this->actingAs(User::factory()->create());
        $this->getJson(route('pembelian.medicinePurchaseHistory'))->assertOk()
            ->assertJsonCount(0, 'data')->assertJsonPath('pagination.total', 0);
    }

    public function test_search_finds_names_codes_and_suppliers_across_all_history_pages(): void
    {
        for ($index = 0; $index < 11; $index++) {
            $this->receipt();
        }
        $targetMedicine = $this->medicine->replicate();
        $targetMedicine->kode_obat = 'TARGET-250';
        $targetMedicine->nama_obat = 'Obat Target 250 mg';
        $targetMedicine->save();
        $supplier = DistributorModel::create(['kode' => 'TARGET', 'nama' => 'Distributor Pilihan', 'is_active' => true]);
        $target = $this->receipt(date: '2020-01-01', supplier: $supplier);
        $target->update(['obat_id' => $targetMedicine->id]);

        foreach (['  oBaT tArGeT  ', 'target-250', 'DISTRIBUTOR PILIHAN'] as $search) {
            $this->getJson(route('pembelian.medicinePurchaseHistory', ['search' => $search]))
                ->assertOk()->assertJsonPath('pagination.total', 1)
                ->assertJsonPath('data.0.id', $target->id)
                ->assertJsonPath('data.0.medicine_name', 'Obat Target 250 mg')
                ->assertJsonPath('data.0.supplier', 'Distributor Pilihan');
        }
        $this->history(['search' => 'Distributor Pilihan'])->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(route('pembelian.medicinePurchaseHistory', ['search' => 'tidak ada']))
            ->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(route('pembelian.medicinePurchaseHistory', ['search' => '   ']))
            ->assertOk()->assertJsonPath('pagination.total', 12)->assertJsonCount(10, 'data');
        $this->getJson(route('pembelian.medicinePurchaseHistory', ['search' => 'obat', 'page' => 2]))
            ->assertOk()->assertJsonPath('pagination.total', 12)->assertJsonCount(2, 'data');
    }

    public function test_search_preserves_branch_and_status_scope_and_treats_wildcards_as_literal_text(): void
    {
        $this->medicine->update(['nama_obat' => 'Vitamin_C 10% !']);
        $visible = $this->receipt();
        $this->receipt(status: 'draft');
        $this->receipt(status: 'cancelled');
        $otherBranch = BranchModel::create(['code' => 'HIDDEN-SEARCH', 'name' => 'Cabang Lain', 'is_active' => true]);
        $this->receipt(branch: $otherBranch);
        $otherMedicine = $this->medicine->replicate();
        $otherMedicine->kode_obat = 'WILDCARD-OTHER';
        $otherMedicine->nama_obat = 'VitaminXC 10X';
        $otherMedicine->save();
        $this->receipt()->update(['obat_id' => $otherMedicine->id]);

        foreach (['Vitamin_C', '10%', '!'] as $search) {
            $this->getJson(route('pembelian.medicinePurchaseHistory', ['search' => $search]))
                ->assertOk()->assertJsonPath('pagination.total', 1)->assertJsonPath('data.0.id', $visible->id);
        }
        $this->getJson(route('pembelian.medicinePurchaseHistory', ['search' => 'Distributor Riwayat']))
            ->assertOk()->assertJsonPath('pagination.total', 2);
        $this->getJson(route('pembelian.medicinePurchaseHistory', ['search' => "' OR 1=1 --"]))
            ->assertOk()->assertJsonPath('pagination.total', 0);
    }

    public function test_only_the_exact_medicine_in_posted_receipts_from_accessible_branches_is_returned(): void
    {
        $visible = $this->receipt();
        $this->receipt(status: 'draft');
        $this->receipt(status: 'cancelled');
        $this->receipt()->update(['qty_diterima' => 0]);
        $otherMedicine = $this->medicine->replicate();
        $otherMedicine->kode_obat = 'MED-HISTORY-OTHER';
        $otherMedicine->save();
        $this->receipt()->update(['obat_id' => $otherMedicine->id]);
        $otherBranch = BranchModel::create(['code' => 'HIDDEN-HISTORY', 'name' => 'Cabang Lain', 'is_active' => true]);
        $this->receipt(branch: $otherBranch);

        $this->history()->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $visible->id)->assertJsonPath('pagination.total', 1);

        $this->actingAs(User::factory()->create());
        $this->history()->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('pagination.total', 0);
    }

    public function test_distributor_filter_matches_exact_ids_and_combines_with_medicine_and_pagination(): void
    {
        $otherSupplier = DistributorModel::create(['kode' => 'SAME-NAME', 'nama' => $this->supplier->nama, 'is_active' => true]);
        $this->receipt(supplier: $otherSupplier);
        $otherMedicine = $this->medicine->replicate();
        $otherMedicine->kode_obat = 'FILTER-OTHER';
        $otherMedicine->save();
        $this->receipt()->update(['obat_id' => $otherMedicine->id]);
        $old = $this->receipt(date: '2020-01-01');
        for ($index = 0; $index < 10; $index++) {
            $this->receipt();
        }
        $this->receipt(status: 'draft');
        $hiddenBranch = BranchModel::create(['code' => 'FILTER-HIDDEN', 'name' => 'Hidden', 'is_active' => true]);
        $this->receipt(branch: $hiddenBranch);

        $filter = ['distributor_id' => $this->supplier->id];
        $this->getJson(route('pembelian.medicinePurchaseHistory', $filter))->assertOk()
            ->assertJsonPath('pagination.total', 12);
        $this->history($filter)->assertOk()->assertJsonPath('pagination.total', 11)->assertJsonCount(10, 'data');
        $this->history([...$filter, 'page' => 2])->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $old->id);
        $this->history(['distributor_id' => $otherSupplier->id])->assertOk()->assertJsonPath('pagination.total', 1);
        $this->history(['medicine_id' => $otherMedicine->id, 'distributor_id' => $otherSupplier->id])->assertOk()
            ->assertJsonPath('pagination.total', 0);
    }

    public function test_dropdown_options_include_unique_purchased_items_and_exclude_inaccessible_or_unposted_items(): void
    {
        $this->receipt();
        $this->receipt();
        $this->medicine->update(['is_active' => false]);
        $this->supplier->update(['is_active' => false]);
        $hiddenMedicine = $this->medicine->replicate();
        $hiddenMedicine->kode_obat = 'HIDDEN-OPTION';
        $hiddenMedicine->save();
        $hiddenSupplier = DistributorModel::create(['kode' => 'HIDDEN-OPTION', 'nama' => 'Hidden', 'is_active' => true]);
        $hiddenBranch = BranchModel::create(['code' => 'OPTION-HIDDEN', 'name' => 'Hidden', 'is_active' => true]);
        foreach (['draft', 'cancelled'] as $status) {
            $this->receipt(status: $status, supplier: $hiddenSupplier)->update(['obat_id' => $hiddenMedicine->id]);
        }
        $this->receipt(supplier: $hiddenSupplier)->update(['obat_id' => $hiddenMedicine->id, 'qty_diterima' => 0]);
        $this->receipt(branch: $hiddenBranch, supplier: $hiddenSupplier)->update(['obat_id' => $hiddenMedicine->id]);

        foreach (['medicine' => $this->medicine->id, 'distributor' => $this->supplier->id] as $type => $id) {
            $this->getJson(route('pembelian.medicinePurchaseHistoryOptions', ['type' => $type]))->assertOk()
                ->assertJsonCount(1, 'results')->assertJsonPath('results.0.id', $id)
                ->assertJsonPath('pagination.more', false)->assertHeader('Cache-Control', 'no-store, private');
        }
        $this->actingAs(User::factory()->create());
        foreach (['medicine', 'distributor'] as $type) {
            $this->getJson(route('pembelian.medicinePurchaseHistoryOptions', ['type' => $type]))->assertOk()
                ->assertJsonCount(0, 'results');
        }
    }

    public function test_dropdown_search_matches_names_codes_and_literal_characters_with_paginated_results(): void
    {
        for ($index = 0; $index < 21; $index++) {
            $medicine = $this->medicine->replicate();
            $medicine->kode_obat = sprintf('OPTION-%02d', $index);
            $medicine->nama_obat = sprintf('Vitamin_C 10%% ! %02d', $index);
            $medicine->save();
            $this->receipt()->update(['obat_id' => $medicine->id]);
        }
        foreach (['  vItAmIn_C  ', '10%', '!'] as $search) {
            $query = ['type' => 'medicine', 'search' => $search];
            $this->getJson(route('pembelian.medicinePurchaseHistoryOptions', $query))->assertOk()
                ->assertJsonCount(20, 'results')->assertJsonPath('pagination.more', true);
            $this->getJson(route('pembelian.medicinePurchaseHistoryOptions', [...$query, 'page' => 2]))->assertOk()
                ->assertJsonCount(1, 'results')->assertJsonPath('pagination.more', false)
                ->assertJsonPath('results.0.text', 'OPTION-20 - Vitamin_C 10% ! 20');
        }
        $this->getJson(route('pembelian.medicinePurchaseHistoryOptions', ['type' => 'medicine', 'search' => 'option-20']))->assertOk()
            ->assertJsonCount(1, 'results')->assertJsonPath('results.0.id', $medicine->id);
        foreach (['distributor riwayat', 'HISTORY'] as $search) {
            $this->getJson(route('pembelian.medicinePurchaseHistoryOptions', ['type' => 'distributor', 'search' => $search]))->assertOk()
                ->assertJsonCount(1, 'results')->assertJsonPath('results.0.id', $this->supplier->id);
        }
        $this->getJson(route('pembelian.medicinePurchaseHistoryOptions', ['type' => 'medicine', 'search' => "' OR 1=1 --"]))->assertOk()
            ->assertJsonCount(0, 'results');
    }

    public function test_dropdown_requests_validate_inputs_and_require_authentication(): void
    {
        foreach (['bad', [$this->supplier->id], 999999] as $id) {
            $this->history(['distributor_id' => $id])->assertUnprocessable()->assertJsonValidationErrors('distributor_id');
        }
        foreach ([['type' => 'invalid'], ['type' => ['medicine']], ['search' => ['name']], ['search' => str_repeat('a', 151)], ['page' => 0]] as $invalid) {
            $field = array_key_first($invalid);
            $this->getJson(route('pembelian.medicinePurchaseHistoryOptions', ['type' => 'medicine', ...$invalid]))
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        auth()->logout();
        $this->getJson(route('pembelian.medicinePurchaseHistoryOptions', ['type' => 'medicine']))->assertUnauthorized();
    }

    public function test_all_suppliers_and_accessible_branches_are_included_across_all_dates_with_stable_pagination(): void
    {
        $secondBranch = BranchModel::create(['code' => 'HISTORY-2', 'name' => 'Cabang Kedua', 'is_active' => true]);
        $this->user->branches()->attach($secondBranch->id);
        $secondSupplier = DistributorModel::create(['kode' => 'HISTORY-2', 'nama' => 'Apotek Sumber', 'is_active' => true]);
        $old = $this->receipt(date: '2020-01-01');
        for ($index = 0; $index < 10; $index++) {
            $latest = $this->receipt(branch: $secondBranch, date: '2026-10-01', supplier: $secondSupplier);
        }
        $firstPage = $this->history()->assertOk()->assertJsonCount(10, 'data')
            ->assertJsonPath('data.0.id', $latest->id)
            ->assertJsonPath('data.0.supplier', 'Apotek Sumber')
            ->assertJsonPath('data.0.branch', 'Cabang Kedua')
            ->assertJsonPath('pagination.total', 11)->assertJsonPath('pagination.last_page', 2);
        $this->assertNotContains($old->id, array_column($firstPage->json('data'), 'id'));
        $this->history(['page' => 2])->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $old->id)->assertJsonPath('pagination.current_page', 2);
    }

    public function test_legacy_single_discounts_and_missing_unit_snapshots_are_supported(): void
    {
        $this->receipt()->update([
            'diskon_1' => 0, 'diskon_2' => 0, 'diskon_3' => 0,
            'diskon' => 12.5, 'nilai_diskon' => 25000,
            'satuan_beli' => null, 'satuan_stok' => null,
            'konversi_satuan' => 1, 'qty_diterima_stok' => 0,
        ]);
        $this->history()->assertOk()->assertJsonPath('data.0.discounts', [12.5, 0, 0])
            ->assertJsonPath('data.0.effective_discount', 12.5)
            ->assertJsonPath('data.0.discount_per_unit', 12500)
            ->assertJsonPath('data.0.net_price', 87500)
            ->assertJsonPath('data.0.net_stock_price', 87500)
            ->assertJsonPath('data.0.purchase_unit', 'Tablet');
    }

    public function test_zero_price_full_discount_and_fractional_prices_are_preserved(): void
    {
        $this->receipt()->update([
            'qty_diterima' => 2.5, 'harga_beli' => 1500.5,
            'diskon_1' => 10, 'diskon_2' => 0, 'diskon_3' => 0,
            'nilai_diskon' => 375.13,
        ]);
        $this->history()->assertOk()->assertJsonPath('data.0.discount_per_unit', 150.05)
            ->assertJsonPath('data.0.net_price', 1350.45);
        $fullDiscount = $this->receipt();
        $fullDiscount->update(['diskon_1' => 100, 'nilai_diskon' => 200000]);
        $this->history()->assertOk()->assertJsonPath('data.0.net_price', 0)
            ->assertJsonPath('data.0.effective_discount', 100);
        $this->receipt()->update(['harga_beli' => 0, 'nilai_diskon' => 0]);
        $this->history()->assertOk()->assertJsonPath('data.0.price', 0)
            ->assertJsonPath('data.0.net_price', 0);
    }

    public function test_empty_history_and_invalid_requests_are_handled(): void
    {
        $this->history()->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('pagination.total', 0);
        foreach ([['medicine_id' => 'bad'], ['medicine_id' => [$this->medicine->id]], ['medicine_id' => 999999]] as $query) {
            $this->getJson(route('pembelian.medicinePurchaseHistory', $query))
                ->assertUnprocessable()->assertJsonValidationErrors('medicine_id');
        }
        foreach ([0, -1, 'invalid', [1], 1000001] as $page) {
            $this->history(['page' => $page])->assertUnprocessable()->assertJsonValidationErrors('page');
        }
        foreach ([['obat'], str_repeat('a', 151)] as $search) {
            $this->getJson(route('pembelian.medicinePurchaseHistory', ['search' => $search]))
                ->assertUnprocessable()->assertJsonValidationErrors('search');
        }
    }

    public function test_history_requires_authentication_and_purchase_page_renders_the_dialog(): void
    {
        $this->get(route('pembelian.pembelian'))->assertOk()
            ->assertSee('id="medicinePurchaseHistory"', false)
            ->assertSee('id="openMedicinePurchaseHistory"', false)
            ->assertSee('<select id="medicineHistorySearch"', false)
            ->assertSee('<select id="medicineHistoryDistributor"', false)
            ->assertSee('id="createPurchaseOrderFromHistory"', false)
            ->assertSee('id="clearMedicineHistorySelection"', false);
        auth()->logout();
        $this->history()->assertUnauthorized();
    }

    private function history(array $query = [])
    {
        return $this->getJson(route('pembelian.medicinePurchaseHistory', ['medicine_id' => $this->medicine->id, ...$query]));
    }

    private function receipt(?BranchModel $branch = null, string $status = 'posted', string $date = '2026-09-01', ?DistributorModel $supplier = null): PenerimaanBarangDetailModel
    {
        $number = PembelianModel::count() + 1;
        $order = PembelianModel::create([
            'no_po' => 'PO-HISTORY-'.$number, 'distributor_id' => ($supplier ?? $this->supplier)->id,
            'branch_id' => ($branch ?? $this->branch)->id, 'tanggal_po' => $date,
            'status' => 'approved', 'created_by' => $this->user->id,
        ]);
        $receipt = PenerimaanBarangModel::create([
            'nomor_penerimaan' => 'PB-HISTORY-'.$number, 'purchase_order_id' => $order->id,
            'distributor_id' => $order->distributor_id, 'nomor_faktur' => 'INV-HISTORY-'.$number,
            'tanggal_penerimaan' => $date, 'status' => $status, 'created_by' => $this->user->id,
        ]);

        return PenerimaanBarangDetailModel::create([
            'penerimaan_barang_id' => $receipt->id, 'obat_id' => $this->medicine->id,
            'qty_diterima' => 2, 'qty_diterima_stok' => 200, 'konversi_satuan' => 100,
            'satuan_beli' => 'Box', 'satuan_stok' => 'Tablet', 'harga_beli' => 100000,
            'harga_beli_stok' => 1000, 'diskon_1' => 10, 'diskon_2' => 5, 'diskon_3' => 2,
            'diskon' => 16.21, 'nilai_diskon' => 32420, 'ppn' => 11, 'no_batch' => 'BATCH-HISTORY',
        ]);
    }
}
