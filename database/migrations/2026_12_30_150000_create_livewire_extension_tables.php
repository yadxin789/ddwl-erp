<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 行内编辑配套：标签模板、BOM 项目模板、报价单与审批事件。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('label_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 64);
            $table->decimal('width_mm', 6, 1)->default(50);
            $table->decimal('height_mm', 6, 1)->default(30);
            $table->unsignedTinyInteger('per_row')->default(3);
            $table->boolean('show_name')->default(true);
            $table->boolean('show_spec')->default(true);
            $table->boolean('show_unit')->default(true);
            $table->boolean('show_date')->default(true);
            $table->boolean('show_lot')->default(false);
            $table->string('code_type', 8)->default('code39'); // code39/qr/both
            $table->string('qr_content', 191)->default('{{code}}');
            $table->unsignedTinyInteger('font_size')->default(9);
            $table->boolean('is_default')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('bom_project_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 128);
            $table->string('product_category', 64)->nullable();
            $table->string('description', 255)->nullable();
            $table->json('items');
            $table->unsignedInteger('item_count')->default(0);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('bom_quotations', function (Blueprint $table) {
            $table->id();
            $table->string('quote_no', 32)->unique();
            $table->foreignId('bom_header_id')->constrained('bom_headers')->cascadeOnDelete();
            $table->string('customer_name', 128)->nullable();
            $table->decimal('qty', 14, 3)->default(1);
            $table->decimal('unit_price', 18, 4)->default(0);
            $table->decimal('tax_rate', 6, 4)->default(0.13);
            $table->decimal('total_amount', 18, 2)->default(0);
            $table->string('currency', 8)->default('CNY');
            $table->date('valid_until')->nullable();
            $table->string('status', 16)->default('draft'); // draft/submitted/approved/rejected/sent/accepted/void
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::create('bom_quotation_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bom_quotation_id')->constrained('bom_quotations')->cascadeOnDelete();
            $table->string('action', 24);
            $table->string('comment', 255)->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bom_quotation_events');
        Schema::dropIfExists('bom_quotations');
        Schema::dropIfExists('bom_project_templates');
        Schema::dropIfExists('label_templates');
    }
};
