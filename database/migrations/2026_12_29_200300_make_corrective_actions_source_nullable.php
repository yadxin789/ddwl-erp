<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CAPA 允许脱离检验记录单独登记（供应商/客诉/内部审核来源）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('corrective_actions', function (Blueprint $table) {
            $table->unsignedBigInteger('inspection_record_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('corrective_actions', function (Blueprint $table) {
            $table->unsignedBigInteger('inspection_record_id')->nullable(false)->change();
        });
    }
};
