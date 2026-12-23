<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 物料类型分表（研发 / 仓储 / 生产统一数据底座）
 *
 * 1. materials 增加 material_type / approval_status：料号仍全公司唯一，
 *    但按类型挂各自的属性表；
 * 2. 每个类型一张属性表 material_{type}，1:1 关联 materials.id，
 *    字段差异放在各自表里，不再塞进 materials 的通用列。
 *
 * 类型定义见 config/material-types.php。
 */
return new class extends Migration
{
    public function up(): void
    {
        // ── 电子料属性 ──
        Schema::create('material_electronics', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('material_id')->unique();
            $table->string('mpn', 128)->nullable()->comment('制造商料号');
            $table->string('manufacturer', 64)->nullable()->comment('制造商');
            $table->string('footprint', 64)->nullable()->comment('封装');
            $table->string('value', 128)->nullable()->comment('名称/值 Comment');
            $table->string('device_type', 64)->nullable()->comment('器件类型');
            $table->string('mount_type', 16)->nullable()->comment('贴装方式');
            $table->string('side', 10)->nullable()->comment('默认装配面');
            $table->string('tolerance', 64)->nullable()->comment('精度/公差');
            $table->string('rated_voltage', 64)->nullable();
            $table->string('rated_current', 64)->nullable();
            $table->string('power_rating', 64)->nullable();
            $table->string('operating_temp', 64)->nullable();
            $table->string('datasheet', 500)->nullable();
            $table->string('supplier_part_no', 64)->nullable()->comment('供应商料号');
            $table->timestamps();
            $table->index(['mpn', 'manufacturer'], 'idx_el_mpn');
        });

        // ── 结构件属性 ──
        Schema::create('material_structural', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('material_id')->unique();
            $table->string('drawing_no', 64)->nullable()->comment('图号');
            $table->string('revision', 16)->nullable()->comment('图纸版本');
            $table->string('material', 64)->nullable()->comment('材质');
            $table->string('surface', 64)->nullable()->comment('表面处理');
            $table->string('process', 64)->nullable()->comment('加工工艺');
            $table->string('color', 32)->nullable();
            $table->string('mold_no', 64)->nullable()->comment('模具号');
            $table->unsignedInteger('cavity')->nullable()->comment('穴数');
            $table->decimal('weight_g', 10, 3)->nullable()->comment('单重(g)');
            $table->string('dimensions', 64)->nullable()->comment('外形尺寸');
            $table->string('tolerance', 64)->nullable()->comment('公差');
            $table->timestamps();
            $table->index('drawing_no', 'idx_st_drawing');
        });

        // ── 电路板属性 ──
        Schema::create('material_pcb', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('material_id')->unique();
            $table->unsignedSmallInteger('layers')->nullable()->comment('层数');
            $table->decimal('board_thickness', 6, 2)->nullable()->comment('板厚 mm');
            $table->string('copper_thickness', 32)->nullable()->comment('铜厚');
            $table->string('base_material', 64)->nullable()->comment('板材');
            $table->string('surface_finish', 64)->nullable()->comment('表面处理');
            $table->string('board_size', 64)->nullable()->comment('板尺寸');
            $table->string('solder_mask_color', 32)->nullable()->comment('阻焊颜色');
            $table->string('min_trace', 64)->nullable()->comment('最小线宽/间距');
            $table->string('impedance_control', 64)->nullable()->comment('阻抗控制');
            $table->timestamps();
        });

        // ── 包材属性 ──
        Schema::create('material_packaging', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('material_id')->unique();
            $table->string('material', 64)->nullable()->comment('材质');
            $table->string('dimensions', 64)->nullable()->comment('规格/尺寸');
            $table->string('print_content', 191)->nullable()->comment('印刷内容');
            $table->decimal('weight_g', 10, 2)->nullable()->comment('单重(g)');
            $table->string('capacity', 64)->nullable()->comment('装箱数');
            $table->timestamps();
        });

        // ── 辅料属性 ──
        Schema::create('material_consumable', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('material_id')->unique();
            $table->string('brand', 64)->nullable()->comment('品牌');
            $table->string('model', 64)->nullable()->comment('型号');
            $table->string('shelf_life', 32)->nullable()->comment('保质期');
            $table->string('hazard_class', 32)->nullable()->comment('危化等级');
            $table->string('msds_no', 64)->nullable()->comment('MSDS 编号');
            $table->timestamps();
        });

        // ── 组件属性 ──
        Schema::create('material_assembly', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('material_id')->unique();
            $table->string('model', 128)->nullable()->comment('型号');
            $table->string('composition', 255)->nullable()->comment('组成说明');
            $table->string('sub_bom_code', 32)->nullable()->comment('子 BOM 编号');
            $table->decimal('net_weight_g', 10, 3)->nullable()->comment('净重(g)');
            $table->timestamps();
        });

        // ── materials：类型 + 审核状态 ──
        Schema::table('materials', function (Blueprint $table) {
            $table->string('material_type', 20)->nullable()->after('subcategory_code')->comment('物料类型（见 config/material-types.php）');
            $table->string('approval_status', 16)->default('approved')->after('status')->comment('pending/approved/rejected');
            $table->unsignedBigInteger('approved_by')->nullable()->after('approval_status');
            $table->timestamp('approved_at')->nullable()->after('approved_by');

            $table->index(['material_type', 'status'], 'idx_material_type_status');
            $table->index('approval_status', 'idx_material_approval');
        });

        $this->backfillTypes();
    }

    /**
     * 历史物料按大类回填 material_type，并补一张空的属性行（便于后续直接编辑）。
     */
    protected function backfillTypes(): void
    {
        $map = config('material-types.categories', []);

        DB::table('materials')->orderBy('id')->chunkById(500, function ($rows) use ($map) {
            foreach ($rows as $row) {
                $type = $map[strtoupper((string) $row->category_code)] ?? config('material-types.fallback', 'assembly');
                DB::table('materials')->where('id', $row->id)->update(['material_type' => $type]);
            }
        });

        $types = array_keys(config('material-types.types', []));
        foreach ($types as $type) {
            $table = config("material-types.types.{$type}.material_table");
            if (! $table || ! Schema::hasTable($table)) {
                continue;
            }
            $ids = DB::table('materials')->where('material_type', $type)->pluck('id');
            foreach ($ids->chunk(500) as $chunk) {
                $now = now();
                $rows = $chunk->map(fn ($id) => [
                    'material_id' => $id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all();
                DB::table($table)->insertOrIgnore($rows);
            }
        }
    }

    public function down(): void
    {
        Schema::table('materials', function (Blueprint $table) {
            $table->dropIndex('idx_material_type_status');
            $table->dropIndex('idx_material_approval');
            $table->dropColumn(['material_type', 'approval_status', 'approved_by', 'approved_at']);
        });

        foreach (['material_assembly', 'material_consumable', 'material_packaging', 'material_pcb', 'material_structural', 'material_electronics'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
