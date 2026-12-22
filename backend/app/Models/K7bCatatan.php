<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class K7bCatatan extends Model
{
    protected $table = 'k7b_catatan';

    protected $fillable = [
        'tahun',
        'id_anggaran',
        'bulan',
        'keterangan',
    ];
}
