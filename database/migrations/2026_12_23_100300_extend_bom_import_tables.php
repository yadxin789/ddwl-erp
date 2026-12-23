<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BOM 导入表扩展：记录来源设计软件、行所属物料类型、原始字段快照
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bom_imports', function (Blueprint $table) {
            $table->string('source_tool', 30)->nullable()->after('file_name')->comment('识别出的设计软件');
            $table->string('profile_key', 30)->nullable()->after('source_tool');
        });

        Schema::table('bom_import_rows', function (Blueprint $table) {
            $table->string('material_type', 20)->nullable()->after('raw_manufacturer')->comment('识别出的物料类型');
            $table->json('raw_payload')->nullable()->after('material_type')->comment('规范化后的原始字段');
        });
    }

    public function down(): void
    {
        Schema::table('bom_import_rows', function (Blueprint $table) {
            $table->dropColumn(['material_type', 'raw_payload']);
        });
        Schema::table('bom_imports', function (Blueprint $table) {
            $table->dropColumn(['source_tool', 'profile_key']);
        });
    }
};
