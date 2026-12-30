<?php

namespace Tests\Feature;

use App\Models\Bom\BomAttachment;
use App\Models\Bom\BomEcn;
use App\Models\Bom\BomHeader;
use App\Models\Bom\BomPriceTier;
use App\Models\Bom\BomSnapshot;
use App\Models\MasterData\Material;
use App\Models\Organization\User;
use App\Services\BomEcnService;
use App\Services\BomHealthService;
use App\Services\BomQuoteService;
use App\Services\BomSnapshotService;
use App\Services\BomStructureService;
use App\Support\Barcode39;
use App\Support\MaterialTypeRegistry;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * BOM 扩展能力：快照/版本对比、ECN、附件、报价阶梯、健康检查、标签、导出、页面可达。
 */
class BomExtensionTest extends TestCase
{
    use DatabaseTransactions;

    private function bom(): BomHeader
    {
        $bom = BomHeader::with('product')->first();
        $this->assertNotNull($bom, '演示库需要至少一条 BOM');

        return $bom;
    }

    private function engineer(): User
    {
        return User::where('username', '孙八')->firstOrFail();
    }

    // ─── 快照 / 版本对比 ───

    public function test_snapshot_captures_items_and_cost(): void
    {
        $bom = $this->bom();
        $snapshot = app(BomSnapshotService::class)->capture($bom, '单元测试快照', '测试');

        $this->assertSame($bom->id, $snapshot->bom_header_id);
        $this->assertGreaterThan(0, $snapshot->item_count);
        $this->assertGreaterThanOrEqual(0, $snapshot->total_cost);
        $this->assertCount($snapshot->item_count, $snapshot->payload);
        $this->assertArrayHasKey('material_code', $snapshot->payload[0]);
    }

    public function test_snapshot_compare_detects_quantity_change(): void
    {
        $bom = $this->bom();
        $service = app(BomSnapshotService::class);
        $before = $service->capture($bom, '变更前');

        $lines = app(BomStructureService::class)->lines($bom->id);
        $this->assertNotEmpty($lines);
        $line = $lines[0];
        DB::table(MaterialTypeRegistry::bomTable($line['type']))
            ->where('id', $line['id'])
            ->update(['qty' => (float) $line['qty'] + 5]);

        $diff = $service->compare($before, null, $bom);

        $this->assertGreaterThanOrEqual(1, $diff['summary']['changed']);
        $this->assertNotEmpty($diff['changed']);
    }

    // ─── ECN ───

    public function test_ecn_full_flow_applies_change_and_bumps_version(): void
    {
        $bom = $this->bom();
        $lines = app(BomStructureService::class)->lines($bom->id);
        $this->assertNotEmpty($lines);
        $line = $lines[0];

        $service = app(BomEcnService::class);
        $ecn = $service->create($bom, [
            'title' => '单元测试：用量调整',
            'change_type' => 'quantity',
            'reason' => '测试',
            'effective_date' => now()->toDateString(),
        ], [[
            'action' => 'update',
            'type' => $line['type'],
            'material_id' => (int) $line['material_id'],
            'qty' => (float) $line['qty'] + 3,
            'unit' => $line['unit'],
        ]]);

        $this->assertMatchesRegularExpression('/^ECN-\d{6}-\d{3}$/', $ecn->ecn_no);
        $this->assertSame('draft', $ecn->status);

        $service->submit($ecn);
        $this->assertSame('submitted', $ecn->fresh()->status);

        $service->approve($ecn);
        $this->assertSame('approved', $ecn->fresh()->status);

        $oldVersion = $bom->version;
        $result = $service->apply($ecn);

        $this->assertSame(1, $result['applied']);
        $this->assertNotSame($oldVersion, $result['version']);
        $this->assertSame('applied', $ecn->fresh()->status);
        $this->assertSame('draft', $bom->fresh()->status, '变更后 BOM 退回草稿待重审');
        $this->assertGreaterThanOrEqual(1, BomSnapshot::where('bom_header_id', $bom->id)->count());
        $this->assertGreaterThanOrEqual(2, DB::table('bom_ecn_events')->where('bom_ecn_id', $ecn->id)->count());

        $this->expectException(\DomainException::class);
        $service->submit($ecn->fresh());
    }

    public function test_ecn_cannot_be_applied_before_approval(): void
    {
        $bom = $this->bom();
        $ecn = app(BomEcnService::class)->create($bom, ['title' => '未审批测试', 'change_type' => 'design'], []);

        $this->expectException(\DomainException::class);
        app(BomEcnService::class)->apply($ecn);
    }

    // ─── 健康检查 ───

    public function test_health_detects_duplicate_and_zero_qty(): void
    {
        $bom = $this->bom();
        $lines = app(BomStructureService::class)->lines($bom->id);
        $line = $lines[0];
        $table = MaterialTypeRegistry::bomTable($line['type']);

        $copy = (array) DB::table($table)->where('id', $line['id'])->first();
        unset($copy['id']);
        $copy['qty'] = 0;
        DB::table($table)->insert($copy);

        $issues = app(BomHealthService::class)->issues($bom);
        $codes = array_column($issues, 'code');

        $this->assertContains('duplicate', $codes);
        $this->assertContains('zero_qty', $codes);
    }

