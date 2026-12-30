<?php

namespace Tests\Feature;

use App\Livewire\BomLineEditor;
use App\Livewire\LabelTemplateDesigner;
use App\Livewire\QuotationEditor;
use App\Models\Bom\BomHeader;
use App\Models\Bom\BomPriceTier;
use App\Models\Bom\BomProjectTemplate;
use App\Models\Bom\BomQuotation;
use App\Models\Bom\LabelTemplate;
use App\Models\MasterData\Material;
use App\Models\Organization\User;
use App\Services\BomProjectTemplateService;
use App\Services\BomQuotationService;
use App\Services\BomStructureService;
use App\Support\QrCode;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Livewire 扩展：BOM 行内编辑、报价阶梯、标签模板设计器、BOM 项目模板、报价单审批流。
 */
class BomLivewireExtensionTest extends TestCase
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

    private function firstLine(BomHeader $bom): array
    {
        $lines = app(BomStructureService::class)->lines($bom->id);
        $this->assertNotEmpty($lines, 'BOM 需要至少一行明细');

        return $lines[0];
    }

    // ─── 行内编辑 ───

    public function test_line_editor_updates_qty_only_in_draft(): void
    {
        $this->actingAs($this->engineer());
        $bom = $this->bom();
        $line = $this->firstLine($bom);

        // 已审核状态：拒改
        DB::table('bom_headers')->where('id', $bom->id)->update(['status' => 'released']);
        $bom->refresh();
        Livewire::test(BomLineEditor::class, ['bom' => $bom])
            ->call('saveCell', $line['type'], (int) $line['id'], 'qty', 9)
            ->assertSet('error', 'BOM 已审核，不能改明细；请先走 ECN 变更。');

        // 草稿状态：改成功
        DB::table('bom_headers')->where('id', $bom->id)->update(['status' => 'draft']);
        $bom->refresh();
        $newQty = (float) $line['qty'] + 3.5;
        Livewire::test(BomLineEditor::class, ['bom' => $bom])
            ->call('saveCell', $line['type'], (int) $line['id'], 'qty', $newQty)
            ->assertSet('error', null);

        $table = \App\Support\MaterialTypeRegistry::bomTable($line['type']);
        $this->assertEqualsWithDelta($newQty, (float) DB::table($table)->where('id', $line['id'])->value('qty'), 0.0001);
        // 兼容投影同步
        $this->assertEqualsWithDelta($newQty, (float) DB::table('bom_lines')
            ->where('bom_header_id', $bom->id)->where('material_id', $line['material_id'])->value('qty_per'), 0.0001);
    }

    public function test_line_editor_rejects_non_whitelisted_field_and_bad_qty(): void
    {
        $this->actingAs($this->engineer());
        $bom = $this->bom();
        $line = $this->firstLine($bom);
        DB::table('bom_headers')->where('id', $bom->id)->update(['status' => 'draft']);
        $bom->refresh();

        Livewire::test(BomLineEditor::class, ['bom' => $bom])
            ->call('saveCell', $line['type'], (int) $line['id'], 'material_id', 2)
            ->assertSet('error', '该字段不允许编辑');

        Livewire::test(BomLineEditor::class, ['bom' => $bom])
            ->call('saveCell', $line['type'], (int) $line['id'], 'qty', 'abc')
            ->assertSet('error', '用量必须是非负数字');
    }

    // ─── 标签模板 + 二维码 ───

    public function test_label_template_designer_saves_and_renders_qr(): void
    {
        $this->actingAs($this->engineer());

        Livewire::test(LabelTemplateDesigner::class)
            ->set('name', '测试 50x30 双码标签')
            ->set('codeType', 'both')
            ->set('qrContent', '{{code}}|{{name}}')
            ->set('showLot', true)
            ->call('save')
            ->assertSet('error', null);

        $template = LabelTemplate::where('name', '测试 50x30 双码标签')->firstOrFail();
        $this->assertSame('both', $template->code_type);
        $this->assertSame(50.0, (float) $template->width_mm);

        // 变量替换
        $text = $template->qrText(['code' => 'RM01-0001', 'name' => '贴片电阻', 'spec' => '0402 10K', 'date' => '2026-12-30', 'lot' => 'L1']);
        $this->assertSame('RM01-0001|贴片电阻', $text);
        $this->assertStringContainsString('<svg', QrCode::svg($text, 80));

        // 打印页渲染模板 + 二维码 + 条码
        $this->get(route('materials.labels', ['template_id' => $template->id, 'copies' => 1]))
            ->assertOk()
            ->assertSee('测试 50x30 双码标签', false)
            ->assertSee('<svg', false);
    }

    public function test_label_template_designer_accepts_default_and_delete(): void
    {
        $this->actingAs($this->engineer());

        $component = Livewire::test(LabelTemplateDesigner::class)
            ->set('name', '默认标签候选')
            ->call('save')
            ->assertSet('error', null);

        $component->call('setDefault');
        $template = LabelTemplate::where('name', '默认标签候选')->firstOrFail();
        $this->assertTrue((bool) $template->fresh()->is_default);

        $component->call('destroy');
        $this->assertDatabaseMissing('label_templates', ['id' => $template->id]);
    }

    // ─── BOM 项目模板 ───

    public function test_project_template_from_bom_and_apply_creates_new_bom(): void
    {
        $this->actingAs($this->engineer());
        $bom = $this->bom();
        $lineCount = count(app(BomStructureService::class)->lines($bom->id));

        $this->get(route('bom.templates.index'))->assertOk();
        $this->get(route('bom.templates.create'))->assertOk();

        $this->post(route('bom.templates.store'), [
            'bom_id' => $bom->id,
            'name' => '测试项目模板',
            'product_category' => '测试类',
        ])->assertRedirect();

        $template = BomProjectTemplate::where('name', '测试项目模板')->firstOrFail();
        $this->assertSame($lineCount, (int) $template->item_count);
        $this->assertNotEmpty($template->items);

        $this->get(route('bom.templates.show', $template))->assertOk();

        $productCode = Material::find($bom->product_material_id)->material_code ?? Material::where('status', 1)->value('material_code');
        $newCode = 'BT-TEST-'.now()->format('His');
        $this->post(route('bom.templates.apply', $template), [
            'bom_code' => $newCode,
            'product_material_code' => $productCode,
            'version' => 'V9',
        ])->assertRedirect();

        $created = BomHeader::where('bom_code', $newCode)->firstOrFail();
        $this->assertSame('V9', $created->version);
        $this->assertNotEmpty(app(BomStructureService::class)->lines($created->id));
    }

    public function test_project_template_service_skips_missing_material(): void
    {
        $bom = $this->bom();
        $template = app(BomProjectTemplateService::class)->fromBom($bom, ['name' => '含失效物料模板']);
        // 人为插入一条不存在的物料
        $items = $template->items;
        $items[] = ['material_code' => 'NOT-EXIST-999', 'name' => '失效件', 'type' => 'electronic', 'qty' => 1, 'unit' => 'PCS'];
        $template->update(['items' => $items, 'item_count' => count($items)]);

        $result = app(BomProjectTemplateService::class)->applyToNewBom($template, [
            'bom_code' => 'BT-SKIP-'.now()->format('His'),
            'product_material_id' => $bom->product_material_id,
            'version' => 'V1',
        ]);

        $this->assertSame(1, $result['skipped']);
        $this->assertGreaterThan(0, $result['applied']);
    }

    // ─── 报价单审批流 ───

    public function test_quotation_full_approval_flow(): void
    {
        $this->actingAs($this->engineer());
        $this->engineer()->givePermissionTo('bom.quote.approve');
        $bom = $this->bom();

        Livewire::test(QuotationEditor::class)
            ->set('bomId', $bom->id)
            ->set('customerName', '测试客户')
            ->set('qty', 100)
            ->set('unitPrice', 12.5)
            ->call('saveDraft')
            ->assertSet('error', null);

        $quotation = BomQuotation::where('customer_name', '测试客户')->latest('id')->firstOrFail();
        $this->assertSame('draft', $quotation->status);
        $this->assertStringStartsWith('Q-', $quotation->quote_no);
        $this->assertEqualsWithDelta(1412.5, $quotation->total_amount, 0.01);

        $this->get(route('quotations.index'))->assertOk()->assertSee($quotation->quote_no);
        $this->get(route('quotations.show', $quotation))->assertOk();

        $this->post(route('quotations.submit', $quotation))->assertRedirect();
        $this->assertSame('submitted', $quotation->fresh()->status);

        $this->post(route('quotations.approve', $quotation))->assertRedirect();
        $this->assertSame('approved', $quotation->fresh()->status);
        $this->assertNotNull($quotation->fresh()->approved_at);

        $this->post(route('quotations.send', $quotation))->assertRedirect();
        $this->assertSame('sent', $quotation->fresh()->status);

        $this->post(route('quotations.accept', $quotation))->assertRedirect();
        $this->assertSame('accepted', $quotation->fresh()->status);

        // 已接受后不可再作废
        $this->post(route('quotations.void', $quotation))->assertSessionHasErrors('quotation');
        $this->assertSame('accepted', $quotation->fresh()->status);

        $this->assertGreaterThanOrEqual(5, $quotation->events()->count());
    }

    public function test_quotation_reject_and_resubmit(): void
    {
        $this->actingAs($this->engineer());
        $bom = $this->bom();
        $service = app(BomQuotationService::class);

        $quotation = $service->create($bom, [
            'customer_name' => '驳回测试客户',
            'qty' => 10,
            'unit_price' => 8,
            'tax_rate' => 0.13,
        ]);

        $service->submit($quotation);
        $service->reject($quotation, null, '价格偏高');
        $this->assertSame('rejected', $quotation->fresh()->status);

        $service->submit($quotation->fresh());
        $this->assertSame('submitted', $quotation->fresh()->status);

        // 未提交直接批准应报错
        $draft = $service->create($bom, [
            'customer_name' => '草稿客户',
            'qty' => 1,
            'unit_price' => 1,
        ]);
        $this->expectException(\DomainException::class);
        $service->approve($draft);
    }

    public function test_quotation_editor_hits_tier_price(): void
    {
        $this->actingAs($this->engineer());
        $bom = $this->bom();

        BomPriceTier::create([
            'bom_header_id' => $bom->id,
            'tier_type' => 'qty',
            'min_qty' => 100,
            'max_qty' => 499,
            'unit_price' => 9.9,
            'currency' => 'CNY',
        ]);

        $component = Livewire::test(QuotationEditor::class)
            ->set('bomId', $bom->id);

        $component->set('qty', 200);
        $this->assertEqualsWithDelta(9.9, (float) $component->get('unitPrice'), 0.001);
    }
}



