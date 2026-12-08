<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance sites are now "companies": every employee belongs to exactly one
 * company and may only scan that company's QR code. Replaces the employee_site pivot.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->foreignId('attendance_site_id')->nullable()->after('shift_id')->constrained()->nullOnDelete();
        });

        DB::table('employee_site')
            ->select('employee_id', DB::raw('MIN(attendance_site_id) as attendance_site_id'))
            ->groupBy('employee_id')
            ->get()
            ->each(fn (object $row) => DB::table('employees')
                ->where('id', $row->employee_id)
                ->update(['attendance_site_id' => $row->attendance_site_id]));

        Schema::dropIfExists('employee_site');
    }

    public function down(): void
    {
        Schema::create('employee_site', function (Blueprint $table) {
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('attendance_site_id')->constrained()->cascadeOnDelete();
            $table->primary(['employee_id', 'attendance_site_id']);
        });

        DB::table('employees')
            ->whereNotNull('attendance_site_id')
            ->select('id', 'attendance_site_id')
            ->get()
            ->each(fn (object $row) => DB::table('employee_site')->insert([
                'employee_id' => $row->id,
                'attendance_site_id' => $row->attendance_site_id,
            ]));

        Schema::table('employees', function (Blueprint $table) {
            $table->dropConstrainedForeignId('attendance_site_id');
        });
    }
};
