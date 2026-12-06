<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Damaged-goods clearance: the owner prices damaged pieces (per piece) for sale at a shop. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('damaged_goods', function (Blueprint $table) {
            $table->unsignedBigInteger('clearance_price')->nullable();      // per piece
            $table->unsignedInteger('clearance_qty_left')->nullable();
        });
        Schema::table('sale_items', function (Blueprint $table) {
            $table->foreignId('damaged_good_id')->nullable()->constrained('damaged_goods')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sale_items', fn (Blueprint $t) => $t->dropConstrainedForeignId('damaged_good_id'));
        Schema::table('damaged_goods', fn (Blueprint $t) => $t->dropColumn(['clearance_price', 'clearance_qty_left']));
    }
};
