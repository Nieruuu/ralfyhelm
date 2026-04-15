<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            // Xendit Payment Fields
            $table->string('xendit_invoice_id')->nullable()->after('payment_method');
            $table->string('xendit_external_id')->nullable()->after('xendit_invoice_id');
            $table->string('xendit_payment_url')->nullable()->after('xendit_external_id');
            $table->enum('payment_status', ['pending', 'paid', 'expired', 'failed'])->default('pending')->after('xendit_payment_url');
            $table->timestamp('xendit_paid_at')->nullable()->after('payment_status');
            $table->string('xendit_payment_method')->nullable()->after('xendit_paid_at'); // VIRTUAL_ACCOUNT, CREDIT_CARD, QRIS, etc
            $table->string('xendit_payment_channel')->nullable()->after('xendit_payment_method'); // BCA, BRI, MANDIRI, etc
            $table->json('xendit_payload')->nullable()->after('xendit_payment_channel'); // Store full webhook payload
            
            // Index untuk pencarian cepat
            $table->index('xendit_invoice_id');
            $table->index('xendit_external_id');
            $table->index('payment_status');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn([
                'xendit_invoice_id',
                'xendit_external_id',
                'xendit_payment_url',
                'payment_status',
                'xendit_paid_at',
                'xendit_payment_method',
                'xendit_payment_channel',
                'xendit_payload',
            ]);
        });
    }
};
