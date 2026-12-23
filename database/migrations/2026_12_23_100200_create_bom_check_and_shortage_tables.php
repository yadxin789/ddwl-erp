<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 齐套检查与缺料清单
 *
 *  - bom_stock_checks / bom_stock_check_lines：BOM 批准时的库存齐套检查结果
 *  - material_shortages / material_shortage_lines：生产计划下达后的缺料清单
 *  - bom_headers 增加最近一次齐套状态，BOM 列表可直接看到"齐套/缺料"
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bom_stock_checks', function (Blueprint $table) {
            $table->id();
            $table->string('check_no', 32)->unique();
            $table->unsignedBigInteger('bom_header_id')->index();
            $table->string('trigger', 20)->default('approve')->comment('approve / manual');
            $table->string('status', 16)->default('ok')->comment('ok / shortage');
            $table->unsignedInteger('total_items')->default(0);
            $table->unsignedInteger('ok_items')->default(0);
            $table->unsignedInteger('shortage_items')->default(0);
            $table->unsignedInteger('missing_stock_items')->default(0)->comment('仓库无库存卡/新物料数');
            $table->json('summary_json')->nullable();
            $table->unsignedBigInteger('checked_by')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();

            $table->index(['bom_header_id', 'created_at'], 'idx_check_bom_time');
        });

        Schema::create('bom_stock_check_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('check_id')->index();
            $table->unsignedBigInteger('material_id');
            $table->string('material_type', 20)->nullable();
            $table->decimal('required_qty', 14, 4)->default(0);
            $table->decimal('available_qty', 14, 4)->default(0);
            $table->decimal('shortage_qty', 14, 4)->default(0);
            $table->string('stock_status', 16)->default('ok')->comment('ok / short / no_stock');
            $table->boolean('stock_created')->default(false)->comment('是否为仓库自动补建库存卡');
            $table->string('remark', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('material_shortages', function (Blueprint $table) {
            $table->id();
            $table->string('shortage_no', 32)->unique();
            $table->string('source_type', 32)->default('production_order');
            $table->unsignedBigInteger('source_id');
            $table->string('source_no', 32)->nullable()->comment('生产计划/工单号');
            $table->unsignedBigInteger('product_material_id')->nullable();
            $table->unsignedBigInteger('bom_header_id')->nullable();
            $table->decimal('plan_qty', 14, 4)->default(0);
            $table->string('status', 16)->default('open')->comment('open / closed');
            $table->unsignedInteger('total_items')->default(0);
            $table->unsignedInteger('shortage_items')->default(0);
            $table->timestamp('notified_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['source_type', 'source_id'], 'idx_shortage_source');
        });

        Schema::create('material_shortage_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shortage_id')->index();
            $table->unsignedBigInteger('material_id');
            $table->string('material_type', 20)->nullable();
            $table->decimal('qty_per', 12, 4)->default(0);
            $table->decimal('required_qty', 14, 4)->default(0);
            $table->decimal('available_qty', 14, 4)->default(0);
            $table->decimal('shortage_qty', 14, 4)->default(0);
            $table->string('handling', 20)->nullable()->comment('purchase / produce / manual');
            $table->string('remark', 255)->nullable();
            $table->timestamps();
        });

        Schema::table('bom_headers', function (Blueprint $table) {
            $table->string('readiness', 16)->nullable()->after('status')->comment('ok / shortage / unknown');
            $table->timestamp('last_checked_at')->nullable()->after('readiness');
        });
    }

    public function down(): void
    {
        Schema::table('bom_headers', function (Blueprint $table) {
            $table->dropColumn(['readiness', 'last_checked_at']);
        });
        Schema::dropIfExists('material_shortage_lines');
        Schema::dropIfExists('material_shortages');
        Schema::dropIfExists('bom_stock_check_lines');
        Schema::dropIfExists('bom_stock_checks');
    }
};
