<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->foreignId('pluggy_item_id')->nullable()->constrained('pluggy_items')->cascadeOnDelete();
            $table->string('pluggy_investment_id')->unique();
            $table->string('name');
            $table->string('code')->nullable();
            $table->string('isin')->nullable();
            $table->string('type')->nullable();
            $table->string('subtype')->nullable();
            $table->string('status')->default('ACTIVE');
            $table->decimal('balance', 15, 2)->default(0);
            $table->decimal('amount', 15, 2)->nullable();
            $table->decimal('amount_original', 15, 2)->nullable();
            $table->decimal('amount_profit', 15, 2)->nullable();
            $table->decimal('amount_withdrawal', 15, 2)->nullable();
            $table->decimal('quantity', 20, 6)->nullable();
            $table->decimal('value', 15, 4)->nullable();
            $table->decimal('taxes', 15, 2)->nullable();
            $table->decimal('taxes2', 15, 2)->nullable();
            $table->decimal('annual_rate', 10, 4)->nullable();
            $table->decimal('last_month_rate', 10, 4)->nullable();
            $table->decimal('last_twelve_months_rate', 10, 4)->nullable();
            $table->string('currency', 3)->default('BRL');
            $table->timestamp('date')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investments');
    }
};
