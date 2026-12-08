<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Returned items, damaged goods, one record per product.
 *  - damaged_good_sources: what fed each (aggregated) record: one row per
 *    return line / damage entry, with quantity and value.
 *  - damaged_goods.split_from_id: a part of a record decided separately
 *    (e.g. 5 back in stock, 3 sold as is, 2 dismissed in one step).
 *  - setting returned_items_alert_days (reminder when returned items wait).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('damaged_good_sources', function (Blueprint $t) {
            $t->id();
            $t->foreignId('damaged_good_id')->constrained('damaged_goods')->cascadeOnDelete();
            $t->string('source_type', 30);
            $t->unsignedBigInteger('source_id')->nullable();
            $t->foreignId('return_item_id')->nullable()->constrained('return_items')->nullOnDelete();
            $t->integer('quantity');
            $t->bigInteger('value')->default(0);
            $t->text('note')->nullable();
            $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('recorded_at')->nullable();
            $t->timestamps();
            $t->index(['source_type', 'source_id']);
        });

        Schema::table('damaged_goods', function (Blueprint $t) {
            $t->unsignedBigInteger('split_from_id')->nullable()->index();
        });
        DB::statement('ALTER TABLE damaged_goods ALTER COLUMN damage_reference TYPE varchar(50)');

        // Every existing record is its own single source
        DB::statement("
            INSERT INTO damaged_good_sources (damaged_good_id, source_type, source_id, return_item_id, quantity, value, note, recorded_by, recorded_at, created_at, updated_at)
            SELECT id, COALESCE(source_type, 'manual'), source_id, return_item_id,
                   quantity_damaged + COALESCE(pieces_recovered, 0), estimated_loss + COALESCE(loss_recovered, 0),
                   damage_description, recorded_by, recorded_at, NOW(), NOW()
            FROM damaged_goods
            WHERE NOT EXISTS (SELECT 1 FROM damaged_good_sources s WHERE s.damaged_good_id = damaged_goods.id)
        ");

        DB::table('settings')->insertOrIgnore([
            'key' => 'returned_items_alert_days', 'value' => '3', 'type' => 'integer', 'group' => 'returns',
            'label' => 'Days returned items may wait',
            'description' => 'Returned items still without a decision after this many days raise a reminder.',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('damaged_good_sources');
        Schema::table('damaged_goods', fn (Blueprint $t) => $t->dropColumn('split_from_id'));
    }
};
