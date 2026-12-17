<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Items handed to employees (laptop, phone, car, access card…). Returned items keep
 * their row (returned_at) for the history and disappear from the app (guide 2.1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custody_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('name_ar');
            $table->string('name_en');
            $table->string('category')->default('other');
            $table->string('serial_number')->nullable();
            $table->date('received_at');
            $table->string('condition')->default('good');
            $table->text('notes')->nullable();
            $table->foreignId('handed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('returned_at')->nullable();
            $table->foreignId('returned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['employee_id', 'returned_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('custody_items');
    }
};
