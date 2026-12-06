<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Short boxes: an opened box that is missing pieces can be offered for sale as ONE
 * unit at a price the owner sets. The offer is only valid for the pieces it was made
 * for (short_offer_pieces), so a later loose sale silently cancels it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('boxes', function (Blueprint $table) {
            $table->string('short_reason')->nullable();                 // e.g. "Opened for exchange RET-…"
            $table->string('short_ref_type', 30)->nullable();
            $table->unsignedBigInteger('short_ref_id')->nullable();
            $table->unsignedBigInteger('short_sale_price')->nullable(); // set = offered for sale as one unit
            $table->unsignedInteger('short_offer_pieces')->nullable();  // the piece count the price was set for
            $table->foreignId('short_offered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('short_offered_at')->nullable();
            $table->index('short_sale_price');
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->string('special_kind', 30)->nullable()->index();    // short_box | damaged_clearance
        });
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropIndex(['special_kind']);
            $table->dropColumn('special_kind');
        });
        Schema::table('boxes', function (Blueprint $table) {
            $table->dropIndex(['short_sale_price']);
            $table->dropConstrainedForeignId('short_offered_by');
            $table->dropColumn(['short_reason', 'short_ref_type', 'short_ref_id', 'short_sale_price', 'short_offer_pieces', 'short_offered_at']);
        });
    }
};
