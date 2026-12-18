<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('receivable_payments', function (Blueprint $table) {
            $table->foreignId('payment_method_id')
                ->nullable()
                ->after('payment_method')
                ->constrained('payment_methods')
                ->nullOnDelete();
        });

        $paymentMethodIds = DB::table('payment_methods')->pluck('id', 'code');

        foreach ($paymentMethodIds as $code => $id) {
            DB::table('receivable_payments')
                ->where('payment_method', $code)
                ->whereNull('payment_method_id')
                ->update(['payment_method_id' => $id]);
        }
    }

    public function down(): void
    {
        Schema::table('receivable_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payment_method_id');
        });
    }
};
