<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Damaged goods: "Some pieces are fine". The good pieces go back into stock as an
 * opened box; the record keeps only what is still damaged (quantity_damaged and
 * estimated_loss go down, so every loss report stays right) and remembers what
 * came back. A record whose pieces all came back is `restocked`.
 */
return new class extends Migration
{
    // ALTER TYPE … ADD VALUE must not run inside a transaction block
    public $withinTransaction = false;

    public function up(): void
    {
        DB::statement("ALTER TYPE disposition_type ADD VALUE IF NOT EXISTS 'restocked'");

        Schema::table('damaged_goods', function (Blueprint $table) {
            $table->unsignedInteger('pieces_recovered')->default(0);
            $table->unsignedBigInteger('loss_recovered')->default(0);
            $table->foreignId('recovered_box_id')->nullable()->constrained('boxes')->nullOnDelete();
            $table->foreignId('recovered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recovered_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('damaged_goods', function (Blueprint $table) {
            $table->dropConstrainedForeignId('recovered_box_id');
            $table->dropConstrainedForeignId('recovered_by');
            $table->dropColumn(['pieces_recovered', 'loss_recovered', 'recovered_at']);
        });
        // The enum value stays: Postgres can't drop one.
    }
};
