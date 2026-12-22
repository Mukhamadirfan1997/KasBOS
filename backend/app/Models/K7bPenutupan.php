<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class K7bPenutupan extends Model
{
    protected $table = 'k7b_penutupan';

    protected $fillable = [
        'tahun',
        'id_anggaran',
        'bulan',
        'pecahan',
        'penjelasan_perbedaan',
    ];

    protected function casts(): array
    {
        return [
            'tahun' => 'integer',
            'bulan' => 'integer',
            'pecahan' => 'array',
        ];
    }
}
