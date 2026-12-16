<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_card_bills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('credit_card_id')->constrained('credit_card')->cascadeOnDelete();
            $table->string('pluggy_bill_id')->unique();
            $table->date('due_date');
            $table->date('closing_date')->nullable();
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->decimal('minimum_payment_amount', 15, 2)->nullable();
            $table->string('currency', 3)->default('BRL');
            $table->string('status', 20)->default('open');
            $table->boolean('allows_installments')->nullable();
            $table->json('finance_charges')->nullable();
            $table->json('payments')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'due_date']);
            $table->index(['credit_card_id', 'due_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_card_bills');
    }
};
