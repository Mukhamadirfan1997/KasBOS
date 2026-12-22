<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pemeriksaan_kas', function (Blueprint $table): void {
            $table->id();
            $table->string('sekolah_npsn', 20)->nullable();
            $table->string('sekolah_nama')->nullable();
            $table->integer('tahun');
            $table->string('id_anggaran', 64);
            $table->string('nama_sumber_dana')->nullable();
            $table->integer('bulan');
            $table->date('tanggal_pemeriksaan');
            $table->string('tempat')->nullable();
            $table->string('dasar_saldo', 20)->default('tunai'); // tunai | bank_tunai
            $table->decimal('saldo_bank_buku', 15, 2)->default(0);
            $table->decimal('saldo_tunai_buku', 15, 2)->default(0);
            $table->decimal('saldo_menurut_buku', 15, 2)->default(0);
            $table->decimal('jumlah_uang_fisik', 15, 2)->default(0);
            $table->decimal('selisih', 15, 2)->default(0);
            $table->text('keterangan')->nullable();
            $table->string('nama_kepala_sekolah')->nullable();
            $table->string('nip_kepala_sekolah', 40)->nullable();
            $table->string('nama_bendahara')->nullable();
            $table->string('nip_bendahara', 40)->nullable();
            $table->string('nama_komite')->nullable();
            $table->string('nip_komite', 40)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['tahun', 'id_anggaran']);
        });

        Schema::create('rincian_pecahan', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pemeriksaan_kas_id')->constrained('pemeriksaan_kas')->cascadeOnDelete();
            $table->integer('pecahan');
            $table->string('jenis', 10);
            $table->integer('jumlah_lembar')->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
        });

        Schema::create('k7b_catatan', function (Blueprint $table): void {
            $table->id();
            $table->integer('tahun');
            $table->string('id_anggaran', 64);
            $table->integer('bulan');
            $table->text('keterangan')->nullable();
            $table->timestamps();

            $table->unique(['id_anggaran', 'bulan']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('k7b_catatan');
        Schema::dropIfExists('rincian_pecahan');
        Schema::dropIfExists('pemeriksaan_kas');
    }
};
