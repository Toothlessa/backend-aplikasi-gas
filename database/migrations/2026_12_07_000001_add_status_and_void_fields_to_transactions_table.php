<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->string('status', 20)->default('ACTIVE')->after('fulfillment_type')->index();
            $table->timestamp('voided_at')->nullable()->after('status');
            $table->string('void_reason', 255)->nullable()->after('voided_at');
            $table->unsignedBigInteger('voided_by')->nullable()->after('void_reason');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropColumn(['status', 'voided_at', 'void_reason', 'voided_by']);
        });
    }
};
