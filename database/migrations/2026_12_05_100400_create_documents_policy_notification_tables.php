<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('category');
            $table->string('title_ar');
            $table->string('title_en');
            $table->string('file');
            $table->string('mime')->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->date('issued_at')->nullable();
            $table->date('expires_at')->nullable()->index();
            $table->string('uploaded_by_type')->default('admin');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expiry_alerted_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('policy_sections', function (Blueprint $table) {
            $table->id();
            $table->string('tab')->default('internal');
            $table->string('title_ar');
            $table->string('title_en');
            $table->longText('body_ar')->nullable();
            $table->longText('body_en')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        /*
         * The app's notifications. Named employee_notifications because Laravel
         * (and Filament's database notifications) own the "notifications" table.
         */
        Schema::create('employee_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('category')->default('general');
            $table->string('title_ar');
            $table->string('title_en');
            $table->text('body_ar')->nullable();
            $table->text('body_en')->nullable();
            $table->json('data')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('batch')->nullable()->index();
            $table->timestamps();

            $table->index(['employee_id', 'read_at']);
        });

        Schema::create('employee_notification_reads', function (Blueprint $table) {
            $table->foreignId('employee_notification_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->timestamp('read_at');
            $table->primary(['employee_notification_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_notification_reads');
        Schema::dropIfExists('employee_notifications');
        Schema::dropIfExists('policy_sections');
        Schema::dropIfExists('employee_documents');
    }
};
