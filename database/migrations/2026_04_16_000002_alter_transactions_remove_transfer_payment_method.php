<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Convert existing transfer records to qris before altering enum
        DB::table('transactions')->where('payment_method', 'transfer')->update(['payment_method' => 'qris']);

        Schema::table('transactions', function (Blueprint $table) {
            $table->enum('payment_method', ['cash', 'qris'])->change();
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->enum('payment_method', ['cash', 'transfer', 'qris'])->change();
        });
    }
};
