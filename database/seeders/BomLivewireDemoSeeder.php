<?php

namespace Database\Seeders;

use App\Models\Bom\BomHeader;
use App\Models\Bom\BomProjectTemplate;
use App\Models\Bom\BomQuotation;
use App\Models\Bom\LabelTemplate;
use App\Models\Organization\User;
use App\Services\BomProjectTemplateService;
use App\Services\BomQuotationService;
use Illuminate\Database\Seeder;

/**
 * Livewire 扩展演示数据：标签模板、BOM 项目模板、不同状态的报价单。
 * 幂等：已存在则跳过。
 */
class BomLivewireDemoSeeder extends Seeder
{
    public function run(): void
    {
        $author = User::where('username', '孙八')->first() ?? User::orderBy('id')->first();

        // ── 标签模板 ──
        if (LabelTemplate::count() === 0) {
            LabelTemplate::create([
                'name' => '默认物料标签 50×30',
                'width_mm' => 50, 'height_mm' => 30, 'per_row' => 3,
                'show_name' => true, 'show_spec' => true, 'show_unit' => true,
                'show_date' => true, 'show_lot' => false,
                'code_type' => 'code39', 'qr_content' => '{{code}}',
                'font_size' => 9, 'is_default' => true,
                'created_by' => $author?->id,
            ]);
            LabelTemplate::create([
                'name' => '精密件双码标签 40×20',
                'width_mm' => 40, 'height_mm' => 20, 'per_row' => 4,
                'show_name' => true, 'show_spec' => false, 'show_unit' => true,
                'show_date' => true, 'show_lot' => true,
                'code_type' => 'both', 'qr_content' => '{{code}}|{{name}}|{{lot}}',
                'font_size' => 8, 'is_default' => false,
                'created_by' => $author?->id,
            ]);
        }

        $bom = BomHeader::with('product')->orderBy('id')->first();
        if (! $bom) {
            return;
        }

        // ── BOM 项目模板 ──
        if (BomProjectTemplate::count() === 0) {
            app(BomProjectTemplateService::class)->fromBom($bom, [
                'name' => '标准控制板项目模板',
                'product_category' => '小家电控制板',
                'description' => '从演示 BOM 抽取，用于新项目快速起 BOM',
            ]);
        }

        // ── 报价单（草稿 / 待审批 / 已批准 / 已接受） ──
        if (BomQuotation::count() === 0) {
            $service = app(BomQuotationService::class);

            $draft = $service->create($bom, [
                'customer_name' => '深圳示例电子有限公司',
                'qty' => 500, 'unit_price' => 12.8, 'tax_rate' => 0.13,
                'note' => '首批试产报价',
            ]);

            $submitted = $service->create($bom, [
                'customer_name' => '东莞示例电器厂',
                'qty' => 2000, 'unit_price' => 11.6, 'tax_rate' => 0.13,
                'note' => '年度框架首单',
            ]);
            $service->submit($submitted);

            $approved = $service->create($bom, [
                'customer_name' => '广州示例智能科技',
                'qty' => 5000, 'unit_price' => 10.4, 'tax_rate' => 0.13,
                'note' => '量产报价，待发送客户',
            ]);
            $service->submit($approved);
            $service->approve($approved, $author?->id, '成本核算通过');

            $accepted = $service->create($bom, [
                'customer_name' => '宁波示例电机',
                'qty' => 800, 'unit_price' => 12.2, 'tax_rate' => 0.13,
                'note' => '客户已确认，转销售订单',
            ]);
            $service->submit($accepted);
            $service->approve($accepted, $author?->id);
            $service->send($accepted);
            $service->accept($accepted);
        }
    }
}
