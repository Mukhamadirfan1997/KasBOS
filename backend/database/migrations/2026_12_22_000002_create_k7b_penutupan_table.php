<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('k7b_penutupan', function (Blueprint $table): void {
            $table->id();
            $table->integer('tahun');
            $table->string('id_anggaran', 64);
            $table->integer('bulan');
            $table->json('pecahan')->nullable();
            $table->text('penjelasan_perbedaan')->nullable();
            $table->timestamps();

            $table->unique(['id_anggaran', 'bulan']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('k7b_penutupan');
    }
};
