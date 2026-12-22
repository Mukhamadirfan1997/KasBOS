<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('penandatangan_sk', function (Blueprint $table): void {
            $table->id();
            $table->string('jenis', 20); // kepala | bendahara
            $table->string('nama', 150);
            $table->string('nip', 40)->nullable();
            $table->string('nomor_sk', 120)->nullable();
            $table->date('tanggal_sk')->nullable();
            $table->date('berlaku_mulai')->nullable();
            $table->date('berlaku_sampai')->nullable();
            $table->string('id_penjab', 64)->nullable();
            $table->string('keterangan', 255)->nullable();
            $table->timestamps();

            $table->index(['jenis', 'berlaku_mulai']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penandatangan_sk');
    }
};
