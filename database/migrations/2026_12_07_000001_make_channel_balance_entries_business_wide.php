<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * MoMo and the bank are one account for the whole business, so a real balance,
     * a direct withdrawal or an adjustment never belongs to a shop. Amounts are kept;
     * only the shop is dropped from existing entries.
     */
    public function up(): void
    {
        Schema::table('channel_balance_entries', function (Blueprint $table) {
            $table->unsignedBigInteger('shop_id')->nullable()->change();
        });

        DB::table('channel_balance_entries')->update(['shop_id' => null]);

        Schema::table('channel_balance_entries', function (Blueprint $table) {
            $table->index(['channel', 'entry_date']);
        });
    }

    public function down(): void
    {
        Schema::table('channel_balance_entries', function (Blueprint $table) {
            $table->dropIndex(['channel', 'entry_date']);
        });
        // The shop of old entries can't be recovered; shop_id stays nullable.
    }
};
