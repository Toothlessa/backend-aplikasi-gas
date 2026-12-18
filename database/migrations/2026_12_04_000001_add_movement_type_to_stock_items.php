<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_items', function (Blueprint $table) {
            $table->string('movement_type', 20)->nullable()->after('stock');
            $table->string('reason', 100)->nullable()->after('movement_type');
            $table->unsignedBigInteger('transaction_id')->nullable()->after('reason');
            $table->index('transaction_id');
        });

        DB::statement("
            UPDATE stock_items si
            LEFT JOIN transactions t ON t.stock_id = si.id
            SET si.movement_type = CASE WHEN t.id IS NULL THEN 'PURCHASE' ELSE 'SALE' END,
                si.transaction_id = t.id
        ");

        Schema::table('stock_items', function (Blueprint $table) {
            $table->string('movement_type', 20)->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('stock_items', function (Blueprint $table) {
            $table->dropIndex(['transaction_id']);
            $table->dropColumn(['movement_type', 'reason', 'transaction_id']);
        });
    }
};
