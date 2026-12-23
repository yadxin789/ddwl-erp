<?php

namespace Tests\Feature;

use App\Models\Bom\BomHeader;
use App\Models\MasterData\Material;
use App\Models\MasterData\MaterialAttribute;
use App\Models\Organization\User;
use App\Models\Production\MaterialShortage;
use App\Models\Production\ProductionOrder;
use App\Services\BomImportService;
use App\Services\BomReadinessService;
use App\Services\BomStructureService;
use App\Services\MaterialService;
use App\Services\ShortageService;
use App\Support\MaterialTypeRegistry;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * BOM 与仓库统一数据底座
 *
 * 覆盖 6 条要求：分类型建表 / 设计软件 BOM 直导 / 仓库与 BOM 同构 /
 * BOM 齐套检查与自动建档 / 生产缺料清单 / 研产销同一物料底座。
 */
class BomStructureTest extends TestCase
{
    use DatabaseTransactions;

    private string $suffix;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->suffix = substr((string) uniqid(), -6);
    }

    /** 要求 1：不同类型物料各自独立建表（字段结构不同） */
    public function test_each_material_type_has_its_own_material_and_bom_tables(): void
    {
        foreach (MaterialTypeRegistry::order() as $type) {
            $this->assertTrue(
                Schema::hasTable(MaterialTypeRegistry::materialTable($type)),
                "物料类型 {$type} 缺少属性表"
            );
            $this->assertTrue(
                Schema::hasTable(MaterialTypeRegistry::bomTable($type)),
                "物料类型 {$type} 缺少 BOM 明细表"
            );
        }

        // 结构确实不同：电子料有封装/位号，结构件有图号/装配位置
        $this->assertTrue(Schema::hasColumn('material_electronics', 'footprint'));
        $this->assertTrue(Schema::hasColumn('bom_items_electronic', 'designator'));
        $this->assertTrue(Schema::hasColumn('material_structural', 'drawing_no'));
        $this->assertTrue(Schema::hasColumn('bom_items_structural', 'assemble_position'));
        $this->assertTrue(Schema::hasColumn('bom_items_packaging', 'pack_level'));
    }

    /** 要求 1/6：BOM 明细分表落库，同时保留 bom_lines 兼容投影 */
    public function test_bom_items_are_split_by_type_and_legacy_lines_stay_in_sync(): void
    {
        $product = $this->makeMaterial('assembly', 'FG', '测试成品');
        $resistor = $this->makeMaterial('electronic', 'EL', '贴片电阻');
        $bracket = $this->makeMaterial('structural', 'ST', '固定支架');
        $carton = $this->makeMaterial('packaging', 'PA', '外箱');

        $bom = $this->makeBom($product);
        $structure = app(BomStructureService::class);

        $structure->addItem($bom, 'electronic', [
            'material_id' => $resistor->id, 'qty' => 4, 'designator' => 'R1,R2,R3,R4', 'side' => 'Top',
        ]);
        $structure->addItem($bom, 'structural', [
            'material_id' => $bracket->id, 'qty' => 1, 'assemble_position' => '底部', 'drawing_rev' => 'A',
        ]);
        $structure->addItem($bom, 'packaging', [
            'material_id' => $carton->id, 'qty' => 1, 'pack_level' => '外箱',
        ]);

        $this->assertSame(1, DB::table('bom_items_electronic')->where('bom_header_id', $bom->id)->count());
        $this->assertSame(1, DB::table('bom_items_structural')->where('bom_header_id', $bom->id)->count());
        $this->assertSame(1, DB::table('bom_items_packaging')->where('bom_header_id', $bom->id)->count());

        // 产品编码 + BOM 编码把同一张 BOM 的各类物料串起来
        $row = DB::table('bom_items_electronic')->where('bom_header_id', $bom->id)->first();
        $this->assertSame($bom->bom_code, $row->bom_code);
        $this->assertSame($product->material_code, $row->product_code);
        $this->assertSame('R1,R2,R3,R4', $row->designator);

        // 旧查询仍能读到 3 行
        $this->assertSame(3, DB::table('bom_lines')->where('bom_header_id', $bom->id)->count());

        $grouped = $structure->grouped($bom);
        $this->assertSame(1, $grouped['electronic']['count']);
        $this->assertSame(4.0, (float) $grouped['electronic']['rows'][0]['qty']);
        $this->assertSame('贴片电阻', $grouped['electronic']['rows'][0]['material_name']);

        $requirements = $structure->requirements($bom->id);
        $this->assertSame(3, count($requirements));
        $this->assertEqualsWithDelta(4.0, $requirements[$resistor->id]['qty_per'], 0.0001);
    }

    /** 类型错位写入必须被拒绝（防止结构料混进电子料表） */
    public function test_adding_item_to_wrong_type_table_is_rejected(): void
    {
        $product = $this->makeMaterial('assembly', 'FG', '测试成品');
        $bracket = $this->makeMaterial('structural', 'ST', '固定支架');
        $bom = $this->makeBom($product);

        $this->expectException(\DomainException::class);

        app(BomStructureService::class)->addItem($bom, 'electronic', [
            'material_id' => $bracket->id, 'qty' => 1,
        ]);
    }

    /** 要求 2：Altium 导出的 BOM 直导，自动分类为电子料并给未匹配料号建档 */
    public function test_altium_bom_import_goes_to_electronic_table_and_creates_pending_materials(): void
    {
        $product = $this->makeMaterial('assembly', 'FG', '电源成品');

        $csv = implode("\n", [
            'Designator,Comment,Footprint,Quantity,Manufacturer Part Number,Manufacturer,Description',
            'R1,10K,0603,2,YAGEO-RC0603-10K,YAGEO,10K 1% 0603',
            'C1,100nF,0603,3,GRM188R71C104KA01D,Murata,100nF 50V X7R',
            'U1,LM2596S,TO-263,1,LM2596S-ADJ,Texas Instruments,降压稳压器',
        ]);

        $import = app(BomImportService::class)->parseExcel(
            UploadedFile::fake()->createWithContent('PSU120_BOM_Altium.csv', $csv),
            $product->id,
            [],
            'altium'
        );

        $this->assertSame('Altium Designer', $import->source_tool);
        $this->assertSame(3, $import->total_rows);
        $this->assertSame(
            3,
            DB::table('bom_import_rows')->where('import_id', $import->id)->where('material_type', 'electronic')->count()
        );

        $bom = app(BomImportService::class)->confirm((int) $import->id);

        $this->assertSame(3, DB::table('bom_items_electronic')->where('bom_header_id', $bom->id)->count());
        $this->assertSame(3, DB::table('bom_lines')->where('bom_header_id', $bom->id)->count());

        // 位号与封装随行落库
        $designators = DB::table('bom_items_electronic')->where('bom_header_id', $bom->id)
            ->pluck('designator')->all();
        $this->assertContains('R1', $designators);

        // 未匹配料号自动建档 → 待审核
        $created = Material::whereIn('name', ['10K', '100nF', 'LM2596S'])->get();
        $this->assertCount(3, $created);
        $this->assertTrue($created->every(fn (Material $m) => $m->approval_status === 'pending'));
        $this->assertTrue($created->every(fn (Material $m) => $m->material_type === 'electronic'));

        $attr = MaterialAttribute::for('electronic')
            ->where('material_id', $created->firstWhere('name', 'LM2596S')->id)
            ->first();
        $this->assertSame('LM2596S-ADJ', $attr->mpn);
    }

    /** 要求 2：SolidWorks 结构件 BOM 直导 → 结构件表 + 结构属性 */
    public function test_solidworks_bom_import_goes_to_structural_table(): void
    {
        $product = $this->makeMaterial('assembly', 'FG', '整机');

        $csv = implode("\n", [
            '序号,零件号,零件名称,数量,材质,图号,版本,表面处理',
            '1,SW-001,上盖,1,ABS,SW-DWG-001,A,喷涂',
            '2,SW-002,底座,1,AL6063,SW-DWG-002,B,阳极氧化',
        ]);

        $import = app(BomImportService::class)->parseExcel(
            UploadedFile::fake()->createWithContent('PSU120_结构件BOM_SolidWorks.csv', $csv),
            $product->id,
            [],
            'solidworks'
        );

        $this->assertSame('SolidWorks', $import->source_tool);
        $bom = app(BomImportService::class)->confirm((int) $import->id);

        $this->assertSame(2, DB::table('bom_items_structural')->where('bom_header_id', $bom->id)->count());
        $this->assertSame(0, DB::table('bom_items_electronic')->where('bom_header_id', $bom->id)->count());

        $material = Material::where('material_type', 'structural')->where('name', '上盖')->firstOrFail();
        $attr = MaterialAttribute::for('structural')->where('material_id', $material->id)->first();
        $this->assertSame('SW-DWG-001', $attr->drawing_no);
        $this->assertSame('ABS', $attr->material);

        $line = DB::table('bom_items_structural')->where('bom_header_id', $bom->id)->first();
        $this->assertSame('A', $line->drawing_rev);
    }

    /** 要求 3/4：仓库表与 BOM 同构；齐套检查缺库存卡自动补建并标记缺料 */
    public function test_readiness_check_creates_stock_card_and_flags_shortage(): void
    {
        $product = $this->makeMaterial('assembly', 'FG', '齐套测试成品');
        // 直接建物料（跳过 MaterialService），模拟"物料存在但仓库没有卡"
        $chip = Material::create([
            'material_code' => 'EL-T-' . $this->suffix,
            'category_code' => 'EL',
            'material_type' => 'electronic',
            'name' => '齐套芯片',
            'spec' => 'SOP-8',
            'unit' => 'PCS',
            'status' => 1,
            'approval_status' => 'pending',
        ]);

        $bom = $this->makeBom($product);
        app(BomStructureService::class)->addItem($bom, 'electronic', [
            'material_id' => $chip->id, 'qty' => 2,
        ]);

        $this->assertFalse(
            DB::table('inventory_stock')->where('material_id', $chip->id)->exists(),
            '前置条件：该物料此时不应有库存卡'
        );

        $check = app(BomReadinessService::class)->check($bom->refresh(), 'approve');

        // 库存卡自动补建（数量 0），仓库台账与 BOM 同结构
        $this->assertTrue(DB::table('inventory_stock')->where('material_id', $chip->id)->exists());
        $this->assertSame('shortage', $check->status);
        $this->assertSame(1, $check->shortage_items);
        $this->assertSame('shortage', $bom->refresh()->readiness);
        $this->assertNotNull($bom->last_checked_at);
    }

    /** 要求 5：生产计划下达后按 BOM 查库存，缺料自动生成缺料清单并报警 */
    public function test_shortage_list_is_generated_for_production_order(): void
    {
        $product = $this->makeMaterial('assembly', 'FG', '缺料测试成品');
        $resistor = $this->makeMaterial('electronic', 'EL', '缺料电阻');
        $screw = $this->makeMaterial('structural', 'ST', '缺料螺丝');

        $bom = $this->makeBom($product);
        $structure = app(BomStructureService::class);
        $structure->addItem($bom, 'electronic', ['material_id' => $resistor->id, 'qty' => 4]);
        $structure->addItem($bom, 'structural', ['material_id' => $screw->id, 'qty' => 8]);

        $order = ProductionOrder::create([
            'order_no' => 'MO-SHORT-' . $this->suffix,
            'product_material_id' => $product->id,
            'bom_id' => $bom->id,
            'plan_qty' => 10,
            'completed_qty' => 0,
            'defective_qty' => 0,
            'status' => 'planned',
            'start_date' => now()->toDateString(),
            'created_by' => 1,
        ]);

        $shortage = app(ShortageService::class)->checkForOrder($order);

        $this->assertInstanceOf(MaterialShortage::class, $shortage);
        $this->assertSame('open', $shortage->status);
        $this->assertSame(2, $shortage->total_items);
        $this->assertSame(2, $shortage->shortage_items);
        $this->assertCount(2, $shortage->lines);

        $line = $shortage->lines->firstWhere('material_id', $resistor->id);
        $this->assertEqualsWithDelta(40.0, (float) $line->required_qty, 0.0001);
        $this->assertEqualsWithDelta(0.0, (float) $line->available_qty, 0.0001);
        $this->assertEqualsWithDelta(40.0, (float) $line->shortage_qty, 0.0001);
        $this->assertSame('purchase', $line->handling);
        $this->assertNotNull($shortage->notified_at);
    }

    /** 页面可达：BOM 详情（多标签）、仓库物料台账、物料待审核、缺料清单 */
    public function test_bom_and_warehouse_pages_render(): void
    {
        $product = $this->makeMaterial('assembly', 'FG', '页面测试成品');
        $resistor = $this->makeMaterial('electronic', 'EL', '页面测试电阻');
        $bom = $this->makeBom($product);
        app(BomStructureService::class)->addItem($bom, 'electronic', [
            'material_id' => $resistor->id, 'qty' => 1, 'designator' => 'R9',
        ]);

        $user = User::orderBy('id')->firstOrFail();
        $user->givePermissionTo(['bom.view', 'warehouse.view', 'production.order.view']);

        $this->actingAs($user)->get(route('bom.show', $bom))->assertOk()->assertSee('电子料');
        $this->actingAs($user)->get(route('warehouse.materials'))->assertOk();
        $this->actingAs($user)->get(route('production.shortages'))->assertOk();
    }

    /* ------------------------------- 辅助 ------------------------------- */

    private function makeMaterial(string $type, string $categoryCode, string $name): Material
    {
        $this->seq++;

        return app(MaterialService::class)->create([
            'material_code' => strtoupper(substr($type, 0, 2)) . '-T' . $this->suffix . '-' . $this->seq,
            'category_code' => $categoryCode,
            'material_type' => $type,
            'name' => $name,
            'spec' => 'TEST',
            'unit' => 'PCS',
        ]);
    }

    private function makeBom(Material $product): BomHeader
    {
        return BomHeader::create([
            'bom_code' => 'BOM-' . $product->material_code . '-V1.0',
            'product_material_id' => $product->id,
            'version' => 'V1.0',
            'status' => 'draft',
            'readiness' => 'unknown',
            'created_by' => 1,
        ]);
    }
}
