<?php

namespace Tests\Feature;

use App\Models\ApotekProfile;
use App\Models\BranchModel;
use App\Models\MasterObatModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PenjualanPosProductSearchTest extends TestCase
{
    use RefreshDatabase;

    private BranchModel $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = BranchModel::create([
            'code' => 'POS-SEARCH', 'name' => 'Cabang Pencarian POS', 'is_active' => true,
        ]);
        $user = User::factory()->create(['branch_id' => $this->branch->id]);
        $user->branches()->attach($this->branch->id);
        $this->actingAs($user);

        ApotekProfile::create([
            'branch_id' => $this->branch->id,
            'name' => 'Apotek Pencarian POS',
            'address' => 'Jl. Uji Pencarian',
            'latitude' => -6.2,
            'longitude' => 106.8,
            'operational_hours' => collect([
                'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday',
            ])->mapWithKeys(fn (string $day) => [
                $day => ['enabled' => true, 'open' => '00:00', 'close' => '00:00'],
            ])->all(),
        ]);
        $this->postJson(route('penjualan.pos.shifts.open'), [
            'branch_id' => $this->branch->id, 'opening_amount' => 0,
        ])->assertOk();
    }

    public function test_medicine_names_remain_visible_when_composition_matches_exceed_the_result_limit(): void
    {
        for ($index = 0; $index < 35; $index++) {
            $this->medicine('COMBO-'.$index, sprintf('A Kombinasi %02d', $index), [
                'komposisi' => 'Paracetamol 500 mg',
            ]);
        }

        $exact = $this->medicine('PAR', 'PARACETAMOL');
        $prefix = $this->medicine('PAR-500', 'PARACETAMOL 500 MG');
        $contains = $this->medicine('Z-PAR', 'ZETA PARACETAMOL TABLET');
        $inactive = $this->medicine('INACTIVE', 'PARACETAMOL NONAKTIF', ['is_active' => false]);

        $response = $this->getJson(route('penjualan.pos.products', [
            'branch_id' => $this->branch->id, 'q' => '  pArAcEtAmOl  ',
        ]))->assertOk()->assertJsonCount(30)
            ->assertJsonPath('0.id', $exact->id)
            ->assertJsonPath('1.id', $prefix->id)
            ->assertJsonPath('2.id', $contains->id)
            ->assertJsonPath('3.nama_obat', 'A Kombinasi 00');

        $this->assertNotContains($inactive->id, array_column($response->json(), 'id'));
    }

    public function test_name_and_code_matches_are_ranked_before_other_searchable_fields(): void
    {
        $metadata = $this->medicine('META', 'A Kombinasi', ['komposisi' => 'Needle']);
        $containsCode = $this->medicine('CODE-NEEDLE', 'Z Kode Mengandung');
        $containsName = $this->medicine('CONTAINS', 'Obat Needle Tablet');
        $prefixCode = $this->medicine('NEEDLE-BOX', 'Z Kode Awalan');
        $prefixName = $this->medicine('PREFIX', 'NEEDLE 500 MG');
        $exactCode = $this->medicine('NEEDLE', 'Z Kode Tepat');
        $exactName = $this->medicine('EXACT', 'NEEDLE');

        $response = $this->getJson(route('penjualan.pos.products', [
            'branch_id' => $this->branch->id, 'q' => 'needle',
        ]))->assertOk();

        $this->assertSame([
            $exactName->id, $exactCode->id, $prefixName->id, $prefixCode->id,
            $containsName->id, $containsCode->id, $metadata->id,
        ], array_column($response->json(), 'id'));

        $this->getJson(route('penjualan.pos.products', [
            'branch_id' => $this->branch->id, 'q' => 'needle', 'limit' => 1,
        ]))->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $exactName->id);
    }

    public function test_empty_search_keeps_active_medicines_in_alphabetical_order(): void
    {
        $this->medicine('Z', 'ZETA');
        $this->medicine('INACTIVE', 'AAA NONAKTIF', ['is_active' => false]);
        $this->medicine('A', 'ALPHA');

        $response = $this->getJson(route('penjualan.pos.products', [
            'branch_id' => $this->branch->id, 'q' => '   ',
        ]))->assertOk()->assertJsonCount(2);

        $this->assertSame(['ALPHA', 'ZETA'], array_column($response->json(), 'nama_obat'));
    }

    private function medicine(string $code, string $name, array $attributes = []): MasterObatModel
    {
        return MasterObatModel::create(array_merge([
            'kode_obat' => $code, 'nama_obat' => $name, 'is_active' => true,
        ], $attributes));
    }
}
