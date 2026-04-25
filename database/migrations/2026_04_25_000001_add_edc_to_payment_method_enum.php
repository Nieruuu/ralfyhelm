<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE transactions MODIFY COLUMN payment_method ENUM('cash', 'qris', 'edc') NOT NULL");
    }

    public function down(): void
    {
        DB::table('transactions')->where('payment_method', 'edc')->update(['payment_method' => 'qris']);
        DB::statement("ALTER TABLE transactions MODIFY COLUMN payment_method ENUM('cash', 'qris') NOT NULL");
    }
};
