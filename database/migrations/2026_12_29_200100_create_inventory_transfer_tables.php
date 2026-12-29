<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 库存调拨单（仓库之间移库，过账时同时写两侧流水）与序列号台账。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('transfer_no', 32)->unique();
            $table->unsignedBigInteger('from_warehouse_id');
            $table->unsignedBigInteger('to_warehouse_id');
            $table->date('transfer_date');
            $table->string('status', 16)->default('draft')->comment('draft/posted/void');
            $table->string('remark')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('posted_by')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'transfer_date']);
        });

        Schema::create('inventory_transfer_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('inventory_transfer_id');
            $table->unsignedBigInteger('material_id');
            $table->string('lot_no', 64)->nullable();
            $table->unsignedBigInteger('from_location_id')->nullable();
            $table->unsignedBigInteger('to_location_id')->nullable();
            $table->decimal('qty', 14, 2);
            $table->decimal('unit_cost', 14, 4)->nullable();
            $table->decimal('amount', 16, 2)->nullable();
            $table->string('remark')->nullable();
            $table->timestamps();
            $table->index('inventory_transfer_id', 'idx_transfer_lines');
        });

        Schema::create('inventory_serials', function (Blueprint $table) {
            $table->id();
            $table->string('serial_no', 64)->unique();
            $table->unsignedBigInteger('material_id');
            $table->string('lot_no', 64)->nullable();
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->unsignedBigInteger('location_id')->nullable();
            $table->string('status', 16)->default('in_stock')->comment('in_stock/issued/transferred/scrapped');
            $table->string('source_type', 32)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('remark')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index(['material_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_serials');
        Schema::dropIfExists('inventory_transfer_lines');
        Schema::dropIfExists('inventory_transfers');
    }
};
