<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('credit_card_bill_id')
                ->nullable()
                ->after('account_id')
                ->constrained('credit_card_bills')
                ->nullOnDelete();
            $table->string('merchant_name')->nullable()->after('category');
            $table->string('merchant_category')->nullable()->index()->after('merchant_name');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('credit_card_bill_id');
            $table->dropColumn(['merchant_name', 'merchant_category']);
        });
    }
};
