<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RincianPecahan extends Model
{
    protected $table = 'rincian_pecahan';

    public $timestamps = false;

    protected $fillable = [
        'pemeriksaan_kas_id',
        'pecahan',
        'jenis',
        'jumlah_lembar',
        'subtotal',
    ];

    protected function casts(): array
    {
        return [
            'pecahan' => 'integer',
            'jumlah_lembar' => 'integer',
            'subtotal' => 'decimal:2',
        ];
    }

    public function pemeriksaan(): BelongsTo
    {
        return $this->belongsTo(PemeriksaanKas::class, 'pemeriksaan_kas_id');
    }
}
