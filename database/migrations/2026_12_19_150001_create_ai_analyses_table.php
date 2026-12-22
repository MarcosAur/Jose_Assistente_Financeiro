<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_analyses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('target_month', 7)->index();
            $table->unsignedTinyInteger('history_months')->default(3);
            $table->string('model');
            $table->string('focus_mode', 40)->default('balanced');
            $table->decimal('savings_goal', 12, 2)->nullable();
            $table->json('category_preferences')->nullable();
            $table->text('custom_instructions')->nullable();
            $table->json('context_snapshot')->nullable();
            $table->longText('response_text')->nullable();
            $table->string('status', 20)->default('completed');
            $table->text('error_message')->nullable();
            $table->unsignedInteger('prompt_tokens')->nullable();
            $table->unsignedInteger('completion_tokens')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_analyses');
    }
};
