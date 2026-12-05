<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The username an admin chooses for the employee's app login (alongside email and phone).
 * Existing employees get their employee code, in lower case, as username.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('username', 50)->nullable()->unique()->after('employee_code');
        });

        DB::table('employees')->whereNull('username')->orderBy('id')->each(function (object $employee): void {
            DB::table('employees')->where('id', $employee->id)->update(['username' => mb_strtolower($employee->employee_code)]);
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
        });
    }
};
