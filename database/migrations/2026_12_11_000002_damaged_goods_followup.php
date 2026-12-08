<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Follow-up on returned items / damaged goods:
 *  - "Send to the warehouse": disposition sent_to_warehouse + the stock return
 *    that carries the pieces; stock_return_boxes.loose_pieces marks a carrier box
 *    whose pieces are poured into the warehouse's opened boxes on receipt.
 *  - Repair: sent / back dates, cost, notes (back = waiting again).
 *  - Supplier claims: supplier, status open|credited|replaced|rejected, amount, pieces.
 *  - damage_photos: photos stored in the database (the app has no persistent disk).
 */
return new class extends Migration
{
    // ALTER TYPE … ADD VALUE must not run inside a transaction block
    public $withinTransaction = false;

    public function up(): void
    {
        DB::statement("ALTER TYPE disposition_type ADD VALUE IF NOT EXISTS 'sent_to_warehouse'");

        Schema::table('damaged_goods', function (Blueprint $t) {
            $t->foreignId('stock_return_id')->nullable()->constrained('stock_returns')->nullOnDelete();
            $t->timestamp('repair_sent_at')->nullable();
            $t->timestamp('repair_returned_at')->nullable();
            $t->unsignedBigInteger('repair_cost')->nullable();
            $t->text('repair_notes')->nullable();
            $t->string('supplier_name', 200)->nullable();
            $t->string('claim_status', 20)->nullable();   // open | credited | replaced | rejected
            $t->unsignedBigInteger('claim_amount')->nullable();
            $t->unsignedInteger('claim_pieces')->nullable();
            $t->timestamp('claim_settled_at')->nullable();
            $t->foreignId('claim_settled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->text('claim_notes')->nullable();
        });

        Schema::table('stock_return_boxes', function (Blueprint $t) {
            $t->boolean('loose_pieces')->default(false);
        });

        Schema::create('damage_photos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('return_item_id')->nullable()->constrained('return_items')->cascadeOnDelete();
            $t->foreignId('damaged_good_id')->nullable()->constrained('damaged_goods')->cascadeOnDelete();
            $t->string('mime', 30)->default('image/jpeg');
            $t->binary('data');
            $t->unsignedInteger('size');
            $t->unsignedSmallInteger('width')->nullable();
            $t->unsignedSmallInteger('height')->nullable();
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('damage_photos');
        Schema::table('stock_return_boxes', fn (Blueprint $t) => $t->dropColumn('loose_pieces'));
        Schema::table('damaged_goods', function (Blueprint $t) {
            $t->dropConstrainedForeignId('stock_return_id');
            $t->dropConstrainedForeignId('claim_settled_by');
            $t->dropColumn(['repair_sent_at', 'repair_returned_at', 'repair_cost', 'repair_notes', 'supplier_name',
                'claim_status', 'claim_amount', 'claim_pieces', 'claim_settled_at', 'claim_notes']);
        });
    }
};
