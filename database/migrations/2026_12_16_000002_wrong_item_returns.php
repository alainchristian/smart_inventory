<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Wrong item in the box": the customer brings back pieces that are not what they
 * bought (4 pairs of HS-16 inside a box of HS-15) and gets the right ones. It is
 * an exchange with no money, where return_items.product_id is what physically came
 * back and replacement_product_id is what was bought. The sale does not change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('returns', function (Blueprint $table) {
            $table->boolean('is_wrong_item')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('returns', function (Blueprint $table) {
            $table->dropColumn('is_wrong_item');
        });
    }
};
