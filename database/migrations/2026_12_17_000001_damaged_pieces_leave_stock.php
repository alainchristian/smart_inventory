<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Damage recorded by hand used to leave the pieces in stock. `pieces_in_stock`
 * counts the pieces of a record that are still counted in the boxes. Records
 * still waiting get their whole quantity here; the pieces come out when the
 * owner decides (nothing in stock is touched by this migration). New records
 * take their pieces out at once, so they stay 0.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('damaged_goods', function (Blueprint $table) {
            $table->unsignedInteger('pieces_in_stock')->default(0);
        });

        DB::table('damaged_goods')->where('source_type', 'manual')->where('disposition', 'pending')
            ->whereNull('deleted_at')->update(['pieces_in_stock' => DB::raw('quantity_damaged')]);
    }

    public function down(): void
    {
        Schema::table('damaged_goods', fn (Blueprint $table) => $table->dropColumn('pieces_in_stock'));
    }
};
