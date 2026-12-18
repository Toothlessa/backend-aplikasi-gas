<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Sinkronisasi satu kali untuk data lama: transaksi induk sudah VOID,
     * tetapi pengiriman / titip tabung / piutang masih aktif.
     */
    public function up(): void
    {
        $voidTransactionIds = function () {
            return DB::table('transactions')
                ->select('id')
                ->where('status', 'VOID');
        };

        $now = now();

        DB::table('pengiriman')
            ->whereIn('transaction_id', $voidTransactionIds())
            ->where('status', '!=', 'VOID')
            ->update([
                'status' => 'VOID',
                'updated_at' => $now,
            ]);

        DB::table('titip_tabung')
            ->whereIn('transaction_id', $voidTransactionIds())
            ->where('status', '!=', 'VOID')
            ->update([
                'status' => 'VOID',
                'updated_at' => $now,
            ]);

        DB::table('receivables')
            ->where('source_type', 'transaction')
            ->whereIn('source_id', $voidTransactionIds())
            ->where('status', '!=', 'VOID')
            ->update([
                'status' => 'VOID',
                'remaining_amount' => 0,
                'updated_at' => $now,
            ]);
    }

    public function down(): void
    {
        // Data cleanup tidak dibalikkan.
    }
};
