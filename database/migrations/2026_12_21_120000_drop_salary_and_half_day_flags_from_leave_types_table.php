<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Deducted from salary" was the same as "not paid", and half days are no longer offered:
 * a leave type that deducted from the salary becomes unpaid, then both flags go.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('leave_types')->where('deducts_from_salary', true)->update(['is_paid' => false]);

        Schema::table('leave_types', function (Blueprint $table) {
            $table->dropColumn(['deducts_from_salary', 'allows_half_day']);
        });
    }

    public function down(): void
    {
        Schema::table('leave_types', function (Blueprint $table) {
            $table->boolean('deducts_from_salary')->default(false)->after('is_paid');
            $table->boolean('allows_half_day')->default(false)->after('min_notice_days');
        });

        DB::table('leave_types')->where('is_paid', false)->update(['deducts_from_salary' => true]);
    }
};
