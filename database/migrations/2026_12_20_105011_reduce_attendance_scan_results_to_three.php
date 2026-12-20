<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The scan log now knows three results: accepted, invalid_code and fake_location.
 * Older rows are moved to the result they now count as.
 */
return new class extends Migration
{
    /**
     * @var array<string, string>
     */
    private const NewResults = [
        'ignored_duplicate' => 'accepted',
        'expired_code' => 'invalid_code',
        'site_not_allowed' => 'invalid_code',
        'already_checked_out' => 'invalid_code',
        'outside_site' => 'fake_location',
        'weak_location' => 'fake_location',
    ];

    public function up(): void
    {
        foreach (self::NewResults as $oldResult => $newResult) {
            DB::table('attendance_scans')->where('result', $oldResult)->update(['result' => $newResult]);
        }
    }

    /**
     * The old results cannot be told apart again.
     */
    public function down(): void {}
};
