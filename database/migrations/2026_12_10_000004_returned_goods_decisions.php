<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Returned goods wait for a decision. Every approved return's pieces (good and
 * damaged) become a Damaged Goods record; the owner or the shop decides: back in
 * stock, sell as is at a lower price (final sale), or dismiss. `condition` tells a
 * good returned piece from a damaged one; `return_item_id` links the return line,
 * so "back in stock" can refill the box the pieces were sold from.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('damaged_goods', function (Blueprint $table) {
            $table->string('condition', 10)->default('damaged');
            $table->foreignId('return_item_id')->nullable()->constrained('return_items')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('damaged_goods', function (Blueprint $table) {
            $table->dropConstrainedForeignId('return_item_id');
            $table->dropColumn('condition');
        });
    }
};