    public function test_health_detects_cycle(): void
    {
        $bom = $this->bom();
        $lines = app(BomStructureService::class)->lines($bom->id);
        $line = $lines[0];

        DB::table(MaterialTypeRegistry::bomTable($line['type']))
            ->where('id', $line['id'])
            ->update(['material_id' => (int) $bom->product_material_id]);

        $cycles = app(BomHealthService::class)->cycles($bom->fresh());

        $this->assertNotEmpty($cycles);
    }

    // ─── 报价 ───

    public function test_quote_computes_cost_and_price(): void
    {
        $bom = $this->bom();
        $quote = app(BomQuoteService::class)->quote($bom, ['margin' => 0.2, 'overhead_rate' => 0.1, 'scrap_rate' => 0.02]);

        $this->assertGreaterThan(0, $quote['material']);
        $this->assertGreaterThanOrEqual($quote['material'], $quote['cost']);
        $this->assertEqualsWithDelta($quote['cost'] / 0.8, $quote['price'], 0.05);
        $this->assertCount(4, app(BomQuoteService::class)->suggestTiers($quote));
    }

    public function test_price_tier_matches_quantity_band(): void
    {
        $bom = $this->bom();
        BomPriceTier::create([
            'bom_header_id' => $bom->id, 'tier_type' => 'qty',
            'min_qty' => 10, 'max_qty' => 99, 'unit_price' => 88.5, 'currency' => 'CNY',
        ]);

        $tier = app(BomQuoteService::class)->priceFor($bom, 50);

        $this->assertNotNull($tier);
        $this->assertSame(88.5, $tier->unit_price);
        $this->assertNull(app(BomQuoteService::class)->priceFor($bom, 5));
    }

    // ─── 条码 ───

    public function test_barcode39_svg_contains_rects_and_text(): void
    {
        $svg = Barcode39::svg('RM01-0001', 50, 2);

        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('<rect', $svg);
        $this->assertStringContainsString('RM01-0001', $svg);
        $this->assertSame('AB12', Barcode39::sanitize('ab12'));
    }

    // ─── 页面 ───

    public function test_extension_pages_render(): void
    {
        $this->actingAs($this->engineer());
        $bom = $this->bom();
        $line = app(BomStructureService::class)->lines($bom->id)[0];

        $this->get(route('bom.snapshots', $bom))->assertOk();
        $this->post(route('bom.snapshots.store', $bom), ['label' => '页面测试'])->assertRedirect();
        $snapshot = BomSnapshot::where('bom_header_id', $bom->id)->latest('id')->firstOrFail();
        $this->get(route('bom.snapshots.compare', [$bom, $snapshot]))->assertOk();

        $this->get(route('bom.ecns'))->assertOk();
        $this->post(route('bom.ecns.store', $bom), [
            'title' => '页面创建变更单',
            'change_type' => 'material',
            'item_action' => 'update',
            'item_material_code' => $line['material_id'] ? Material::find($line['material_id'])->material_code : '',
            'item_qty' => 2,
        ])->assertRedirect();
        $ecn = BomEcn::where('bom_header_id', $bom->id)->latest('id')->firstOrFail();
        $this->get(route('bom.ecns.show', $ecn))->assertOk();
        $this->post(route('bom.ecns.items.store', $ecn), [
            'action' => 'update',
            'material_code' => Material::find($line['material_id'])->material_code,
            'qty' => 3,
        ])->assertRedirect();

        $this->get(route('bom.attachments', $bom))->assertOk();
        Storage::fake('local');
        $this->post(route('bom.attachments.store', $bom), [
            'title' => '测试图纸',
            'category' => 'drawing',
            'file' => UploadedFile::fake()->create('drawing.pdf', 120, 'application/pdf'),
        ])->assertRedirect();
        $this->assertDatabaseHas('bom_attachments', ['bom_header_id' => $bom->id, 'title' => '测试图纸']);

        $this->get(route('bom.price-tiers', $bom))->assertOk();
        \Livewire\Livewire::test(\App\Livewire\PriceTierEditor::class, ['bom' => $bom])
            ->set('newTier.unit_price', 199)
            ->set('newTier.max_qty', 9)
            ->call('addTier')
            ->assertHasNoErrors();
        $this->assertDatabaseHas('bom_price_tiers', ['bom_header_id' => $bom->id, 'tier_type' => 'qty']);

        $this->get(route('bom.health', $bom))->assertOk();
        $this->get(route('materials.labels'))->assertOk()->assertSee('<svg', false);
        $this->get(route('bom.print', $bom))->assertOk();
        $this->get(route('bom.export', $bom))->assertOk();
        $this->get(route('search.index', ['q' => 'RM']))->assertOk();
        $this->getJson(route('search.quick', ['q' => 'RM']))->assertOk()->assertJsonStructure(['q', 'groups', 'flat', 'total']);
    }
}
