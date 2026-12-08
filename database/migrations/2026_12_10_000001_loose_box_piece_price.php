<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Loose boxes: an opened box of a product sold by full box only can still be sold
 * by the piece. The piece price is automatic (box price ÷ box size) unless the owner
 * or the shop manager sets one for that box.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('boxes', function (Blueprint $table) {
            $table->unsignedBigInteger('loose_piece_price')->nullable();   // null = automatic
            $table->foreignId('loose_price_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('loose_price_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('boxes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('loose_price_by');
            $table->dropColumn(['loose_piece_price', 'loose_price_at']);
        });
    }
};
