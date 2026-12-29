<?php

namespace Tests\Feature;

use App\Models\Bom\BomAlternate;
use App\Models\Bom\BomHeader;
use App\Models\Organization\User;
use App\Services\BomCostService;
use App\Services\BomStructureService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * BOM 多阶展开、成本卷积、替代料与反查。
 */
class BomCostTest extends TestCase
{
    use DatabaseTransactions;

    public function test_rollup_expands_levels_and_totals_cost(): void
    {
        $bom = BomHeader::with('product')->first();
        $this->assertNotNull($bom, '演示库需要至少一条 BOM');

        $rollup = app(BomCostService::class)->rollup($bom);

        $this->assertNotEmpty($rollup['rows']);
        $this->assertGreaterThanOrEqual(1, $rollup['max_level']);
        $this->assertGreaterThanOrEqual(0, $rollup['total']);

        foreach ($rollup['rows'] as $row) {
            $this->assertArrayHasKey('unit_cost', $row);
            $this->assertArrayHasKey('cost_source', $row);
            $this->assertNotEmpty($row['code']);
        }
    }

    public function test_where_used_finds_parent_bom(): void
    {
        $bom = BomHeader::first();
        $lines = app(BomStructureService::class)->lines($bom->id);
        $this->assertNotEmpty($lines, '演示 BOM 需要至少一条明细');

        $usages = app(BomCostService::class)->whereUsed((int) $lines[0]['material_id']);
        $this->assertTrue($usages->contains(fn ($row) => $row['bom_id'] === $bom->id));
    }

    public function test_alternates_can_be_managed_and_listed(): void
    {
        $this->actingAs(User::where('username', '孙八')->firstOrFail());

        $bom = BomHeader::first();
        $lines = app(BomStructureService::class)->lines($bom->id);
        $this->assertNotEmpty($lines);

        $materialId = (int) $lines[0]['material_id'];
        $altId = (int) DB::table('materials')->where('id', '!=', $materialId)->value('id');
        $this->assertTrue($altId > 0);

        $this->post(route('bom.alternates.store', $bom), [
            'material_id' => $materialId,
            'alternate_material_id' => $altId,
            'priority' => 2,
        ])->assertRedirect();

        $this->assertTrue(BomAlternate::where('bom_header_id', $bom->id)
            ->where('material_id', $materialId)->where('alternate_material_id', $altId)->exists());

        $listed = app(BomCostService::class)->alternates($bom);
        $this->assertTrue($listed->contains(fn ($row) => (int) $row->alternate_material_id === $altId));

        $this->get(route('bom.tree', $bom))->assertOk()->assertSee($bom->bom_code);
    }
}
