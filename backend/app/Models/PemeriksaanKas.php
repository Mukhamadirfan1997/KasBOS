<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PemeriksaanKas extends Model
{
    protected $table = 'pemeriksaan_kas';

    protected $fillable = [
        'sekolah_npsn',
        'sekolah_nama',
        'tahun',
        'id_anggaran',
        'nama_sumber_dana',
        'bulan',
        'tanggal_pemeriksaan',
        'tempat',
        'dasar_saldo',
        'saldo_bank_buku',
        'saldo_tunai_buku',
        'saldo_menurut_buku',
        'jumlah_uang_fisik',
        'selisih',
        'keterangan',
        'nama_kepala_sekolah',
        'nip_kepala_sekolah',
        'nama_bendahara',
        'nip_bendahara',
        'nama_komite',
        'nip_komite',
        'sk_kepala_nomor',
        'sk_kepala_tanggal',
        'sk_bendahara_nomor',
        'sk_bendahara_tanggal',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_pemeriksaan' => 'date',
            'sk_kepala_tanggal' => 'date',
            'sk_bendahara_tanggal' => 'date',
            'tahun' => 'integer',
            'bulan' => 'integer',
            'saldo_bank_buku' => 'decimal:2',
            'saldo_tunai_buku' => 'decimal:2',
            'saldo_menurut_buku' => 'decimal:2',
            'jumlah_uang_fisik' => 'decimal:2',
            'selisih' => 'decimal:2',
        ];
    }

    public function rincian(): HasMany
    {
        return $this->hasMany(RincianPecahan::class, 'pemeriksaan_kas_id')->orderByDesc('pecahan')->orderBy('jenis');
    }
}
