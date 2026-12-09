<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Refunds applied before approvals existed carry effects_applied_at but no approved_at,
// so they still read as "waiting for approval" in lists and the owner's action widget.
return new class extends Migration {
    public function up(): void
    {
        DB::table('returns')
            ->whereNull('approved_at')
            ->whereNull('rejected_at')
            ->whereNotNull('effects_applied_at')
            ->update(['approved_at' => DB::raw('effects_applied_at')]);
    }

    public function down(): void
    {
        // Not reversible: the original (empty) value is indistinguishable from a real approval.
    }
};
