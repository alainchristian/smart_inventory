<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Exchanges: the replacement can come from the shop's warehouse. The warehouse hands
 * it over through the Fulfillment queue (customer pickup or transporter, with a
 * signature), like a warehouse sale. The hand-over lives on the return: an
 * exchange is not a sale and must not count as one.
 *
 * return_items.replacement_quantity is the replacement in ITS OWN pieces (a box of
 * 12 swapped for a product packed 6 to a box is 6 pieces, not 12);
 * replacement_boxes is how many whole boxes that is (null = loose pieces).
 * Old rows: null = quantity_returned, as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('returns', function (Blueprint $table) {
            $table->string('replacement_source', 20)->nullable();          // shop | warehouse (null = shop)
            $table->foreignId('replacement_warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->string('fulfillment_status', 20)->nullable()->index();  // pending | fulfilled
            $table->string('fulfillment_method', 20)->nullable();           // pickup | transporter
            $table->foreignId('fulfillment_transporter_id')->nullable()->constrained('transporters')->nullOnDelete();
            $table->text('fulfillment_notes')->nullable();
            $table->string('fulfillment_pickup_code', 20)->nullable()->unique();
            $table->string('fulfillment_recipient_name')->nullable();
            $table->text('fulfillment_signature')->nullable();
            $table->timestamp('fulfillment_confirmed_at')->nullable();
            $table->foreignId('fulfillment_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('return_items', function (Blueprint $table) {
            $table->unsignedInteger('replacement_quantity')->nullable();
            $table->unsignedInteger('replacement_boxes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('return_items', function (Blueprint $table) {
            $table->dropColumn(['replacement_quantity', 'replacement_boxes']);
        });
        Schema::table('returns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('replacement_warehouse_id');
            $table->dropConstrainedForeignId('fulfillment_transporter_id');
            $table->dropConstrainedForeignId('fulfillment_confirmed_by');
            $table->dropColumn(['replacement_source', 'fulfillment_status', 'fulfillment_method', 'fulfillment_notes',
                'fulfillment_pickup_code', 'fulfillment_recipient_name', 'fulfillment_signature', 'fulfillment_confirmed_at']);
        });
    }
};
