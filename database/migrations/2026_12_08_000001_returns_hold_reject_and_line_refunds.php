<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Returns above the approval limit are now HELD: nothing happens (stock, cash,
 * reports) until the owner approves, and the owner can reject. Each return line
 * also records exactly what it refunded, so a later return can't refund it twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('returns', function (Blueprint $table) {
            $table->unsignedBigInteger('requested_refund')->nullable()->after('refund_amount');
            $table->timestamp('requested_at')->nullable()->after('processed_at');
            $table->timestamp('effects_applied_at')->nullable()->after('approved_at');
            $table->string('approval_reason')->nullable()->after('effects_applied_at');
            $table->timestamp('rejected_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('rejection_reason')->nullable();
        });

        Schema::table('return_items', function (Blueprint $table) {
            $table->unsignedBigInteger('refund_amount')->nullable()->after('unit_price');
            $table->foreignId('replacement_product_id')->nullable()->after('is_replacement')->constrained('products')->nullOnDelete();
        });

        // Every existing return already moved its stock and counted its money.
        DB::statement('UPDATE returns SET requested_at = processed_at, requested_refund = refund_amount, effects_applied_at = processed_at');
    }

    public function down(): void
    {
        Schema::table('return_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('replacement_product_id');
            $table->dropColumn('refund_amount');
        });
        Schema::table('returns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rejected_by');
            $table->dropColumn(['requested_refund', 'requested_at', 'effects_applied_at', 'approval_reason', 'rejected_at', 'rejection_reason']);
        });
    }
};
