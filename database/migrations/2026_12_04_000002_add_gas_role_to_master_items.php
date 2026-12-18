<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('master_items', function (Blueprint $table) {
            $table->string('gas_role', 10)->nullable()->after('item_type');
        });

        DB::table('master_items')
            ->where('item_name', 'GAS LPG 3KG ISI')
            ->update(['gas_role' => 'FILLED']);

        DB::table('master_items')
            ->where('item_name', 'GAS LPG 3KG KOSONG')
            ->update(['gas_role' => 'EMPTY']);
    }

    public function down(): void
    {
        Schema::table('master_items', function (Blueprint $table) {
            $table->dropColumn('gas_role');
        });
    }
};
