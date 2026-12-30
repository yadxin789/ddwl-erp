<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BOM 扩展能力：快照 / ECN 变更中心 / 附件文档 / 报价阶梯。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bom_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bom_header_id')->constrained('bom_headers')->cascadeOnDelete();
            $table->string('version', 16);
            $table->string('label', 64)->nullable();
            $table->unsignedInteger('item_count')->default(0);
            $table->decimal('total_cost', 18, 4)->default(0);
            $table->json('payload');
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['bom_header_id', 'created_at']);
        });

        Schema::create('bom_ecns', function (Blueprint $table) {
            $table->id();
            $table->string('ecn_no', 32)->unique();
            $table->foreignId('bom_header_id')->constrained('bom_headers')->cascadeOnDelete();
            $table->string('title', 128);
            $table->string('change_type', 16)->default('design'); // design/material/process/quantity
            $table->string('status', 16)->default('draft');       // draft/submitted/approved/rejected/applied/closed
            $table->text('reason')->nullable();
            $table->text('impact')->nullable();
            $table->date('effective_date')->nullable();
            $table->json('items')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();

            $table->index(['bom_header_id', 'status']);
        });

        Schema::create('bom_ecn_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bom_ecn_id')->constrained('bom_ecns')->cascadeOnDelete();
            $table->string('action', 24);
            $table->string('comment', 255)->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['bom_ecn_id', 'id']);
        });

        Schema::create('bom_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bom_header_id')->constrained('bom_headers')->cascadeOnDelete();
            $table->foreignId('bom_ecn_id')->nullable()->constrained('bom_ecns')->nullOnDelete();
            $table->string('category', 16)->default('drawing'); // drawing/spec/cert/other
            $table->string('title', 128);
            $table->string('path', 255);
            $table->string('original_name', 191);
            $table->string('mime', 128)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['bom_header_id', 'category']);
        });

        Schema::create('bom_price_tiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bom_header_id')->nullable()->constrained('bom_headers')->cascadeOnDelete();
            $table->foreignId('material_id')->nullable()->constrained('materials')->cascadeOnDelete();
            $table->string('tier_type', 16)->default('qty'); // qty/customer
            $table->string('customer_name', 128)->nullable();
            $table->decimal('min_qty', 14, 3)->default(1);
            $table->decimal('max_qty', 14, 3)->nullable();
            $table->decimal('unit_price', 18, 4);
            $table->string('currency', 8)->default('CNY');
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->string('remark', 255)->nullable();
            $table->timestamps();

            $table->index(['bom_header_id', 'min_qty']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bom_price_tiers');
        Schema::dropIfExists('bom_attachments');
        Schema::dropIfExists('bom_ecn_events');
        Schema::dropIfExists('bom_ecns');
        Schema::dropIfExists('bom_snapshots');
    }
};
