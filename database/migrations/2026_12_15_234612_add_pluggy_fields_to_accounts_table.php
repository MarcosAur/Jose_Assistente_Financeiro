<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->foreignId('pluggy_item_id')->nullable()->after('user_id')->constrained('pluggy_items')->cascadeOnDelete();
            $table->string('pluggy_account_id')->nullable()->unique()->after('pluggy_item_id');
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pluggy_item_id');
            $table->dropColumn('pluggy_account_id');
        });
    }
};
