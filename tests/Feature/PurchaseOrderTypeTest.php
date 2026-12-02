<?php

namespace Tests\Feature;

use App\Models\BranchModel;
use App\Models\DistributorModel;
use App\Models\KonversiSatuanModel;
use App\Models\MasterObatModel;
use App\Models\Menu\PembelianPenerimaan\PembelianModel;
use App\Models\SatuansModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PurchaseOrderTypeTest extends TestCase
{
    use RefreshDatabase;

    private array $payload;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 10, 29)->setTime(9, 0));
        Notification::fake();
        $user = User::factory()->create();
        $branch = BranchModel::create(['code' => 'TYPE', 'name' => 'Cabang Uji', 'is_active' => true]);
        $user->branches()->attach($branch);
        $this->actingAs($user);
        $unit = SatuansModel::create(['kode' => 'PCS', 'nama' => 'PCS', 'is_active' => true]);
        $medicine = MasterObatModel::create([
            'kode_obat' => 'TYPE-01', 'nama_obat' => 'Obat Uji', 'satuan_id' => $unit->id, 'is_active' => true,
        ]);
        $conversion = KonversiSatuanModel::create([
            'obat_id' => $medicine->id, 'satuan_id' => $unit->id, 'konversi' => 1, 'is_default' => true,
        ]);
        $this->payload = [
            'jenis_pembelian' => 'urgent', 'apotek_nama' => '  Apotek Tetangga  ',
            'tanggal' => '29-10-2026', 'total_estimasi' => 1000, 'save_as_draft' => true,
            'obat_id' => [$medicine->id], 'satuan_id' => [$conversion->id], 'qty' => [1],
            'harga_estimasi' => [1000], 'diskon_1' => [0], 'diskon_2' => [0], 'diskon_3' => [0],
            'ppn' => [0], 'subtotal' => [1000],
        ];
    }

    public function test_urgent_purchase_saves_pharmacy_source_without_a_distributor_and_reopens_for_editing(): void
    {
        $id = $this->postJson(route('pembelian.store'), $this->payload)->assertOk()->json('data.id');
        $order = PembelianModel::findOrFail($id);
        $this->assertSame('urgent', $order->jenis_pembelian);
        $this->assertSame('PEM-2026-10-0001', $order->no_po);
        $this->assertSame('apotek', $order->distributor->jenis_mitra);
        $this->assertSame('Apotek Tetangga', $order->distributor->nama);
        $this->assertSame('1000.00', $order->total_estimasi);
        $this->getJson(route('pembelian.edit', $id))->assertOk()
            ->assertJsonPath('jenis_pembelian', 'urgent')
            ->assertJsonPath('distributor.nama', 'Apotek Tetangga');
        $this->getJson(route('pembelian.table'))->assertOk()
            ->assertJsonPath('data.0.jenis_pembelian', 'urgent')
            ->assertJsonPath('data.0.distributor_id', 'Apotek Tetangga');
        $this->putJson(route('pembelian.update', $id), [...$this->payload, 'qty' => [2], 'no_po' => 'PO-TAMPERED'])
            ->assertOk()->assertJsonPath('data.no_po', 'PEM-2026-10-0001');
        $this->assertSame($order->distributor_id, $order->fresh()->distributor_id);
        $this->assertDatabaseCount('distributors', 1);
    }

    public function test_urgent_purchase_requires_a_valid_pharmacy_name_and_purchase_type(): void
    {
        foreach ([null, '', '   ', str_repeat('a', 151), ['Apotek']] as $name) {
            $this->postJson(route('pembelian.store'), [...$this->payload, 'apotek_nama' => $name])
                ->assertUnprocessable()->assertJsonValidationErrors('apotek_nama');
        }
        $this->postJson(route('pembelian.store'), [...$this->payload, 'jenis_pembelian' => 'invalid'])
            ->assertUnprocessable()->assertJsonValidationErrors('jenis_pembelian');
        $this->assertDatabaseCount('purchase_orders', 0);
        $this->assertDatabaseCount('distributors', 0);
    }

    public function test_pharmacy_is_excluded_from_distributor_choices_and_cannot_be_used_for_regular_po(): void
    {
        $this->postJson(route('pembelian.store'), $this->payload)->assertOk();
        $pharmacy = DistributorModel::sole();
        $this->getJson(route('pembelian.getDistributor'))->assertOk()->assertExactJson([]);
        $this->postJson(route('pembelian.store'), [
            ...$this->payload, 'jenis_pembelian' => 'purchase_order', 'distributor_id' => $pharmacy->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('distributor_id');
    }

    public function test_existing_purchase_order_clients_default_to_regular_po(): void
    {
        $distributor = DistributorModel::create(['kode' => 'DST', 'nama' => 'Distributor Uji', 'is_active' => true]);
        $payload = $this->payload;
        unset($payload['jenis_pembelian'], $payload['apotek_nama']);
        $id = $this->postJson(route('pembelian.store'), [...$payload, 'distributor_id' => $distributor->id])
            ->assertOk()->json('data.id');
        $this->assertDatabaseHas('purchase_orders', [
            'id' => $id, 'jenis_pembelian' => 'purchase_order', 'distributor_id' => $distributor->id,
        ]);
    }

    public function test_approved_urgent_purchase_is_available_to_receiving_with_its_pharmacy_source(): void
    {
        $id = $this->postJson(route('pembelian.store'), $this->payload)->assertOk()->json('data.id');
        PembelianModel::findOrFail($id)->update(['status' => 'approved']);
        $this->getJson(route('penerimaan.approvedPo', ['search' => 'Apotek Tetangga']))->assertOk()
            ->assertJsonFragment(['supplier' => 'Apotek Tetangga']);
        $this->getJson(route('penerimaan.purchaseOrderDetail', $id))->assertOk()
            ->assertJsonFragment(['supplier' => 'Apotek Tetangga']);
    }

    public function test_urgent_preview_and_saves_use_a_separate_pem_sequence_even_with_a_stale_po_number(): void
    {
        foreach (range(1, 2) as $attempt) {
            $this->getJson(route('pembelian.generateNoPO', ['jenis_pembelian' => 'urgent']))
                ->assertOk()->assertContent('"PEM-2026-10-0001"');
        }
        $this->assertDatabaseCount('purchase_receipt_number_sequences', 0);

        foreach (['PEM-2026-10-0001', 'PEM-2026-10-0002'] as $number) {
            $this->postJson(route('pembelian.store'), [...$this->payload, 'no_po' => 'PO-2026-10-9000'])
                ->assertOk()->assertJsonPath('data.no_po', $number);
        }

        $distributor = DistributorModel::create(['kode' => 'REG', 'nama' => 'Distributor Reguler', 'is_active' => true]);
        $this->getJson(route('pembelian.generateNoPO'))->assertOk()->assertContent('"PO-2026-10-0001"');
        $this->postJson(route('pembelian.store'), [
            ...$this->payload, 'jenis_pembelian' => 'purchase_order', 'distributor_id' => $distributor->id,
        ])->assertOk()->assertJsonPath('data.no_po', 'PO-2026-10-0001');
        $this->assertDatabaseHas('purchase_receipt_number_sequences', ['prefix' => 'PEM-2026-10-', 'last_number' => 2]);
        $this->assertDatabaseHas('purchase_receipt_number_sequences', ['prefix' => 'PO-2026-10-', 'last_number' => 1]);
    }

    public function test_editing_a_legacy_urgent_order_replaces_its_po_number_and_then_keeps_the_pem_number(): void
    {
        $id = $this->postJson(route('pembelian.store'), $this->payload)->assertOk()->json('data.id');
        PembelianModel::findOrFail($id)->update(['no_po' => 'PO-2026-10-0015']);
        foreach (range(1, 2) as $attempt) {
            $this->putJson(route('pembelian.update', $id), $this->payload)
                ->assertOk()->assertJsonPath('data.no_po', 'PEM-2026-10-0002');
        }
    }

    public function test_changing_purchase_type_assigns_the_matching_automatic_prefix(): void
    {
        $id = $this->postJson(route('pembelian.store'), $this->payload)->assertOk()->json('data.id');
        $distributor = DistributorModel::create(['kode' => 'SWITCH', 'nama' => 'Distributor Uji', 'is_active' => true]);
        $this->putJson(route('pembelian.update', $id), [
            ...$this->payload, 'jenis_pembelian' => 'purchase_order', 'distributor_id' => $distributor->id,
        ])->assertOk()->assertJsonPath('data.no_po', 'PO-2026-10-0001');
        $this->putJson(route('pembelian.update', $id), $this->payload)
            ->assertOk()->assertJsonPath('data.no_po', 'PEM-2026-10-0002');
    }

    public function test_purchase_type_filter_combines_with_status_dates_medicine_and_branch_scope(): void
    {
        $draftId = $this->postJson(route('pembelian.store'), $this->payload)->assertOk()->json('data.id');
        $this->postJson(route('pembelian.store'), [...$this->payload, 'save_as_draft' => false, 'qty' => [2]])->assertOk();
        $approvedId = $this->postJson(route('pembelian.store'), [...$this->payload, 'qty' => [5]])->assertOk()->json('data.id');
        PembelianModel::findOrFail($approvedId)->update(['status' => 'approved']);
        $distributor = DistributorModel::create(['kode' => 'FILTER', 'nama' => 'Distributor Filter', 'is_active' => true]);
        $this->postJson(route('pembelian.store'), [
            ...$this->payload, 'jenis_pembelian' => 'purchase_order', 'distributor_id' => $distributor->id,
        ])->assertOk();

        $otherBranch = BranchModel::create(['code' => 'TYPE-OTHER', 'name' => 'Cabang Lain', 'is_active' => true]);
        foreach ([['branch_id' => $otherBranch->id], ['tanggal_po' => '2026-09-29']] as $attributes) {
            $outsideScope = PembelianModel::findOrFail($draftId)->replicate();
            $outsideScope->fill([...$attributes, 'no_po' => 'PEM-OUTSIDE-'.PembelianModel::count()])->save();
            $outsideScope->details()->create(PembelianModel::findOrFail($draftId)->details->first()->only([
                'obat_id', 'qty', 'harga_estimasi', 'satuan_konversi',
            ]));
        }
        $filters = [
            'date_start' => '2026-10-01', 'date_end' => '2026-10-31',
            'medicine_id' => $this->payload['obat_id'][0],
        ];
        foreach ([['urgent', 3, 8000], ['purchase_order', 1, 1000], ['', 4, 9000]] as [$type, $count, $estimate]) {
            $this->getJson(route('pembelian.table', [...$filters, 'jenis_pembelian' => $type, 'start' => 0, 'length' => 1]))
                ->assertOk()->assertJsonPath('recordsFiltered', $count)
                ->assertJsonPath('summary.total', $count)->assertJsonPath('summary.total_estimasi', $estimate)
                ->assertJsonCount(1, 'data');
        }
        foreach (['draft' => 1000, 'waiting_approval' => 2000, 'approved' => 5000, 'rejected' => 0] as $status => $estimate) {
            $this->getJson(route('pembelian.table', [...$filters, 'jenis_pembelian' => 'urgent', 'columns' => [
                ['data' => 'status', 'name' => 'status', 'searchable' => 'true', 'search' => ['value' => $status]],
            ]]))->assertOk()->assertJsonPath('summary.total', 3)
                ->assertJsonPath('summary.draft', 1)->assertJsonPath('summary.waiting_approval', 1)
                ->assertJsonPath('summary.approved', 1)->assertJsonPath('summary.total_estimasi', $estimate)
                ->assertJsonPath('recordsFiltered', $estimate === 0 ? 0 : 1)
                ->assertJsonCount($estimate === 0 ? 0 : 1, 'data');
        }
    }

    public function test_unknown_purchase_type_filters_and_previews_are_rejected(): void
    {
        foreach (['pembelian.table', 'pembelian.generateNoPO'] as $route) {
            $this->getJson(route($route, ['jenis_pembelian' => 'invalid']))
                ->assertUnprocessable()->assertJsonValidationErrors('jenis_pembelian');
        }
    }
}
