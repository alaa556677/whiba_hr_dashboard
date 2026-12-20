<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Company admin accounts: a dashboard user tied to one company (attendance site) who signs in with a username
 * and only sees that company's employees. Such accounts may have no email.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 50)->nullable()->unique()->after('name');
            $table->string('email')->nullable()->change();
            $table->foreignId('attendance_site_id')->nullable()->after('employee_id')->constrained('attendance_sites')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('attendance_site_id');
            $table->dropUnique(['username']);
            $table->dropColumn('username');
        });
    }
};
