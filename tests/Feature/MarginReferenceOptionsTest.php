<?php

namespace Tests\Feature;

use App\Models\GolonganModel;
use App\Models\MainGolonganModel;
use App\Models\MarginsModel;
use App\Models\SubGolonganModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MarginReferenceOptionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    #[DataProvider('classificationLevels')]
    public function test_dropdown_excludes_existing_margins_only_at_the_requested_level(string $level, string $otherLevel): void
    {
        $assigned = $this->createHierarchy('USED');
        $inactive = $this->createHierarchy('INACTIVE');
        $available = $this->createHierarchy('FREE');

        $margin = MarginsModel::create([
            'tingkat' => $level, 'reference_id' => $assigned[$level]->id,
            'faktor_jual' => 1.2, 'is_active' => true,
        ]);
        MarginsModel::create([
            'tingkat' => $level, 'reference_id' => $inactive[$level]->id,
            'faktor_jual' => 1.2, 'is_active' => false,
        ]);
        MarginsModel::create([
            'tingkat' => $level, 'reference_id' => null, 'faktor_jual' => 1.2,
        ]);
        MarginsModel::create([
            'tingkat' => $otherLevel, 'reference_id' => $available[$otherLevel]->id, 'faktor_jual' => 1.2,
        ]);

        $this->getJson(route('margin.getReferences', $level))->assertOk()->assertExactJson([
            ['id' => $available[$level]->id, 'nama' => $available[$level]->nama],
        ]);

        $this->deleteJson(route('margin.destroy', $margin->id))->assertOk()->assertJsonPath('success', true);

        $this->getJson(route('margin.getReferences', $level))->assertOk()->assertJsonCount(2)
            ->assertJsonFragment(['id' => $assigned[$level]->id, 'nama' => $assigned[$level]->nama])
            ->assertJsonFragment(['id' => $available[$level]->id, 'nama' => $available[$level]->nama]);
    }

    #[DataProvider('classificationLevels')]
    public function test_edit_keeps_its_own_reference_without_showing_other_assigned_references(string $level, string $otherLevel): void
    {
        $current = $this->createHierarchy('CURRENT');
        $other = $this->createHierarchy('OTHER');
        $available = $this->createHierarchy('FREE');

        $margin = MarginsModel::create([
            'tingkat' => $level, 'reference_id' => $current[$level]->id, 'faktor_jual' => 1.2,
        ]);
        MarginsModel::create([
            'tingkat' => $level, 'reference_id' => $other[$level]->id, 'faktor_jual' => 1.2,
        ]);
        MarginsModel::create([
            'tingkat' => $otherLevel, 'reference_id' => $available[$otherLevel]->id, 'faktor_jual' => 1.2,
        ]);

        $this->getJson(route('margin.getReferences', ['tingkat' => $level, 'margin_id' => $margin->id]))
            ->assertOk()->assertJsonCount(2)
            ->assertJsonFragment(['id' => $current[$level]->id, 'nama' => $current[$level]->nama])
            ->assertJsonFragment(['id' => $available[$level]->id, 'nama' => $available[$level]->nama]);

        $this->getJson(route('margin.getReferences', ['tingkat' => $otherLevel, 'margin_id' => $margin->id]))
            ->assertOk()->assertJsonCount(2)
            ->assertJsonFragment(['id' => $current[$otherLevel]->id, 'nama' => $current[$otherLevel]->nama])
            ->assertJsonFragment(['id' => $other[$otherLevel]->id, 'nama' => $other[$otherLevel]->nama]);

        $this->getJson(route('margin.getReferences', $level))->assertOk()->assertExactJson([
            ['id' => $available[$level]->id, 'nama' => $available[$level]->nama],
        ]);
    }

    public static function classificationLevels(): array
    {
        return [
            'golongan' => ['golongan', 'main_golongan'],
            'main golongan' => ['main_golongan', 'sub_golongan'],
            'sub golongan' => ['sub_golongan', 'golongan'],
        ];
    }

    private function createHierarchy(string $code): array
    {
        $group = GolonganModel::create(['kode' => $code, 'nama' => 'Golongan '.$code]);
        $main = MainGolonganModel::create([
            'golongan_id' => $group->id, 'kode' => $code, 'nama' => 'Main '.$code,
        ]);
        $sub = SubGolonganModel::create([
            'main_golongan_id' => $main->id, 'kode' => $code, 'nama' => 'Sub '.$code,
        ]);

        return ['golongan' => $group, 'main_golongan' => $main, 'sub_golongan' => $sub];
    }
}
