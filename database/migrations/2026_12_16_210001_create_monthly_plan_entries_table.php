<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monthly_plan_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recurring_item_id')->nullable()->constrained('recurring_items')->nullOnDelete();
            $table->string('reference_month', 7);
            $table->string('type', 20);
            $table->string('name');
            $table->string('category', 60)->nullable();
            $table->unsignedTinyInteger('due_day')->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->boolean('is_paid')->default(false);
            $table->timestamp('paid_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'reference_month', 'type']);
            $table->unique(['user_id', 'reference_month', 'recurring_item_id'], 'mpe_user_month_recurring_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monthly_plan_entries');
    }
};
