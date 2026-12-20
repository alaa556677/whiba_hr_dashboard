<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An encrypted copy of the app password the admin set, so the admin can show it again on the profile.
     */
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->text('password_encrypted')->nullable()->after('password');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('password_encrypted');
        });
    }
};
