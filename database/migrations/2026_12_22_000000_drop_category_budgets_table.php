<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('category_budgets');
    }

    public function down(): void
    {
        // A funcionalidade de cotas por categoria foi removida.
    }
};
