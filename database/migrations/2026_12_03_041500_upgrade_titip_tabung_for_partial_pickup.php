<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (DB::table('titip_tabung')->exists()) {
            throw new RuntimeException(
                'Tabel titip_tabung masih berisi data (termasuk soft-deleted). Hapus data uji terlebih dahulu sebelum menjalankan migration ini.'
            );
        }

        Schema::create('titip_tabung_pengambilan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('titip_tabung_id')->constrained('titip_tabung');
            $table->unsignedInteger('jumlah');
            $table->date('tanggal_ambil');
            $table->text('catatan')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users');
            $table->timestamps();

            $table->index('titip_tabung_id');
        });

        Schema::table('titip_tabung', function (Blueprint $table) {
            $table->unsignedInteger('jumlah_diambil')->default(0)->after('jumlah');
            $table->dropColumn('tanggal_ambil');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('titip_tabung', function (Blueprint $table) {
            $table->date('tanggal_ambil')->nullable()->after('tanggal_titip');
            $table->dropColumn('jumlah_diambil');
        });

        Schema::dropIfExists('titip_tabung_pengambilan');
    }
};
