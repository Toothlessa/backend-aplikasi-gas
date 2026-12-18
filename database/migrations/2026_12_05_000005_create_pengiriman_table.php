<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengiriman', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')
                ->nullable()
                ->constrained('transactions')
                ->nullOnDelete();
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('item_id')->constrained('master_items');
            $table->date('tanggal_kirim');
            $table->unsignedInteger('jumlah');
            $table->unsignedInteger('jumlah_terkirim')->default(0);
            $table->string('status', 20)->default('pending');
            $table->text('catatan')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->timestamps();

            $table->index('status');
            $table->index('tanggal_kirim');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengiriman');
    }
};
