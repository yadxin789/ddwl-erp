<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * BOM 按物料类型分表
 *
 * 每个物料类型一张明细表 bom_items_{type}，用 bom_code（BOM 编码）+
 * product_code（产品编码）把同一份 BOM 的各类型明细关联起来，同时保留
 * bom_header_id / material_id 外键，便于索引与联表。
 *
 * bom_lines 保留为历史汇总表：既有数据回填到分表，之后由
 * BomStructureService 单向投影保持兼容（MRP / 成本 / ECR 仍可读）。
 */
return new class extends Migration
{
    private const TABLES = [
        'electronic' => 'bom_items_electronic',
        'structural' => 'bom_items_structural',
        'pcb' => 'bom_items_pcb',
        'packaging' => 'bom_items_packaging',
        'consumable' => 'bom_items_consumable',
        'assembly' => 'bom_items_assembly',
    ];

    public function up(): void
    {
        Schema::create('bom_items_electronic', function (Blueprint $table) {
            $this->commonColumns($table);
            $table->string('designator', 512)->nullable()->comment('位号：R1,R2,R5');
            $table->string('side', 10)->nullable()->comment('装配面 TOP/BOTTOM');
            $table->string('mount_type', 16)->nullable()->comment('贴装方式 SMT/DIP/HAND');
            $table->string('source_tool', 30)->nullable()->comment('来源设计软件');
        });

        Schema::create('bom_items_structural', function (Blueprint $table) {
            $this->commonColumns($table);
            $table->string('assemble_position', 120)->nullable()->comment('装配位置');
            $table->string('drawing_rev', 32)->nullable()->comment('图纸版本快照');
        });

        Schema::create('bom_items_pcb', function (Blueprint $table) {
            $this->commonColumns($table);
            $table->string('panel_position', 120)->nullable()->comment('拼板位置');
            $table->unsignedInteger('panel_qty')->nullable()->comment('拼版数');
        });

        Schema::create('bom_items_packaging', function (Blueprint $table) {
            $this->commonColumns($table);
            $table->string('pack_level', 20)->nullable()->comment('包装层级 INNER/OUTER/PALLET/LABEL');
        });

        Schema::create('bom_items_consumable', function (Blueprint $table) {
            $this->commonColumns($table);
            $table->string('process_step', 64)->nullable()->comment('使用工序');
        });

        Schema::create('bom_items_assembly', function (Blueprint $table) {
            $this->commonColumns($table);
            $table->string('sub_bom_code', 32)->nullable()->comment('子 BOM 编号');
            $table->string('assemble_step', 64)->nullable()->comment('装配工序');
        });

        $this->backfill();
    }

    private function commonColumns(Blueprint $table): void
    {
        $table->id();
        $table->unsignedBigInteger('bom_header_id')->index('idx_bom_header');
        $table->string('bom_code', 32)->index('idx_bom_code')->comment('BOM 编码');
        $table->string('product_code', 16)->index('idx_product_code')->comment('产品物料编码');
        $table->unsignedBigInteger('material_id')->index('idx_material')->comment('子项物料ID');
        $table->decimal('qty', 12, 4)->default(1)->comment('单位用量');
        $table->string('unit', 8)->default('PCS')->comment('单位');
        $table->decimal('loss_rate', 5, 2)->default(0)->comment('损耗率%');
        $table->integer('sort_order')->default(0)->comment('排序号');
        $table->string('remark', 255)->nullable();
        $table->timestamps();
    }

    /**
     * 把 bom_lines 的历史数据按物料大类拆到各类型分表。
     */
    private function backfill(): void
    {
        if (! Schema::hasTable('bom_lines')) {
            return;
        }

        $map = config('material-types.categories', []);
        $fallback = config('material-types.fallback', 'assembly');

        $rows = DB::table('bom_lines as bl')
            ->join('bom_headers as bh', 'bh.id', '=', 'bl.bom_header_id')
            ->join('materials as m', 'm.id', '=', 'bl.material_id')
            ->leftJoin('materials as p', 'p.id', '=', 'bh.product_material_id')
            ->select([
                'bl.id as line_id', 'bl.bom_header_id', 'bl.material_id', 'bl.qty_per', 'bl.unit',
                'bl.ref_des', 'bl.loss_rate', 'bl.sort_order', 'bh.bom_code',
                'p.material_code as product_code', 'm.category_code', 'm.material_type',
            ])
            ->orderBy('bl.id')
            ->get();

        $buckets = [];
        foreach ($rows as $row) {
            $type = $row->material_type ?: ($map[strtoupper((string) $row->category_code)] ?? $fallback);
            if (! isset(self::TABLES[$type])) {
                $type = $fallback;
            }

            $payload = [
                'bom_header_id' => $row->bom_header_id,
                'bom_code' => $row->bom_code,
                'product_code' => $row->product_code ?? '',
                'material_id' => $row->material_id,
                'qty' => $row->qty_per,
                'unit' => $row->unit ?: 'PCS',
                'loss_rate' => $row->loss_rate,
                'sort_order' => $row->sort_order,
                'remark' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ];

            if ($type === 'electronic') {
                $payload['designator'] = $row->ref_des;
            }

            $buckets[self::TABLES[$type]][] = $payload;
        }

        foreach ($buckets as $table => $payloads) {
            foreach (array_chunk($payloads, 300) as $chunk) {
                DB::table($table)->insert($chunk);
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }
};
