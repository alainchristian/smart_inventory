<?php

use App\Services\Inventory\DamagedGoodsLedger;
use Illuminate\Database\Migrations\Migration;

/** Waiting records of the same product, place, condition and source kind become one (see DamagedGoodsLedger::mergeWaiting). */
return new class extends Migration
{
    public function up(): void
    {
        DamagedGoodsLedger::mergeWaiting();
    }

    public function down(): void
    {
        // Not reversed: the merged records keep every source row
    }
};
