<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pemeriksaan_kas', function (Blueprint $table): void {
            $table->string('sk_kepala_nomor', 120)->nullable()->after('nip_bendahara');
            $table->date('sk_kepala_tanggal')->nullable()->after('sk_kepala_nomor');
            $table->string('sk_bendahara_nomor', 120)->nullable()->after('sk_kepala_tanggal');
            $table->date('sk_bendahara_tanggal')->nullable()->after('sk_bendahara_nomor');
        });
    }

    public function down(): void
    {
        Schema::table('pemeriksaan_kas', function (Blueprint $table): void {
            $table->dropColumn([
                'sk_kepala_nomor',
                'sk_kepala_tanggal',
                'sk_bendahara_nomor',
                'sk_bendahara_tanggal',
            ]);
        });
    }
};
