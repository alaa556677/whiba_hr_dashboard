<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A public holiday can last several days (Eid): "date" is its first day and "end_date" its last,
 * left empty for a one-day holiday.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('public_holidays', function (Blueprint $table) {
            $table->date('end_date')->nullable()->after('date')->index();
        });
    }

    public function down(): void
    {
        Schema::table('public_holidays', function (Blueprint $table) {
            $table->dropIndex(['end_date']);
            $table->dropColumn('end_date');
        });
    }
};
