<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PenandatanganSk extends Model
{
    protected $table = 'penandatangan_sk';

    protected $fillable = [
        'jenis',
        'nama',
        'nip',
        'nomor_sk',
        'tanggal_sk',
        'berlaku_mulai',
        'berlaku_sampai',
        'id_penjab',
        'keterangan',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_sk' => 'date',
            'berlaku_mulai' => 'date',
            'berlaku_sampai' => 'date',
        ];
    }
}
