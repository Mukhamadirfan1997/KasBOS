<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Klasifikasi id_ref_bku untuk Register Penutupan Kas (K7B)
    |--------------------------------------------------------------------------
    |
    | Sumber: tabel ref_bku pada arkas.db.
    | - opening  : baris saldo awal bulan (tidak dihitung sebagai penerimaan)
    | - income   : menambah kas (penerimaan)
    | - expense  : mengurangi kas (pengeluaran)
    | - internal : perpindahan antar rekening/kas (tidak mengubah total kas)
    |
    */
    'opening' => [1, 8, 9, 28, 29],

    // Pencairan Dana BOS murni: hanya "Terima Dana BOS".
    'income' => [2],

    // Realisasi belanja nyata (tanpa setoran pajak/bunga).
    'expense' => [4, 14, 15, 24, 34, 35],

    // Pajak & bunga yang diterima lalu disetor kembali dalam jumlah sama
    // (netral). Tidak dihitung sebagai penerimaan maupun pengeluaran agar
    // angka K7B sesuai catatan manual: hanya Dana BOS dan belanja nyata.
    'netral' => [6, 7, 10, 11, 26, 27, 30, 31],

    'internal' => [3, 5, 12, 13, 23, 25, 32, 33],

    /*
    |--------------------------------------------------------------------------
    | Penarikan tunai dari bank (tidak mengubah total kas)
    |--------------------------------------------------------------------------
    | id_ref_bku 3 = Tarik Tunai, 23 = Tarik Tunai Sisa.
    */
    'tarik_tunai' => [3, 23],

    /*
    |--------------------------------------------------------------------------
    | Pemetaan id_periode bulanan (ref_periode) ke nomor bulan
    |--------------------------------------------------------------------------
    */
    'periode_bulan' => [
        81 => 1,
        82 => 2,
        83 => 3,
        84 => 4,
        85 => 5,
        86 => 6,
        87 => 7,
        88 => 8,
        89 => 9,
        90 => 10,
        91 => 11,
        92 => 12,
    ],

    'nama_bulan' => [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ],

    /*
    |--------------------------------------------------------------------------
    | Pecahan uang Rupiah untuk K7C
    |--------------------------------------------------------------------------
    */
    'pecahan' => [
        ['nilai' => 100000, 'jenis' => 'kertas'],
        ['nilai' => 50000, 'jenis' => 'kertas'],
        ['nilai' => 20000, 'jenis' => 'kertas'],
        ['nilai' => 10000, 'jenis' => 'kertas'],
        ['nilai' => 5000, 'jenis' => 'kertas'],
        ['nilai' => 2000, 'jenis' => 'kertas'],
        ['nilai' => 1000, 'jenis' => 'kertas'],
        ['nilai' => 1000, 'jenis' => 'logam'],
        ['nilai' => 500, 'jenis' => 'logam'],
        ['nilai' => 200, 'jenis' => 'logam'],
        ['nilai' => 100, 'jenis' => 'logam'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Ukuran kertas PDF yang didukung (portrait)
    |--------------------------------------------------------------------------
    | Satuan point (1 pt = 1/72 inci). Dipakai oleh dompdf setPaper([0,0,w,h]).
    */
    'ukuran_kertas' => [
        'a4' => [
            'label' => 'A4',
            'keterangan' => '210 × 297 mm',
            'point' => [0, 0, 595.28, 841.89],
        ],
        'f4' => [
            'label' => 'F4 / Folio',
            'keterangan' => '215 × 330 mm',
            'point' => [0, 0, 609.45, 935.43],
        ],
        'letter' => [
            'label' => 'Letter',
            'keterangan' => '216 × 279 mm',
            'point' => [0, 0, 612.00, 792.00],
        ],
    ],

    'ukuran_kertas_default' => 'a4',
];
