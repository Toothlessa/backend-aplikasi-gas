<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('token_expires_at')->nullable()->after('expiresIn')->index();
            $table->string('role', 20)->default('operator')->after('token_expires_at');
        });

        DB::table('users')->update(['role' => 'admin']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['token_expires_at']);
            $table->dropColumn(['token_expires_at', 'role']);
        });
    }
};
