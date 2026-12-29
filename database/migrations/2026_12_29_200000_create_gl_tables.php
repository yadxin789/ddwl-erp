<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 总账（GL）：会计科目、会计期间、凭证头、凭证分录。
 * 门户"财务与成本"卡宣称的总账凭证、期间损益结转、年结由本组表支撑。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gl_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique()->comment('科目编码');
            $table->string('name', 64)->comment('科目名称');
            $table->string('category', 16)->comment('类别：asset/liability/equity/income/expense');
            $table->string('direction', 1)->default('D')->comment('余额方向：D 借 / C 贷');
            $table->string('parent_code', 16)->nullable()->comment('上级科目编码');
            $table->boolean('is_active')->default(true);
            $table->string('remark')->nullable();
            $table->timestamps();
            $table->index(['category', 'is_active']);
        });

        Schema::create('gl_periods', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->string('status', 16)->default('open')->comment('open/closed');
            $table->timestamp('closed_at')->nullable();
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->timestamps();
            $table->unique(['year', 'month'], 'uk_gl_period');
        });

        Schema::create('gl_vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('voucher_no', 32)->unique()->comment('凭证号');
            $table->date('voucher_date');
            $table->unsignedSmallInteger('period_year');
            $table->unsignedTinyInteger('period_month');
            $table->string('source_type', 32)->nullable()->comment('来源：customer_invoice/supplier_bill/payment/inventory_adjustment/closing/year_end/opening/manual');
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('memo', 255)->nullable();
            $table->string('status', 16)->default('draft')->comment('draft/posted/void');
            $table->decimal('total_debit', 16, 2)->default(0);
            $table->decimal('total_credit', 16, 2)->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('posted_by')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
            $table->unique(['source_type', 'source_id'], 'uk_gl_source');
            $table->index(['period_year', 'period_month', 'status'], 'idx_gl_period_status');
        });

        Schema::create('gl_voucher_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('gl_voucher_id');
            $table->unsignedSmallInteger('line_no')->default(1);
            $table->string('account_code', 16);
            $table->string('account_name', 64);
            $table->decimal('debit', 16, 2)->default(0);
            $table->decimal('credit', 16, 2)->default(0);
            $table->string('memo', 255)->nullable();
            $table->string('partner_type', 16)->nullable()->comment('customer/supplier/employee');
            $table->unsignedBigInteger('partner_id')->nullable();
            $table->timestamps();
            $table->index(['gl_voucher_id', 'line_no'], 'idx_gl_lines');
            $table->index('account_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gl_voucher_lines');
        Schema::dropIfExists('gl_vouchers');
        Schema::dropIfExists('gl_periods');
        Schema::dropIfExists('gl_accounts');
    }
};
