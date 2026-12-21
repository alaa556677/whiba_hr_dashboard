<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Has a yearly balance" is no longer typed in: a leave type has a balance exactly when it has yearly days.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('leave_types')->update(['has_balance' => DB::raw('CASE WHEN yearly_days > 0 THEN 1 ELSE 0 END')]);
    }

    public function down(): void
    {
        //
    }
};
