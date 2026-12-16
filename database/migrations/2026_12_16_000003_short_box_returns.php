<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Short box: a box sold whole held fewer pieces than it should. Nothing comes
 * back; the customer gets the missing pieces (an exchange) or their money (a
 * refund). Postgres can't add an enum value inside a transaction.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        DB::statement("ALTER TYPE return_reason ADD VALUE IF NOT EXISTS 'short_box'");
        Schema::table('returns', function (Blueprint $table) {
            $table->boolean('is_short')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('returns', function (Blueprint $table) {
            $table->dropColumn('is_short');
        });
    }
};
