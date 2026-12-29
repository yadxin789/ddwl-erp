<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BOM 替代料：同一 BOM 行允许的替代物料及优先级。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bom_alternates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bom_header_id');
            $table->unsignedBigInteger('material_id')->comment('主料');
            $table->unsignedBigInteger('alternate_material_id')->comment('替代料');
            $table->unsignedSmallInteger('priority')->default(1);
            $table->string('remark')->nullable();
            $table->timestamps();
            $table->unique(['bom_header_id', 'material_id', 'alternate_material_id'], 'uk_bom_alt');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bom_alternates');
    }
};
