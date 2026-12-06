<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MoMo and bank balances the shop can't see for itself: a real balance
        // read from the app / statement (count), money the owner took out
        // directly (owner_withdrawal), or a signed fix such as a fee (adjustment).
        Schema::create('channel_balance_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();
            $table->string('channel', 10);          // momo | bank
            $table->string('kind', 20);             // count | owner_withdrawal | adjustment
            $table->date('entry_date');             // business calendar day
            $table->bigInteger('amount');           // count: the balance; withdrawal: positive; adjustment: signed
            $table->string('note', 500)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['shop_id', 'channel', 'entry_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('channel_balance_entries');
    }
};
