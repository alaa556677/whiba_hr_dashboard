<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name_ar');
            $table->string('name_en');
            $table->unsignedBigInteger('head_employee_id')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('job_titles', function (Blueprint $table) {
            $table->id();
            $table->string('name_ar');
            $table->string('name_en');
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->time('start_time')->default('09:00:00');
            $table->time('end_time')->default('17:00:00');
            $table->json('work_days');
            $table->unsignedSmallInteger('grace_minutes')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('attendance_sites', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name_ar');
            $table->string('name_en');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedInteger('radius_meters')->default(15);
            $table->string('timezone')->default('Africa/Cairo');
            $table->boolean('is_active')->default(true);
            $table->string('qr_mode')->default('rotating');
            $table->string('qr_secret');
            $table->unsignedInteger('qr_version')->default(1);
            $table->unsignedInteger('qr_rotation_seconds')->default(30);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('tax_brackets', function (Blueprint $table) {
            $table->id();
            $table->decimal('from_amount', 12, 2);
            $table->decimal('to_amount', 12, 2)->nullable();
            $table->decimal('rate', 5, 2);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_brackets');
        Schema::dropIfExists('attendance_sites');
        Schema::dropIfExists('shifts');
        Schema::dropIfExists('job_titles');
        Schema::dropIfExists('departments');
        Schema::dropIfExists('settings');
    }
};
