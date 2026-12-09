<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Why stock was damaged when someone records it by hand (transfers imply their own cause). */
    public function up(): void
    {
        Schema::table('damaged_goods', function (Blueprint $table) {
            $table->string('damage_cause', 30)->nullable()->after('source_type');
        });
    }

    public function down(): void
    {
        Schema::table('damaged_goods', function (Blueprint $table) {
            $table->dropColumn('damage_cause');
        });
    }
};
