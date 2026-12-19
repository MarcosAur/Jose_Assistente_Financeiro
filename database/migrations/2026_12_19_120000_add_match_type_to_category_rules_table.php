<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('category_rules', function (Blueprint $table) {
            $table->string('match_type', 20)->default('contains')->after('description_original');
        });
    }

    public function down(): void
    {
        Schema::table('category_rules', function (Blueprint $table) {
            $table->dropColumn('match_type');
        });
    }
};
