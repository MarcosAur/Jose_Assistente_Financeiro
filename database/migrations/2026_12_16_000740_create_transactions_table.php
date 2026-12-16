<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->morphs('transactionable');
            $table->string('pluggy_transaction_id')->unique();
            $table->string('transaction_type', 30)->index(); // credito, debito, pix, investimento
            $table->string('direction', 10)->nullable(); // CREDIT, DEBIT
            $table->string('operation_type', 30)->nullable(); // BUY, SELL, TAX, TRANSFER, INTEREST, AMORTIZATION
            $table->string('description')->nullable();
            $table->decimal('amount', 15, 2)->nullable();
            $table->string('currency', 3)->default('BRL');
            $table->string('category')->nullable();
            $table->string('status', 30)->nullable();
            $table->decimal('quantity', 20, 6)->nullable();
            $table->decimal('unit_value', 15, 4)->nullable();
            $table->timestamp('date');
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
