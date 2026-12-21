<?php

use App\Enums\RequestType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Requests are grouped in four categories (attendance & leaves, financial, complaints & appeals, documents),
 * and a request counts as read once someone opens it in the dashboard.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('requests', function (Blueprint $table) {
            $table->string('category')->nullable()->after('type')->index();
            $table->timestamp('read_at')->nullable()->after('result_file')->index();
            $table->foreignId('read_by')->nullable()->after('read_at')->constrained('users')->nullOnDelete();
        });

        foreach (RequestType::cases() as $type) {
            DB::table('requests')->where('type', $type->value)->update(['category' => $type->category()->value]);
        }

        // Requests already decided were seen before this change: only the open ones start as unread.
        DB::table('requests')->where('status', '!=', 'pending')->update(['read_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('read_by');
            $table->dropColumn(['category', 'read_at']);
        });
    }
};
