<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('type')->index();
            $table->string('status')->default('pending')->index();
            $table->string('title');
            $table->string('summary')->nullable();
            $table->json('payload');
            $table->json('attachments')->nullable();
            $table->boolean('is_confidential')->default(false);
            $table->string('current_step')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->string('result_file')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('request_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->constrained()->cascadeOnDelete();
            $table->string('step');
            $table->unsignedTinyInteger('sort')->default(0);
            $table->string('status')->default('pending');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payroll_periods', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->date('pay_date');
            $table->string('status')->default('draft');
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('generated_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->unique(['year', 'month']);
        });

        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_period_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            foreach (['basic_salary', 'allowances_total', 'incentives_total', 'overtime_total', 'earnings_total',
                'social_insurance', 'income_tax', 'loan_installment', 'penalties_total', 'deductions_total', 'net'] as $column) {
                $table->decimal($column, 12, 2)->default(0);
            }
            $table->string('payment_method')->default('bank_transfer');
            $table->string('bank_account_last4', 4)->nullable();
            $table->string('status')->default('in_preparation');
            $table->string('pdf_path')->nullable();
            $table->timestamps();

            $table->unique(['payroll_period_id', 'employee_id']);
        });

        Schema::create('payslip_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payslip_id')->constrained()->cascadeOnDelete();
            $table->string('kind');
            $table->string('category');
            $table->string('code')->nullable();
            $table->string('title_ar');
            $table->string('title_en');
            $table->string('description_ar')->nullable();
            $table->string('description_en')->nullable();
            $table->decimal('amount', 12, 2);
            $table->decimal('quantity', 8, 2)->nullable();
            $table->decimal('rate', 12, 2)->nullable();
            $table->nullableMorphs('source');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->boolean('is_appealable')->default(false);
            $table->boolean('is_manual')->default(false);
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('bonuses_and_incentives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('type')->default('incentive');
            $table->string('title_ar');
            $table->string('title_en');
            $table->decimal('amount', 12, 2);
            $table->date('month');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('approved_by_name')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->nullableMorphs('source');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('penalty_rules', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('violation_ar');
            $table->string('violation_en');
            $table->string('first_action');
            $table->string('second_action');
            $table->string('third_action');
            $table->unsignedTinyInteger('repeat_window_months')->default(6);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('deductions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->date('date')->nullable();
            $table->string('category')->default('manual');
            $table->foreignId('penalty_rule_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('occurrence')->nullable();
            $table->string('action')->nullable();
            $table->decimal('days', 5, 2)->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('title_ar');
            $table->string('title_en');
            $table->string('description_ar')->nullable();
            $table->string('description_en')->nullable();
            $table->nullableMorphs('source');
            $table->boolean('is_appealable')->default(true);
            $table->string('status')->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('request_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 12, 2);
            $table->unsignedSmallInteger('installments_count');
            $table->decimal('monthly_installment', 12, 2);
            $table->date('start_month');
            $table->string('reason')->nullable();
            $table->string('status')->default('active');
            $table->decimal('paid_amount', 12, 2)->default(0);
            $table->decimal('remaining_amount', 12, 2);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('loan_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->date('month');
            $table->decimal('amount', 12, 2);
            $table->string('status')->default('upcoming');
            $table->foreignId('payslip_item_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->string('paid_method')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_installments');
        Schema::dropIfExists('loans');
        Schema::dropIfExists('deductions');
        Schema::dropIfExists('penalty_rules');
        Schema::dropIfExists('bonuses_and_incentives');
        Schema::dropIfExists('payslip_items');
        Schema::dropIfExists('payslips');
        Schema::dropIfExists('payroll_periods');
        Schema::dropIfExists('request_steps');
        Schema::dropIfExists('requests');
    }
};
